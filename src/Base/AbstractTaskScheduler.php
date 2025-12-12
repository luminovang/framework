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
namespace Luminova\Base;

use \Throwable;
use \DateTimeZone;
use Luminova\Luminova;
use \DateTimeImmutable;
use \DateTimeInterface;
use Luminova\Config\Env;
use Luminova\Logger\LogLevel;
use Luminova\Storage\Filesystem;
use Luminova\Time\{Time, CronInterval};
use Luminova\Base\Cli\AbstractController;
use function Luminova\Funcs\make_dir;
use Luminova\Exceptions\{
    FileException,
    LogicException, 
    RuntimeException, 
    DateTimeException, 
    InvalidArgumentException
};
use Luminova\Utility\Validator;

/**
 * @phpstan-type TaskDefinition array{
 *     id: int,
 *     description: string,
 *     controller: class-string,
 *     lastExecution: int,
 *     lastRunCompleted: bool,
 *     completed: int,
 *     failures: int,
 *     retries: int,
 *     log: string|null,
 *     output: string|null,
 *     onFailure: bool,
 *     onComplete: bool,
 *     pingOnComplete: string|null,
 *     pingOnFailure: string|null,
 *     interval: array{timezone: string, format: string}
 * }
 *
 * @see https://luminova.ng/docs/0.0.0/abstract-classes/base-filesystem-task-scheduler
 */
abstract class AbstractTaskScheduler
{
    /**
     * Array to store tasks configurations.
     *
     * @var array $controllers
     */
    private static array $controllers = [];

    /**
     * Path to store tasks configurations.
     *
     * @var string|null $lockPath
     */
    protected static ?string $lockPath = null;

    /**
     * The filename to store tasks configuration lock files.
     *
     * @var string|null $filename
     */
    protected static ?string $filename = null;

    /**
     * Application timezone string.
     *
     * @var string|null
     */
    private static ?string $timezone = null;

    /**
     * Initializes the task scheduler and applies its configuration.
     *
     * Calls `onCreate()` before assigning default values, allowing subclasses
     * to customize the scheduler's storage path, filename, and timezone.
     * Creates the schedule directory if it does not exist and verifies that
     * it is readable and writable.
     *
     * @example - Override the default configuration:
     * ```php
     * class Cron extends Luminova\Base\TaskScheduler
     * {
     *     protected function onCreate(): void
     *     {
     *         self::$lockPath = 'path/to/cron/';
     *         self::$filename = 'schedules.json';
     *     }
     * }
     * ```
     *
     * @throws RuntimeException If the schedule directory cannot be created,
     *                          read, or written.
     */
    public function __construct()
    {
        $this->onCreate();

        self::$lockPath ??= Luminova::root('/writeable/cron/');
        self::$filename ??= 'schedules.json';
        self::$timezone ??= Env::get('app.timezone', 'UTC');

        $path = self::getPath();

        if (!make_dir($path) && !is_dir($path)) {
            throw new RuntimeException(sprintf(
                'Failed to create tasks lock directory: %s.',
                $path
            ));
        }

        if (!is_readable($path)) {
            throw new RuntimeException(sprintf(
                'Task lock directory is not readable: %s.',
                $path
            ));
        }

        if (!is_writable($path)) {
            throw new RuntimeException(sprintf(
                'Task lock directory is not writable: %s.',
                $path
            ));
        }
    }

    /**
     * Configures the scheduler before default values are applied.
     *
     * Override this method to customize the scheduler's storage path,
     * filename, or timezone during initialization.
     *
     * @return void
     *
     * @example - Customize scheduler configuration:
     * ```php
     * namespace App\Tasks;
     * 
     * use Luminova\Base\AbstractTaskScheduler;
     *
     * class TaskScheduler extends AbstractTaskScheduler
     * {
     *     protected function onCreate(): void
     *     {
     *         self::$lockPath = 'path/to/cron/';
     *         self::$filename = 'schedules.json';
     *         self::$timezone = 'UTC';
     *     }
     * }
     * ```
     */
    protected function onCreate(): void {}

