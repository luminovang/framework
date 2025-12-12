<?php
declare(strict_types=1);
/**
 * Luminova Framework static logger class.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Logger;

use \Generator;
use \Throwable;
use \App\Kernel;
use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Config\Env;
use \Psr\Log\LoggerInterface;
use Luminova\Utility\Validator;
use Luminova\Logger\{NovaLogger, LogLevel};
use Luminova\Exceptions\{ErrorCode, RuntimeException, InvalidArgumentException};

/**
 * Static logger methods for system and application events.
 *
 * @method static void emergency(string $message, array $context = []) Logs a critical system failure (highest severity).
 * @method static void alert(string $message, array $context = []) Logs an alert requiring immediate action.
 * @method static void critical(string $message, array $context = []) Logs a serious condition requiring prompt attention.
 * @method static void error(string $message, array $context = []) Logs a runtime error that affects execution.
 * @method static void warning(string $message, array $context = []) Logs a potential problem or risk.
 * @method static void notice(string $message, array $context = []) Logs a normal but noteworthy event.
 * @method static void info(string $message, array $context = []) Logs general informational messages.
 * @method static void debug(string $message, array $context = []) Logs developer-focused debugging information.
 * @method static void phpError(string $message, array $context = []) Logs a PHP runtime error.
 * @method static void php(string $message, array $context = []) Alias for `phpError`, logs PHP-related issues.
 *
 * @see https://luminova.ng/docs/0.0.0/error-logging/logger-utilit
 */
final class Logger
{
     /**
     * Tail latest log entries.
     * 
     * @var int READ_MODE_TAIL
     */
    public const READ_MODE_TAIL = 1;

    /**
     * Streams entire file sequentially.
     * 
     * @var int READ_MODE_STREAM
     */
    public const READ_MODE_STREAM = 2;

    /**
     * Live stream of appended log entries.
     * 
     * @var int READ_MODE_FOLLOW
     */
    public const READ_MODE_FOLLOW = 3;

    /**
     * Telegram bot token.
     * 
     * @var string|null $telegramToken
     */
    private static ?string $telegramToken = null;

    /**
     * Logger class;
     *
     * @var LoggerInterface|NovaLogger|null $logger
     */
    private static ?LoggerInterface $logger = null;

    /**
     * Prevent initializing logger class.
     */
    private function __construct(){}

    /**
     * Static logger helper.
     *
     * @param string $level The static level as method name.
     * @param array{0:string,1:array{0:string,1:array<string|int,mixed>}} $arguments Argument 
     *      holding the log message and optional context.
     *
     * @return void
     * @throws InvalidArgumentException If an invalid logger method-level is called.
     * @throws RuntimeException If logger does not implement PSR LoggerInterface.
     */
    public static function __callStatic(string $level, array $arguments): void
    {
        self::log(strtolower($level), ...$arguments);
    }

    /**
     * Return the active PSR-compliant logger instance.
     *
     * Falls back to the default `NovaLogger` if no custom logger is configured in
     * `App\Kernel->getLogger()`.
     *
     * @return LoggerInterface|NovaLogger Return the active logger instance.
     */
    public static function logger(): LoggerInterface
    {
        if (!self::$logger instanceof LoggerInterface) {
            self::$logger = Kernel::resolve(Kernel::SERVICE_LOGGER);
        }

        return self::$logger;
    }

    /**
     * Write log a message at a specified log level.
     *
     * @param string $level The log level (e.g., `LogLevel::INFO`, `emergency`).
     * @param string $message The log message.
     * @param array<string|int,mixed> $context Additional context data (optional).
     *
     * @return void
     * @throws RuntimeException If logger does not implement PSR LoggerInterface.
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        self::assertPsrLogger();
       
        self::logger()->log(
            ($level === 'phperror' || $level === 'phperrors' || $level === 'php_error') 
                ? LogLevel::PHP 
                : $level, 
            $message, 
            $context
        );
    }

    /**
     * Logs performance metric data.
     *
     * @param string $data The profiling data to log.
     * @param array<string|int,mixed> $context Additional context data (optional).
     * 
     * @return void 
     */
    public static function metrics(string $data, array $context = []): void
    {
        self::log(LogLevel::METRICS, $data, $context);
    }

