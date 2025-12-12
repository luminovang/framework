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

use \DateTimeZone;
use Luminova\Time\Time;
use Luminova\Exceptions\InvalidArgumentException;

/**
 * @see https://luminova.ng/docs/0.0.0/datetime/time-based-tasks-validation
 */
class Task
{
    /**
     * Check if the current time is between opening and closing times.
     * 
     * @param string $openDatetime Opening date and time (e.g., '2023-09-25 08:00AM').
     * @param string $closeDatetime Closing date and time (e.g., '2023-09-25 05:00PM').
     * @param DateTimeZone|string|null $timezone Optional timezone string.
     *
     * @return bool Returns true if the task is still open, false otherwise.
     * 
     * > This utility function is useful for checking business opening and closing hours.
     */
    public static function isOpen(
        string $openDatetime,
        string $closeDatetime,
        DateTimeZone|string|null $timezone = Time::UTC_TIMEZONE
    ): bool 
    {
        $timezone = Time::timezone($timezone);

        $opening = self::format($openDatetime, $timezone);
        $closing = self::format($closeDatetime, $timezone);
        $nowTime = Time::now($timezone);

        if ($closing <= $opening) {
            $closing = $closing->modify('+1 day');
        }

        return $nowTime >= $opening && $nowTime < $closing;
    }

    /**
     * Check if a given date and time has passed.
     *
     * @param string $datetime The expiration date and time (e.g., '2023-09-25 08:00AM').
     * @param DateTimeZone|string|null $timezone Optional timezone string.
     *
     * @return bool Returns true if the task has expired, false otherwise.
     * 
     * > Useful for checking if a deal or promo code has expired.
     */
    public static function expired(string $datetime, DateTimeZone|string|null $timezone = 'UTC'): bool
    {
        $now = Time::now($timezone);
        $expiration = Time::parse($datetime, $timezone);

        return $now > $expiration;
    }

    /**
     * Check if a given datetime has started, or if it should be treated as
     * started earlier using a "before" offset.
     *
     * This method compares the current time with the target datetime.
     * If `$before` is greater than zero, the event is treated as started
     * that many seconds earlier.
     *
     * @param string $datetime The target date and time (e.g. "2025-01-10 10:00").
     * @param int $before Optional time in seconds to start earlier none negative integer (e.g, `3600`).
     * @param DateTimeZone|string|null $timezone Timezone to use for both values.
     *
     * @return bool Returns true if the event has started, or the early-start threshold has passed.
     * 
     * @example - Examples:
     * 
     * ```php
     *  // Event starts at 10:00, current time is 09:30
     *  Task::started('2025-01-10 10:00');        // false
     *
     *  // Treat the event as started 1 hour earlier
     *  Task::started('2025-01-10 10:00', 3600);     // true
     *
     *  // Negative or zero values do nothing special
     *  Task::started('2025-01-10 10:00', -3600);    // behaves the same as "0"
     * ```
     * 
     * > Useful for checking if a deal or promo code has started.
     */
    public static function started(
        string $datetime, 
        int $before = 0, 
        DateTimeZone|string|null $timezone = 'UTC'
    ): bool 
    {
        $now = Time::now($timezone)->getTimestamp();
        $starting = Time::parse($datetime, $timezone)->getTimestamp();

        if ($before > 0) {
            $starting -= $before;
        }

        return $now >= $starting;
    }

    /**
     * Check if the given date is within a specified number of days before expiration.
     *
     * @param string $datetime Expiration date and time (e.g., '2023-09-25 08:00AM').
     * @param int $days Number of days to check before expiration (default: 2). 
     * @param DateTimeZone|string|null $timezone Optional timezone string.
     *
     * @return bool Returns true if it's within the specified number of days before expiration.
     * @throws InvalidArgumentException If invalid days was passed.
     * 
     * > This method is useful to check and send notification days before subscription expiration.
     */
    public static function before(
        string $datetime,
        int $days = 2,
        DateTimeZone|string|null $timezone = Time::UTC_TIMEZONE
    ): bool 
    {
        if ($days < 1) {
            throw new InvalidArgumentException(
                'Days must be greater than 0.'
            );
        }

        $timezone = Time::timezone($timezone);

        $nowTime = Time::now($timezone);
        $expires = self::format($datetime, $timezone);
        $threshold = $expires->modify("-{$days} days");

        return $nowTime >= $threshold && $nowTime < $expires;
    }

    /**
     * Format datetime to 'Y-m-d H:iA'.
     * 
     * @param string $datetime Date and time to format.
     * @param DateTimeZone|string|null $timezone Optional timezone string.
     * 
     * @return Time Returns a new Time instance.
     */
    private static function format(string $datetime, DateTimeZone|string|null $timezone = 'UTC'): Time
    {
        return Time::fromFormat('Y-m-d H:iA', $datetime, $timezone);
    }
}