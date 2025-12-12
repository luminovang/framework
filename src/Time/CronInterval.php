<?php
declare(strict_types=1);
/**
 * Luminova Framework
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Time;

use \DateTime;
use \DateTimeZone;
use \DateTimeImmutable;
use Luminova\Exceptions\DateTimeException;

final class CronInterval 
{
    /**
     * Days of the week full and short names.
     *
     * @var array $dayNamesMap
     */
    private static array $dayNames = [
        'SUN' => '0',
        'MON' => '1',
        'TUE' => '2',
        'WED' => '3',
        'THU' => '4',
        'FRI' => '5',
        'SAT' => '6'
    ];

    /**
     * Cache intervals mapping.
     *
     * @var array $cachedIntervals
     */
    private static array $cachedIntervals = [];    

    /**
     * Converts a cron expression into a PHP interval representation.
     *
     * Supports common fixed intervals and calculates intervals for other
     * valid five-field cron expressions.
     *
     * @param string $expression The five-field cron expression.
     * @param DateTimeImmutable|null $now Optional datatime for deterministic result.
     * @param DateTimeZone|string|null $timezone Optional timezone for date calculations.
     *
     * @return string Return the calculated date interval.
     *
     * @throws DateTimeException If the cron expression is empty or invalid.
     *
     * @example - Cron expression format:
     * ```text
     * *    *    *    *    *
     * |    |    |    |    |
     * |    |    |    |    +----- Day of week (0 - 6, Sunday = 0)
     * |    |    |    +---------- Month (1 - 12)
     * |    |    +--------------- Day of month (1 - 31)
     * |    +-------------------- Hour (0 - 23)
     * +------------------------- Minute (0 - 59)
     * ```
     */
    public static function convert(
        string $expression,
        ?DateTimeImmutable $now = null,
        DateTimeZone|string|null $timezone = null
    ): string 
    {
        $expression = trim($expression);

        if ($expression === '') {
            throw new DateTimeException(
                'Cron expression cannot be empty.'
            );
        }

        $expression = preg_replace('/\s+/', ' ', $expression) ?? $expression;
        $parts = explode(' ', $expression);

        if (count($parts) !== 5) {
            throw new DateTimeException(sprintf(
                'Invalid cron expression "%s". Expected exactly five fields.',
                $expression
            ));
        }

        $key = $expression;

        if($now !== null){
            $key .= (string) $now->getTimestamp();

            if($timezone === null){
                $timezone = $now->getTimezone();
            }
        }

        $key .= ($timezone instanceof DateTimeZone) 
            ? $timezone->getName()
            : (string) $timezone;

        if (isset(self::$cachedIntervals[$key])) {
            return self::$cachedIntervals[$key];
        }

        $fixed = self::getFixedInterval($expression);

        if ($fixed !== null) {
            return self::$cachedIntervals[$key] = $fixed;
        }

        [$minute, $hour, $day, $month, $weekday] = $parts;

        $seconds = self::intervalInSeconds(
            $minute,
            $hour,
            $day,
            $month,
            $weekday,
            $timezone,
            $now
        );

        return self::$cachedIntervals[$key] = 'PT' . $seconds . 'S';
    }

    /**
     * Calculates the interval in seconds based on the cron expression components.
     *
     * @param string $minute The minute component of the cron expression.
     * @param string $hour The hour component of the cron expression.
     * @param string $day The day component of the cron expression.
     * @param string $month The month component of the cron expression.
     * @param string $weekday The weekday component of the cron expression.
     * @param DateTimeZone|string|null $timezone Optional. The timezone for date calculations. Default is null.
     * 
     * @return int Return the converted interval in seconds.
     */
    private static function intervalInSeconds(
        string $minute,
        string $hour,
        string $day,
        string $month,
        string $weekday,
        DateTimeZone|string|null $timezone = null,
        ?DateTimeImmutable $now = null
    ): int 
    {
        $now ??= new DateTime('now', $timezone);
        //$now = Time::now($timezone);

        // Preserve nominal intervals for simple recurring schedules.
        $unrestricted = $day === '*'
            && $month === '*'
            && $weekday === '*';

        if ($unrestricted) {
            if (
                preg_match('/^\*\/([1-9]\d*)$/', $minute, $matches)
                && $hour === '*'
            ) {
                return (int) $matches[1] * 60;
            }

            if ($minute === '*' && $hour === '*') {
                return 60;
            }

            if (ctype_digit($minute) && $hour === '*') {
                return 3600;
            }

            if (
                $minute === '0'
                && preg_match('/^\*\/([1-9]\d*)$/', $hour, $matches)
            ) {
                return (int) $matches[1] * 3600;
            }
        }

        // Parse all cron fields.
        $minutes = self::parseFormat($minute, 0, 59);
        $hours = self::parseFormat($hour, 0, 23);
        $days = self::parseFormat($day, 1, 31);
        $months = self::parseFormat($month, 1, 12);
        $weekdays = self::getDayOfWeek($weekday);

        // Start searching from today's midnight.
        $date = clone $now;
        $date = $date->setTime(0, 0, 0);

        for ($i = 0; $i < 366 * 8; $i++) {
            $monthMatches = in_array(
                (int) $date->format('n'),
                $months,
                true
            );

            if ($monthMatches) {
                $dayMatches = in_array(
                    (int) $date->format('j'),
                    $days,
                    true
                );

                $weekdayMatches = in_array(
                    (int) $date->format('w'),
                    $weekdays,
                    true
                );

                // Standard cron day-of-month/day-of-week matching.
                $calendarMatches = match (true) {
                    $day === '*' && $weekday === '*' => true,
                    $day === '*' => $weekdayMatches,
                    $weekday === '*' => $dayMatches,
                    default => $dayMatches || $weekdayMatches,
                };

                if ($calendarMatches) {
                    foreach ($hours as $h) {
                        foreach ($minutes as $m) {
                            $nextRun = $date->setTime($h, $m, 0);

                            // Avoid invalid local times during DST changes.
                            if (
                                (int) $nextRun->format('G') !== $h ||
                                (int) $nextRun->format('i') !== $m
                            ) {
                                continue;
                            }

                            if ($nextRun > $now) {
                                return $nextRun->getTimestamp()
                                    - $now->getTimestamp();
                            }
                        }
                    }
                }
            }

            $date = $date->modify('+1 day');
        }

        throw new DateTimeException(
            'Unable to find the next execution time for the cron expression.'
        );
    }

    /**
     * Parses the weekday component of a cron expression.
     *
     * @param string $weekday The weekday component.
     *
     * @return array<int> The matching weekday numbers (0 = Sunday).
     *
     * @throws DateTimeException If the weekday component is invalid.
     */
    private static function getDayOfWeek(string $weekday): array
    {
        $weekday = strtoupper($weekday);

        $weekday = preg_replace_callback(
            '/[A-Z]{3}/',
            static function (array $matches): string {
                $name = $matches[0];

                if (!isset(self::$dayNames[$name])) {
                    throw new DateTimeException(
                        sprintf('Invalid weekday "%s".', $name)
                    );
                }

                return self::$dayNames[$name];
            },
            $weekday
        ) ?? $weekday;

        $days = self::parseFormat($weekday, 0, 7);

        // Both 0 and 7 represent Sunday in cron.
        return array_values(array_unique(array_map(
            static fn(int $day): int => $day % 7,
            $days
        )));
    }

    /**
     * Parses a cron field into its matching numeric values.
     *
     * @param string $component The cron field component.
     * @param int $min The minimum permitted value.
     * @param int $max The maximum permitted value.
     *
     * @return array<int> The matching values.
     *
     * @throws DateTimeException If the component contains invalid values.
     */
    private static function parseFormat(
        string $component,
        int $min = 0,
        int $max = 59
    ): array 
    {
        if ($component === '') {
            throw new DateTimeException('Cron component cannot be empty.');
        }

        $values = [];

        foreach (explode(',', $component) as $part) {
            if (!preg_match(
                '/^(\*|\d+(?:-\d+)?)(?:\/(\d+))?$/',
                $part,
                $matches
            )) {
                throw new DateTimeException(
                    sprintf('Invalid cron component "%s".', $component)
                );
            }

            $range = $matches[1];
            $step = isset($matches[2]) ? (int) $matches[2] : 1;

            if ($step < 1) {
                throw new DateTimeException(
                    sprintf('Invalid step in component "%s".', $component)
                );
            }

            if ($range === '*') {
                $start = $min;
                $end = $max;
            } elseif (str_contains($range, '-')) {
                [$start, $end] = array_map(
                    'intval',
                    explode('-', $range, 2)
                );
            } else {
                $start = (int) $range;
                $end = isset($matches[2]) ? $max : $start;
            }

            if (
                $start < $min ||
                $end > $max ||
                $start > $end
            ) {
                throw new DateTimeException(
                    sprintf(
                        'Invalid range "%s" in component "%s".',
                        $range,
                        $component
                    )
                );
            }

            for ($value = $start; $value <= $end; $value += $step) {
                $values[] = $value;
            }
        }

        $values = array_values(array_unique($values));

        sort($values, SORT_NUMERIC);

        return $values;
    }

    /**
     * Resolves common cron expressions to their corresponding intervals.
     *
     * Supports predefined minute, hour, day, week, month, and year intervals.
     * Returns null for unsupported expressions.
     *
     * @param string $expression The cron expression to resolve.
     *
     * @return ?string The corresponding interval or null if unsupported.
     */
    private static function getFixedInterval(string $expression): ?string
    {
        return match ($expression) {
            // Fixed intervals
            '* * * * *',
            '*/1 * * * *'       => 'PT1M',

            '0 * * * *',
            '0 */1 * * *'       => 'PT1H',

            '0 0 * * 0'         => 'P1W',
            '0 0 1 * *'         => 'P1M',
            '0 0 1 1 *'         => 'P1Y',

            // Every N minutes
            '*/2 * * * *'       => 'PT2M',
            '*/3 * * * *'       => 'PT3M',
            '*/5 * * * *'       => 'PT5M',
            '*/10 * * * *'      => 'PT10M',
            '*/15 * * * *'      => 'PT15M',
            '*/30 * * * *'      => 'PT30M',

            // Every N hours
            '0 */2 * * *'       => 'PT2H',
            '0 */3 * * *'       => 'PT3H',
            '0 */4 * * *'       => 'PT4H',
            '0 */6 * * *'       => 'PT6H',
            '0 */12 * * *'      => 'PT12H',

            // Every N days (calendar day-of-month steps)
            '0 0 */3 * *'       => 'P3D',
            '0 0 */5 * *'       => 'P5D',
            '0 0 */7 * *'       => 'P7D',
            '0 0 */10 * *'      => 'P10D',
            '0 0 */15 * *'      => 'P15D',
            '0 0 */30 * *'      => 'P30D',

            // Every N months
            '0 0 1 */2 *'       => 'P2M',
            '0 0 1 */3 *'       => 'P3M',
            '0 0 1 */4 *'       => 'P4M',
            '0 0 1 */6 *'       => 'P6M',
            '0 0 1 */12 *'      => 'P12M',

            default             => null,
        };
    }
}