    /**
     * Registers the scheduled tasks to be executed by the scheduler.
     *
     * Override this method to define tasks using the `service()` method
     * and configure their execution intervals and optional settings.
     *
     * @return void
     *
     * @example - Register scheduled tasks:
     *
     * ```php
     * use App\Controllers\Cli\ExampleCommand;
     *
     * protected function schedule(): void
     * {
     *     $this->service(ExampleCommand::class, 'fooMethod')
     *         ->seconds(5)
     *         ->log(root('/writeable/log/', 'cron.log'));
     *
     *     // Register more services...
     * }
     * ```
     */
    abstract protected function schedule(): void;

    /**
     * Registers a controller method as a scheduled background service.
     *
     * Creates a service definition for the specified controller method,
     * allowing its execution interval and optional settings to be configured.
     *
     * @param class-string<AbstractController>|class-string<Console> $class The controller class.
     * @param string $method The controller method to execute.
     *
     * @return self Returns the current scheduler instance for method chaining.
     * @throws InvalidArgumentException If the controller class or method is invalid.
     *
     * @see self::onComplete() To register a completion callback.
     * @see self::onFailure() To register a failure callback.
     * @see self::pingOnComplete() To send a notification after completion.
     * @see self::pingOnFailure() To send a notification after failure.
     * @see self::log() To configure task error logging destination.
     * @see self::output() To configure task output destination.
     * @see self::description() To set the task description.
     * @see self::seconds() To schedule execution at second intervals.
     * @see self::minutes() To schedule execution at minute intervals.
     * @see self::hours() To schedule execution at hour intervals.
     * @see self::days() To schedule execution at day intervals.
     * @see self::weeks() To schedule execution at week intervals.
     * @see self::months() To schedule execution at month intervals.
     * @see self::years() To schedule execution at year intervals.
     * @see self::expression() To define an interval using a cron expression.
     *
     * @example - Register a scheduled service:
     *
     * ```php
     * use App\Controllers\Cli\ExampleCommand;
     *
     * protected function schedule(): void
     * {
     *     $this->service(ExampleCommand::class, 'fooMethod')
     *         ->seconds(5)
     *         ->log(root('/writeable/log/', 'cron.log'));
     * }
     * ```
     */
    protected final function service(string $class, string $method): self
    {
        $class = trim($class);
        $method = trim($method);

        if (
            $class === '' 
            || !class_exists($class)
        ) {
            throw new InvalidArgumentException(sprintf(
                'Scheduled service controller must be a valid subclass of "%s", "%s" given.',
                AbstractController::class,
                $class
            ));
        }

        if (
            $method === '' 
            || !method_exists($class, $method)
        ) {
            throw new InvalidArgumentException(sprintf(
                'Scheduled service method "%s::%s" does not exist.',
                $class,
                $method
            ));
        }

        self::$controllers[] = [
            'controller' => "{$class}::{$method}"
        ];

        return $this;
    }

    /**
     * Set the callback for the cron execution completion.
     *
     * @param callable(array $task):void $onComplete The callback function to execute on completion.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function onComplete(callable $onComplete): self
    {
        self::assertService(__FUNCTION__);
        self::$controllers[self::getLastId()]['onComplete'] = $onComplete;

        return $this;
    }

    /**
     * Set a callback for the cron execution failure.
     *
     * @param callable(array $task):void $onError The callback function to execute on failure.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function onFailure(callable $onError): self
    {
        self::assertService(__FUNCTION__);
        self::$controllers[self::getLastId()]['onFailure'] = $onError;

        return $this;
    }

    /**
     * Specify the URL to ping on task execution completion.
     *
     * @param string $url The URL to ping on completion.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     * @throws InvalidArgumentException If the provided URL is invalid.
     */
    protected final function pingOnComplete(string $url): self
    {
        self::assertService(__FUNCTION__);
        self::setWebhook('pingOnComplete', $url);

        return $this;
    }

    /**
     * Specify the URL to ping on task execution failure.
     *
     * @param string $url The URL to ping on failure.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     * @throws InvalidArgumentException If the provided URL is invalid.
     */
    protected final function pingOnFailure(string $url): self
    {
        self::assertService(__FUNCTION__);
        self::setWebhook('pingOnFailure', $url);

        return $this;
    }

    /**
     * Set the log level for the task execution errors.
     *
     * @param string $level The log level to use while logging execution response.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     * @throws InvalidArgumentException If invalid or unsupported log level is provided.
     * 
     * @see self::output()
     * 
     * > **Note:**
     * > If not set all errors are discarded.
     */
    protected final function log(string $level): self
    {
        self::assertService(__FUNCTION__);
        LogLevel::assert($level, true, __METHOD__);

        self::$controllers[self::getLastId()]['log'] = $level;

        return $this;
    }