    /**
     * Logs an exception with additional context.
     *
     * When a Throwable is provided, its code, file, line, class, and stack trace
     * are automatically included in the log context.
     *
     * @param Throwable|string $message The exception or message to log.
     * @param array<string|int,mixed> $context Additional context data.
     *
     * @return void
     */
    public static function exception(Throwable|string $message, array $context = []): void
    {
        if ($message instanceof Throwable) {
            $context += [
                'code'  => $message->getCode(),
                'file'  => $message->getFile(),
                'line'  => $message->getLine(),
                'class' => $message::class,
                'trace' => $message->getTraceAsString()
            ];

            $message = $message->getMessage();
        }

        self::log(LogLevel::EXCEPTION, $message, $context);
    }

    /**
     * Safely attempts to write a log entry without interrupting execution.
     *
     * Wraps the underlying logger call in a try/catch block to ensure logging failures
     * do not affect application flow.
     *
     * @param string|int $level Log severity level or channel identifier.
     * @param string $message Log message to record.
     * @param array<string|int,mixed> $context Optional structured context data for interpolation or metadata.
     *
     * @return bool True if the log was successfully written, false if logging failed.
     * 
     * > **Note:**
     * > This method is designed for use where logging is optional and must be
     * > failure-tolerant (e.g., deprecations, diagnostics, non-critical events).
     */
    public static function tryLog(
        string|int $level, 
        string $message, 
        array $context = []
    ): bool
    {
        if($message === ''){
            return false;
        }

        try {
            self::log($level, $message, $context);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Safely attempts to dispatch a log message without throwing exceptions.
     *
     * Wraps the underlying dispatch system to prevent failures from interrupting execution.
     * This method suppresses all `Throwable` errors and returns a boolean result instead.
     *
     * Useful when logging or remote dispatch is optional and must not affect application flow.
     *
     * @param string|int|null $to Target destination 
     *          (log level, email, URL, Telegram chat ID, or null for default env log destination).
     * @param string $message Log message to dispatch.
     * @param array<string|int,mixed> $context Optional structured context data.
     *
     * @return bool True if dispatch succeeded, false if an exception occurred during dispatch.
     * 
     * > **Note:**
     * > This method is designed for use where logging is optional and must be
     * > failure-tolerant (e.g., deprecations, diagnostics, non-critical events).
     */
    public static function tryDispatch(
        string|int|null $to, 
        string $message, 
        array $context = []
    ): bool
    {
        if($message === ''){
            return false;
        }

        try {
            self::dispatch($to, $message, $context);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Generates a log entry with an ISO 8601 timestamp (including microseconds).
     * 
     * Useful for logging multiple messages that share the same severity level, 
     * especially in loops or batch operations. 
     * 
     * Instead of logging each entry separately, you can construct multiple 
     * log entries and log them all at once for better efficiency.
     *
     * @param string $level The log severity level (e.g., 'INFO', 'ERROR').
     * @param string $message The main log message.
     * @param array<string,mixed> $context Optional contextual data for the log entry.
     *
     * @return string Return the formatted log entry in plain text, ending with a newline.
     * @see Entry
     */
    public static function entry(
        string $level, 
        string $message, 
        array $context = [],
    ): string
    {
        $message = self::isNovaLogger() 
            ? self::logger()->message($level, $message, $context)
            : NovaLogger::formatMessage($level, $message, '', $context);

        return $message . PHP_EOL;
    }

    /**
     * Close the logger or its active log streams.
     *
     * When $closeAll is true, closes each registered stream or handler
     * individually. Otherwise, closes the logger using its own close method.
     *
     * Returns false if the logger is unsupported or a close operation fails.
     *
     * @param bool $closeAll Whether to close all registered streams or handlers.
     *
     * @return void
     */
    public static function close(bool $closeAll = true): void
    {
        $logger = self::$logger;

        if (self::$logger === null) {
            return;
        }

        try {
            $isNovaLogger = self::isNovaLogger();

            if ($isNovaLogger || self::isMonologLogger()) {
                if (!$closeAll) {
                    $logger->close();
                    return;
                }

                /**
                 * @var \Monolog\Handler\StreamHandler|resource $handler
                 */
                foreach ($logger->getHandlers() as $handler) {
                    $isNovaLogger 
                        ? $logger->close($handler)
                        : $handler->close();
                }

                return;
            }

            if (method_exists($logger, 'close')) {
                $logger->close();
            }
        } 
        catch (Throwable) {} 
        finally {
            self::$logger = null;
        }
    }

    /**
     * Sets a debug trace to the active logger, if tracing is supported.
     *
     * This method forwards the given trace data to the internal logger
     * only when the logger instance supports tracing (NovaLogger).
     * If tracing is unavailable or unsupported, the call is safely ignored.
     *
     * @param array $trace Debug trace data (stack trace, context, metadata).
     *
     * @return bool Returns true when the trace was accepted by the logger,
     *              false when tracing is not supported or no logger is available.
     */
    public static function tracer(array $trace): bool
    {
        if(self::isNovaLogger()){
            self::logger()->setTracer($trace);
            return true;
        }

        return false;
    }

    /**
     * Read log entries from a log file using different access modes.
     *
     * This method supports three modes of reading logs:
     *
     * - Tail mode: Reads the most recent log entries by scanning the file
     *   backwards. Efficient for large files without loading everything into memory.
     *
     * - Stream mode: Reads the entire log file sequentially using a generator.
     *
     * - Follow mode: Continuously streams new log entries as they are appended
     *   to the file (similar to `tail -f`).
     *
     * The `$offset` parameter applies only to tail mode and defines how many of
     * the newest log entries are skipped before returning results.
     *
     * @param string|int $level Log level identifier or numeric value.
     * @param 1|2|3 $mode Read mode:
     *        - Logger::READ_MODE_TAIL Returns latest log entries using (default behavior)
     *        - Logger::READ_MODE_STREAM Streams entire file sequentially
     *        - Logger::READ_MODE_FOLLOW Live stream of appended log entries
     * @param int|null $lines Number of entries to return in (`tail` and `stream`) mode.
     *        - If null in tail mode default to `20`.
     *        - If null in stream mode, no limit will be applied.
     * @param int $offset Number of newest entries to skip (tail mode only).
     * @param float|int $sleep Delay in seconds between polling iterations in `follow` mode.
     * @param int|null $megabytes Maximum memory allowed for tail buffering in megabytes.
     *
     * @return Generator|array<int, string>|null
     *         - array: Tail mode results (ordered oldest → newest)
     *         - Generator: Stream or follow mode output
     *         - null: Log file does not exist
     *
     * @throws RuntimeException If the log file cannot be opened.
     * @throws InvalidArgumentException If an invalid mode is provided.
     * 
     * @see \Luminova\Command\FileTail for CLI file tailing implementation.
     *
     * @example - Examples:
     * ```php
     * // Get last 20 entries
     * Logger::tail(LogLevel::ERROR);
     *
     * // Paginated tail (skip latest 20, get next 20)
     * Logger::tail(LogLevel::ERROR, Logger::READ_MODE_TAIL, 20, 20);
     *
     * // Stream full file
     * foreach (Logger::tail(LogLevel::ERROR, Logger::READ_MODE_STREAM, lines: 50) as $line) {
     *     echo $line;
     * }
     *
     * // Follow new log entries (tail -f behavior)
     * foreach (Logger::tail(LogLevel::ERROR, Logger::READ_MODE_FOLLOW) as $line) {
     *     echo $line;
     * }
     * ```
     */
    public static function tail(
        string|int $level, 
        int $mode = self::READ_MODE_TAIL,
        ?int $lines = 20, 
        int $offset = 0,
        float|int $sleep = 1,
        ?int $megabytes = null
    ): Generator|array|null
    {
        $extension = '.log';

        if(self::isNovaLogger()){
            $extension = self::logger()->getExtension();
            $path = self::logger()->getPath();
        } else{
            $path = Luminova::root('/writeable/logs/');
        }

        $level = LogLevel::resolve($level) ?? $level;
        $extension = ($level === LogLevel::METRICS)
            ? '.json'
            : $extension;

        $filename = "{$path}{$level}{$extension}";

        if (!is_file($filename)) {
            return null;
        }

        $fp = fopen($filename, 'rb');

        if ($fp === false) {
            throw new RuntimeException(
                "Unable to open log file: {$filename}"
            );
        }

        $memoryLimit = null;
        $startMemory = null;

        if($megabytes !== null && $megabytes > 0){
            $memoryLimit = Runtime::safeMemoryLimit($megabytes);
            $startMemory = memory_get_usage(true);
        }

        try{
            return match($mode) {
                self::READ_MODE_FOLLOW => self::fFollow($fp, $filename, $sleep, $memoryLimit, $startMemory),
                self::READ_MODE_STREAM => self::fRead($fp, $lines, $memoryLimit, $startMemory),
                self::READ_MODE_TAIL   => self::fChunk($fp, $lines ?? 20, $offset, $memoryLimit, $startMemory),
                default => throw new InvalidArgumentException(sprintf(
                    'Invalid log tail mode: %s. Supported modes: (%s)',
                    $mode,
                    'follow, stream or tail'
                ))
            };
        } finally {
            fclose($fp);
        }
    }

    /**
     * Dispatch a log message to a local or remote destination.
     *
     * The destination is resolved from `$to`, which may be a log level,
     * email address, URL (Slack or generic webhook), Telegram chat ID,
     * or `null` to use configured defaults.
     *
     * Resolution flow:
     * - Log level → write locally unless marked dispatchable.
     * - Null → resolve from configured destinations.
     * - Email / URL / Slack Hook / Telegram → send to remote handler.
     *
     * If resolution falls back to a log level, the message is logged locally.
     * An exception is thrown only when an explicit destination is provided
     * but cannot be resolved.
     *
     * @param string|int|null $to Target destination or `null` for auto-resolve.
     * @param string $message Log message content.
     * @param array<string|int,mixed> $context Optional context data.
     *
     * @return void
     * @throws InvalidArgumentException If `$to` is invalid or unsupported.
     * @throws RuntimeException If a dispatch handler is unavailable or misconfigured.
     */
    public static function dispatch(string|int|null $to, string $message, array $context = []): void 
    {
        if(!$message || trim($message) === ''){
            return;
        }

        $level = LogLevel::CRITICAL;

        if ($to !== null && LogLevel::has($to)) {
            if (!self::isDispatchable($to)) {
                self::log($to, $message, $context);
                return;
            }

            $level = $to;
        }

        $to = self::getRemoteDestination($to ?? LogLevel::ERROR);
        
        if (LogLevel::has($to)) {
            self::log($to, $message, $context);
            return;
        }

        $isValidDestination = false;

        if ($to) {
            $isValidDestination = true;
            $logger = self::logger()->setLevel($level);

            if(self::isTelegramChatId($to)) {
                self::assertInterface('Telegram dispatch');
                $logger->telegram($to, self::getTelegramToken(), $message, $context);
            } elseif (Validator::isEmail($to)) {
                self::assertInterface('Email dispatch');
                $logger->mail($to, $message, $context); 
            } elseif(Validator::isUrl($to)) {
                $isSlack = str_contains($to, 'hooks.slack.com');

                self::assertInterface($isSlack ? 'Slack dispatch' : 'Remote dispatch');
                $isSlack 
                    ? $logger->slack($to, $message, $context) 
                    : $logger->remote($to, $message, $context);
            } else{
                $isValidDestination = false;
            }

            $logger = null;
        }
        
        if(!$isValidDestination){
            throw new InvalidArgumentException(sprintf(
                'Invalid log destination "%s". Expected a log level, email, URL, or Telegram chat ID. ' .
                'Configure "logger.mail.logs", "logger.remote.logs", "logger.slack.webhook", or Telegram bot credentials in your environment.',
                (string) $to
            ));
        }

        self::logger()->setLevel(LogLevel::DEBUG);
    }

    /**
     * Sends a log message to a remote server via HTTP POST.
     *
     * This function sends a log message to a specified remote server using HTTP POST.
     * The function validates the URL and ensures that the log message is not empty.
     * If the URL is invalid or the log message is empty, the function returns without performing any action.
     *
     * @param string $url The URL of the remote server to send the log message to.
     * @param string $message The log message to be sent.
     * @param array<string|int,mixed> $context Optional context data to append.
     *
     * @return void
     * @throws InvalidArgumentException If the provided URL is invalid.
     * @throws RuntimeException         If the logger doesn't support remote logging functionality.
     */
    public static function remote(string $url, string $message, array $context = []): void 
    {
        if(!$url || trim($message) === ''){
            return;
        }

        self::assertInterface('Remote');
        
        if(!Validator::isUrl($url)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid logger destination: "%s" was provided. A valid URL is required.', 
                $url
            ));
        }

        self::logger()->remote($url, $message, $context);
    }

    /**
     * Sends a log message via email.
     *
     * This method validates the email address and message, then sends the log message
     * to the specified email address using the configured logger.
     *
     * @param string $email The email address to send the log message to.
     * @param string $message The log message to be sent.
     * @param array<string|int,mixed> $context Optional context data to append.
     *
     * @return void
     *
     * @throws InvalidArgumentException If the provided email address is invalid.
     * @throws RuntimeException         If the logger doesn't support email functionality.
     */
    public static function mail(string $email, string $message, array $context = []): void 
    {
        if(!$email || trim($message) === ''){
            return;
        }

        self::assertInterface('Email');

        if (!Validator::isEmail($email)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid logger destination: "%s" was provided. A valid email address is required.', 
                $email
            ));
        }

        self::logger()->mail($email, $message, $context); 
    }