    /**
     * Set the output destination filepath.
     * 
     * The file to send execution outputs and result.
     *
     * @param string $filepath The output filepath (e.g, `/path/to/writable/cron/output.txt`).
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     * @throws InvalidArgumentException If invalid or unsupported file path is provided.
     * 
     * @see self::log()
     * 
     * > **Note:** 
     * > Latest execution outputs overrides the previous outputs.
     * > If not set all outputs are discarded.
     */
    protected final function output(string $filepath): self
    {
        self::assertService(__FUNCTION__);

        if (
            !is_file($filepath)
            && preg_match('/^(?!.*[<>:"|?*])(?!.*\/\/)[a-zA-Z0-9_\/\.\-]+$/', $filepath) !== 1
        ) {
            throw new InvalidArgumentException(sprintf(
                'Invalid or unsupported file path: "%s" provided in %s(). A valid file path is required.',
                $filepath,
                __METHOD__
            ));
        }     

        self::$controllers[self::getLastId()]['output'] = $filepath;

        return $this;
    }

    /**
     * Set a description for the cron service.
     *
     * @param string $description The description of the cron job.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function description(string $description): self
    {
        self::assertService(__FUNCTION__);
        self::$controllers[self::getLastId()]['description'] = $description;

        return $this;
    }

    /**
     * To execute cron task at a specific seconds.
     *
     * @param int $seconds Interval in seconds.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function seconds(int $seconds = 5): self
    {
        return $this->interval('PT', $seconds, 'S');
    }

    /**
     * To execute cron task at a specific minutes.
     *
     * @param int $minutes Interval in minutes.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function minutes(int $minutes = 1): self
    {
        return $this->interval('PT', $minutes, 'M');
    }

    /**
     * To execute cron task at a specific hour(s).
     *
     * @param int $hours Interval in hours.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function hours(int $hours = 1): self
    {
        return $this->interval('PT', $hours, 'H');
    }

    /**
     * To execute cron task at a specific day.
     *
     * @param int $days Interval in days.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function days(int $days = 1): self
    {
        return $this->interval('P', $days, 'D');
    }

    /**
     * To execute cron task at a specific week.
     *
     * @param int $weeks Interval in weeks.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function weeks(int $weeks = 1): self
    {
        return $this->interval('P', $weeks, 'W');
    }

    /**
     * To execute cron task in specific month(s).
     *
     * @param int $months Interval in months.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function months(int $months = 1): self
    {
        return $this->interval('P', $months, 'M');
    }

    /**
     * To execute cron task in specific year(s).
     *
     * @param int $years Interval in years.
     * 
     * @return self Return instance of file task queue.
     * @throws LogicException If no service has been registered.
     */
    protected final function years(int $years = 1): self
    {
        return $this->interval('P', $years, 'Y');
    }

    /**
     * Set the DateInterval format using a date/time designator.
     *
     * Stores the interval format and timezone for the current controller.
     * Values below 1 are automatically normalized to 1.
     *
     * @param 'P'|'PT' $format DateInterval period prefix.
     * @param int $value The numeric interval value.
     * @param 'Y'|'M'|'D'|'H'|'S' $designator DateInterval designator.
     *
     * @return self Returns the current instance for method chaining.
     * @throws LogicException If no service has been registered.
     */
    public function interval(string $format, int $value, string $designator): self
    {
        self::assertService(__FUNCTION__);
        self::setInterval("{$format}{$value}{$designator}");

        return $this;
    }

    /**
     * Sets a calendar-based execution date and time.
     *
     * Accepts a DateTimeInterface instance or a valid date/time string.
     * Normalizes the value to ISO 8601 ATOM format before storage.
     *
     * @param DateTimeInterface|string $datetime Execution date and time.
     *
     * @return self Returns the current instance for method chaining.
     *
     * @throws InvalidArgumentException If the supplied date/time is invalid.
     */
    public function calendar(DateTimeInterface|string $datetime): self
    {
        self::assertService(__FUNCTION__);

        try {
            $date = ($datetime instanceof DateTimeInterface)
                ? $datetime
                : new DateTimeImmutable($datetime, self::getLastTimezone(true));
        } catch (Throwable $e) {
            throw new InvalidArgumentException(
                sprintf('Invalid calendar date/time: %s.', $datetime),
                previous: $e
            );
        }

        self::setInterval($date->format(DateTimeInterface::ATOM));

        return $this;
    }

    /**
     * Sets the timezone used for date and time calculations.
     *
     * Accepts a DateTimeZone instance or a valid timezone identifier.
     * DateTimeZone instances are converted to their timezone identifier before storage.
     *
     * @param DateTimeZone|string $timezone Timezone instance or identifier.
     *
     * @return self Returns the current instance for method chaining.
     */
    public function timezone(DateTimeZone|string $timezone): self
    {
        self::assertService(__FUNCTION__);

        $id = self::getLastId();
        $value = ($timezone instanceof DateTimeZone)
            ? $timezone->getName()
            : $timezone;

        $interval = self::$controllers[$id]['interval'] ?? [];
        $interval['timezone'] = $value;

        self::$controllers[$id]['interval'] = $interval;

        return $this;
    }

    /**
     * Set task execution interval using the cron expression.
     *
     * @param string $interval Cron interval expression in (format: `minute hour day month weekday`).
     * 
     * @return self Return instance of file task queue. 
     * @throws LogicException If no service has been registered.
     * @throws DateTimeException If invalid expression is provided.
     * 
     * @see self::interval()
     * @see self::calendar()
     */
    protected final function expression(string $interval): self
    {
        self::assertService(__FUNCTION__);
        self::setInterval(CronInterval::convert(
            $interval, 
            timezone: self::getLastTimezone()
        ));
        

        return $this;
    }

    /**
     * Create and queued task and store in the lock file.
     *
     * @param bool $force Whether to force recreation (default: false).
     * 
     * @return bool Return true if the cron jobs were successfully 
     *      created and written to a file, false otherwise.
     * 
     * @throws FileException If the file cannot be opened, locked, or written.
     * @internal
     */
    public final function create(bool $force = false): bool
    {
        if(!$force && is_file(self::getPath() . self::$filename)){
            return true;
        }

        $this->schedule();
        $now = Time::now(self::$timezone)->getTimestamp();
        $tasks = [];
        
        foreach(self::$controllers as $id => $command){
            $timezone = $command['interval']['timezone'] ?? null;
   
            $tasks[$command['controller']] = [
                'id'                => $id,
                'description'       => $command['description'] ?? '',
                'controller'        => $command['controller'],
                'lastExecution'     => ($timezone === null) 
                    ? $now 
                    : Time::now($timezone)->getTimestamp(),
                'lastRunCompleted'  => true,
                'completed'         => 0,
                'failures'          => 0,
                'retries'           => 0,
                'log'               => $command['log'] ?? null,
                'output'            => $command['output'] ?? null,
                'onFailure'         => isset($command['onFailure']),
                'onComplete'        => isset($command['onComplete']),
                'pingOnComplete'    => $command['pingOnComplete'] ?? null,
                'pingOnFailure'     => $command['pingOnFailure'] ?? null,
                'interval'          => $command['interval']
            ];
        }

        return self::update($tasks);
    }

    /**
     * Updates tasks to lock file.
     *
     * @param array<string,TaskDefinition> $tasks An array of tasks to be locked.
     * 
     * @return bool Returns true on success, false on failure.
     * @throws FileException If the file cannot be opened, locked, or written.
     * @internal
     * 
     * @example - Example:
     * ```php
     * $task->update([
     *      Example::class . '::method' => [
     *          'id'   => 1,
     *          //...
     *      ],
     *      SomeClass::class . '::method' => [
     *          'id' => 2,
     *          //...
     *      ]
     * ]);
     * ```
     */
    public final function update(array $tasks): bool
    {
        return Filesystem::write(
            self::getPath() . self::$filename, 
            json_encode(
                $tasks, 
                JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_SLASHES
                    | JSON_UNESCAPED_UNICODE
                    | JSON_THROW_ON_ERROR
            )
        );
    }