    /**
     * Sends a log message to a Telegram chat using the Telegram Bot API.
     *
     * @param string|int $chatId The chat ID to send the message to.
     * @param string $message The log message to send.
     * @param array<string|int,mixed> $context Optional context data to append.
     *
     * @return void
     * @throws InvalidArgumentException If the provided chat Id is invalid.
     * @throws RuntimeException         If the logger doesn't support telegram logging functionality.
     */
    public static function telegram(string|int $chatId, string $message, array $context = []): void 
    {
        if(!$chatId || trim($message) === ''){
            return;
        }

        self::assertInterface('Telegram');

        if (!self::isTelegramChatId($chatId)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid logger destination: "%s" was provided. A valid telegram both chat Id is required.', 
                $chatId
            ));
        }

        self::logger()->telegram(
            $chatId, 
            self::getTelegramToken(), 
            $message, 
            $context
        ); 
    }

    /**
     * Send a log message to a Slack channel using an incoming webhook.
     *
     * This delivers markdown formatted message to Slack via the webhook URL.
     *
     * @param string $webhookUrl Slack incoming webhook URL.
     * @param string $message The log message content.
     * @param array<string,mixed> $context Optional context data to append.
     *
     * @return void
     * @throws InvalidArgumentException If the provided webhook URL is invalid.
     */
    public static function slack(string $webhookUrl, string $message, array $context = []): void 
    {
        if(!$webhookUrl || trim($message) === ''){
            return;
        }

        self::assertInterface('Slack');

        if (!Validator::isUrl($webhookUrl)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid logger destination: "%s" was provided. A valid Slack incoming webhook URL is required.', 
                $webhookUrl
            ));
        }

        self::logger()->slack($webhookUrl, $message, $context); 
    }

    /**
     * Determine whether a log entry should be dispatched.
     * 
     * @param string|int $to Log level name or numeric severity.
     *
     * @return bool Returns true if the log level should be dispatched,
     *              false otherwise.
     */
    private static function isDispatchable(string|int $to): bool
    {
        $dispatches = (array) Env::get('logger.dispatch.levels', []);

        if (!$dispatches) {
            return LogLevel::isCritical($to);
        }

        return in_array($to, $dispatches, true);
    }

    /**
     * Determines the appropriate log destination based on the environment.
     * 
     * In production, prioritizes:
     * 1. Email log address (`logger.mail.logs`)
     * 2. Remote log URL (`logger.remote.logs`)
     * 3. Slack log webhook URL (`logger.slack.webhook`)
     * 3. Telegram chat ID (`logger.telegram.bot.chat.id`)
     * Falls back to the provided destination if none are set.
     *
     * @param string $to The fallback destination provided.
     *
     * @return string Return the resolved destination.
     */
    private static function getRemoteDestination(string $to): string
    {
        $result = Env::get('logger.mail.logs')
            ?: Env::get('logger.remote.logs')
            ?: Env::get('logger.slack.webhook')
            ?: Env::get('logger.telegram.bot.chat.id')
            ?: $to;

        return (string) $result;
    }

    /**
     * Check driver instance is of NovaLogger.
     *
     * @return bool
     */
    private static function isNovaLogger(): bool
    {
        return self::logger() instanceof NovaLogger;
    }

    /**
     * Check driver instance is of Monolog Logger.
     *
     * @return bool
     */
    private static function isMonologLogger(): bool
    {
        return self::logger() instanceof \Monolog\Logger;
    }

    /**
     * Get the telegram bot token.
     * 
     * @return string|null Return telegram token or null.
     */
    private static function getTelegramToken(): ?string
    {
        return self::$telegramToken ??= Env::get('logger.telegram.bot.token');
    }

    /**
     * Validates if the given input is a valid Telegram chat ID.
     *
     * This method checks if the provided chat ID is in the correct format for Telegram
     * and if a Telegram bot token is set in the environment configuration.
     *
     * @param string|int $chatId The chat ID to validate. Can be a string or an integer.
     *
     * @return bool Returns true if the chat ID is valid and a Telegram bot token is set,
     *              false otherwise.
     */
    private static function isTelegramChatId(string|int $chatId): bool
    {
        if(!self::getTelegramToken()){
            return false;
        }

        return $chatId && preg_match('/^\d{5,12}$|^-100\d{10,13}$|^-\d{5,12}$/', (string) $chatId) === 1;
    }

    /**
     * Asserts that logger instance is a NovaLogger class.
     * 
     * @param string $prefix Error message prefix.
     * @return void
     */
    private static function assertInterface(string $prefix): void 
    {
        if(self::isNovaLogger()){
            return;
        }

        throw new RuntimeException(sprintf(
            '%s logging requires %s, your provided logger interface: %s is not supported.', 
            $prefix.
            NovaLogger::class,
            get_class(self::logger() ?? '')
        ), ErrorCode::NOT_SUPPORTED);
    }

    /**
     * Asserts that the current logger instance implements the PSR LoggerInterface.
     *
     * This method checks if the logger obtained from getLogger() implements
     * the PSR LoggerInterface. If it doesn't, a RuntimeException is thrown.
     *
     * @throws RuntimeException If the logger does not implement LoggerInterface.
     *                          The exception includes details about the invalid logger class
     *                          and the required interface.
     * @return void
     */
    private static function assertPsrLogger(): void 
    {
        if(self::logger() instanceof LoggerInterface){
            return;
        }

        throw new RuntimeException(sprintf(
            'Invalid Logger Interface: "%s", Your logger class must implement "%s".', 
            get_class(self::logger() ?? ''),
            LoggerInterface::class,
        ), ErrorCode::NOT_SUPPORTED);
    }

    /**
     * Reads the last lines of a log file efficiently.
     *
     * Reads the file backwards in bounded chunks until the requested number
     * of lines has been collected. The amount of data read into memory is
     * limited to the configured chunk size and memory budget.
     *
     * @param resource $fp File pointer.
     * @param int $lines Number of lines to return.
     * @param int $offset Number of lines to skip from the end.
     *
     * @return array
     */
    private static function fChunk(
        mixed $fp,
        int $lines,
        int $offset,
        ?int $memoryLimit = null,
        ?int $startMemory = null
    ): array 
    {
        $lines = max(1, $lines);
        $offset = max(0, $offset);
        $required = $lines + $offset;
        $chunkSize = 65536;

        if($memoryLimit !== null){
            $chunkSize = min(
                $chunkSize,
                max(4096, intdiv($memoryLimit, 2))
            );
        }

        if (fseek($fp, 0, SEEK_END) !== 0) {
            return [];
        }

        $position = ftell($fp);

        if ($position === false || $position <= 0) {
            return [];
        }

        $buffer = '';
        $result = [];

        while ($position > 0 && count($result) < $required) {
            if (
                $memoryLimit !== null
                && memory_get_usage(true) - $startMemory >= $memoryLimit
            ) {
                break;
            }

            $size = min($chunkSize, $position);

            $position -= $size;

            if (fseek($fp, $position, SEEK_SET) !== 0) {
                break;
            }

            $chunk = fread($fp, $size);

            if ($chunk === false || $chunk === '') {
                break;
            }

            $buffer = $chunk . $buffer;
            $parts = explode("\n", $buffer);
            $buffer = array_shift($parts) ?? '';


            for ($i = count($parts) - 1; $i >= 0; --$i) {
                $result[] = rtrim($parts[$i], "\r");

                if (count($result) >= $required) {
                    break;
                }
            }

            if (count($result) >= $required) {
                break;
            }

            if (connection_aborted()) {
                break;
            }
        }

        if (
            $position === 0 &&
            $buffer !== '' &&
            count($result) < $required
        ) {
            $result[] = rtrim($buffer, "\r");
        }


        if ($offset > 0) {
            $result = array_slice($result, $offset);
        }

        $result = array_slice($result, 0, $lines);

        return array_reverse($result);
    }

    /**
     * File tail follow log file entries.
     *
     * @param mixed $fp
     * @param string $filename
     * @param int $sleep
     * @param int|null $memoryLimit
     * @param int|null $startMemory
     * 
     * @return Generator
     */
    private static function fFollow(
        mixed $fp,
        string $filename,
        float|int $sleep = 1,
        ?int $memoryLimit = null,
        ?int $startMemory = null
    ): Generator 
    {
        fseek($fp, 0, SEEK_END);
        $position = ftell($fp);

        while (true) {
            if (
                $memoryLimit !== null
                && memory_get_usage(true) - $startMemory >= $memoryLimit
            ) {
                break;
            }

            clearstatcache(true, $filename);

            $size = filesize($filename);

            if ($size === false) {
                break;
            }

            if ($size < $position) {
                fseek($fp, 0, SEEK_SET);
                $position = 0;
            }

            if ($size > $position) {
                fseek($fp, $position);

                yield from self::fRead($fp);

                $position = ftell($fp);
            }

            if (connection_aborted()) {
                break;
            }

            uwait($sleep);
        }
    }

    /**
     * File tail all log file entries.
     *
     * @param mixed $fp
     * @param int|null $lines
     * @param int|null $memoryLimit
     * @param int|null $startMemory
     * 
     * @return Generator
     */
    private static function fRead(
        mixed $fp, 
        ?int $lines = null,
        ?int $memoryLimit = null,
        ?int $startMemory = null
    ): Generator
    {
        $count = 0;

        while (($line = fgets($fp)) !== false) {
            if (
                $memoryLimit !== null
                && memory_get_usage(true) - $startMemory >= $memoryLimit
            ) {
                break;
            }

            yield rtrim($line, "\r\n");

            if ($lines !== null && ++$count >= $lines) {
                break;
            }

            if(connection_aborted()){
                break;
            }
        }
    }
}