    /**
     * Retrieves task definitions from the cron scheduler.
     *
     * Calls `schedule()` to initialize the task definitions before retrieval.
     *
     * @param int|null $id Optional controller ID to retrieve a specific task.
     *
     * @return array Returns the specified task definition or all task definitions
     *               when no controller ID is provided. Returns an empty array
     *               if the specified controller does not exist.
     */
    public final function getDefinitions(?int $id = null): array
    {
        $this->schedule();

        if ($id === null) {
            return self::$controllers;
        }

        return self::$controllers[$id] ?? [];
    }

    /**
     * Checks whether a controller exists in the cron scheduler.
     *
     * @param int $id Controller ID to check.
     *
     * @return bool Returns true if the controller exists, false otherwise.
     */
    public final function taskExists(int $id): bool
    {
        return isset(self::$controllers[$id]);
    }

    /**
     * Retrieves scheduled tasks from the configuration file.
     *
     * Returns an empty array if the file does not exist or cannot be read.
     *
     * @return array<string,TaskDefinition> Returns the decoded task configuration.
     * @throws \JsonException If the file contains invalid JSON.
     */
    public final function getTasks(): array
    {
        static $lockedTasks = null;

        if($lockedTasks !== null){
            return $lockedTasks;
        }

        $filename = self::getPath() . self::$filename;

        if (!is_file($filename)) {
            return [];
        }

        $content = Filesystem::contents($filename);

        if ($content === false) {
            return [];
        }

        $result = json_decode($content, true, flags: JSON_THROW_ON_ERROR);

        return $lockedTasks = is_array($result) ? $result : [];
    }

    /**
     * Sets a webhook URL for a specific task event.
     *
     * Validates the URL before storing it in the current controller configuration.
     *
     * @param string $event Task event name (e.g. onFailure or onComplete).
     * @param string $url Webhook URL to associate with the event.
     *
     * @throws InvalidArgumentException If the provided URL is invalid.
     *
     * @return void
     */
    private function setWebhook(string $event, string $url): void
    {
        if (!Validator::isUrl($url, true, true)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid webhook URL provided for event: %s.',
                $event
            ));
        }

        self::$controllers[self::getLastId()][$event] = $url;
    }

    /**
     * Set cron task execution interval.
     *
     * @param string $format Interval format.
     * 
     * @return void
     */
    private static function setInterval(string $format): void
    {
        $id = self::getLastId();

        $interval = self::$controllers[$id]['interval'] ?? [];
        $interval['format'] = $format;
        $interval['timezone'] ??= self::getLastTimezone();

        self::$controllers[$id]['interval'] = $interval;
    }

    /**
     * Get the cron task lock directory.
     * 
     * @return string Return the cron tasks directory.
     */
    private static function getPath(): string
    {
        return rtrim(self::$lockPath, TRIM_DS) 
            . DIRECTORY_SEPARATOR;
    }

    /**
     * Gets the timezone configured for the current controller or service.
     *
     * Returns the controller-specific timezone when available, otherwise falls
     * back to the global timezone. Defaults to UTC when a controller is active
     * but has no timezone configured.
     *
     * @param bool $object Whether to return a DateTimeZone instance instead of its identifier.
     *
     * @return DateTimeZone|string|null Returns the timezone identifier, DateTimeZone instance,
     *                                  or null when no global timezone is configured.
     */
    private static function getLastTimezone(bool $object = false): DateTimeZone|string|null
    {
        $timezone = self::$timezone;

        if(self::$controllers !== []){
            $timezone = self::$controllers[self::getLastId()]['interval']['timezone'] ?? 'UTC';
        }

        return $object ? new DateTimeZone($timezone) : $timezone;
    }

    /**
     * Get the last task service index id.
     * 
     * @return int Return the index id of last added task.
     */
    protected static final function getLastId(): int
    {
        if(self::$controllers === []){
            return 0;
        }

        return array_key_last(self::$controllers) ?? 0;
    }

    /**
     * Ensure a service has been registered before configuring a task.
     *
     * @param string $fn Name of the configuration method being called.
     *
     * @throws LogicException If no service has been registered.
     */
    private static function assertService(string $fn): void
    {
        if (self::$controllers === []) {
            throw new LogicException(sprintf(
                'Call service() before using the task configuration method: %s().',
                $fn
            ));
        }
    }

    /**
     * @deprecated Use expression() instead.
     *
     * @param string $expression
     * @return self
     */
    protected function cronTime(string $expression): self
    {
        return $this->expression($expression);
    }
}