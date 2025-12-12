<?php
declare(strict_types=1);
/**
 * Luminova Framework PHP stream wrapper.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Base;

/**
 * @see https://luminova.ng/docs/0.0.0/abstract-classes/base-stream-wrapper
 */
abstract class AbstractStreamWrapper
{
    /**
     * The most recently registered stream wrapper protocol.
     * 
     * @var string|null $protocol
     */
    protected static ?string $protocol = null;

    /**
     * Registered stream wrapper protocols grouped by class.
     *
     * @var array<class-string, array{protocol:?string,protocols:array<string, true>}>
     */
    private static array $registered = [];

    /**
     * The stream context associated with the current wrapper instance.
     *
     * PHP automatically initializes this property when the wrapper is used.
     *
     * @var resource|null
     */
    public mixed $context = null;

    /**
     * Initialize the stream wrapper.
     */
    public function __construct(){}
    
    /**
     * Register this class as a PHP stream wrapper.
     *
     * Existing registrations are accepted only if the protocol is already
     * tracked by this class.
     *
     * @param string $protocol The stream wrapper protocol to register.
     *
     * @return bool Returns true if the protocol is successfully registered.
     * 
     * @see self::reassign()
     */
    public static function register(string $protocol): bool
    {
        if (self::hasProtocol($protocol)) {
            return self::isTracked($protocol);
        }

        if (!stream_wrapper_register($protocol, static::class)) {
            return false;
        }

        return self::updateRegistry('protocol', $protocol)
            && self::updateRegistry('protocols', [$protocol => true]);
    }

    /**
     * Replace an existing stream wrapper registration with this class.
     *
     * @param string $protocol The stream wrapper protocol to reassign.
     *
     * @return bool Returns true if the protocol is successfully reassigned.
     * 
     * @see self::register()
     */
    public static function reassign(string $protocol): bool
    {
        if (self::hasProtocol($protocol)) {
            if (!self::unregister($protocol)) {
                return false;
            }
        }

        if (!stream_wrapper_register($protocol, static::class)) {
            return false;
        }

        return self::updateRegistry('protocol', $protocol)
            && self::updateRegistry('protocols', [$protocol => true]);
    }

     /**
     * Unregister a stream wrapper protocol.
     *
     * @param string $protocol The stream wrapper protocol to unregister.
     *
     * @return bool Returns true if the protocol is successfully unregistered.
     * 
     * @see self::untrack()
     */
    public static function unregister(string $protocol): bool
    {
        if (!stream_wrapper_unregister($protocol)) {
            return false;
        }

        self::untrack($protocol);

        return true;
    }

    /**
     * Remove a stream wrapper protocol from this class's registry.
     *
     * If the protocol is currently active, its active reference is also cleared.
     *
     * @param string $protocol The stream wrapper protocol to untrack.
     *
     * @return void
     */
    public static function untrack(string $protocol): void
    {
        unset(self::$registered[static::class]['protocols'][$protocol]);

        if (self::protocol() === $protocol) {
            self::updateRegistry('protocol', null);
        }
    }

    /**
     * Restore a previously unregistered built-in stream wrapper protocol.
     *
     * @param string $protocol The built-in stream wrapper protocol to restore.
     *
     * @return bool Returns true if the protocol is successfully restored.
     */
    public static function restore(string $protocol): bool
    {
        if (!stream_wrapper_restore($protocol)) {
            return false;
        }

        return self::updateRegistry('protocol', $protocol)
            && self::updateRegistry('protocols', [$protocol => true]);
    }

    /**
     * Extract the protocol scheme and URI from an external stream path.
     *
     * @param string $path The external stream path to parse.
     *
     * @return array{protocol:string,uri:string}|false Returns the extracted scheme and URI, or false if the path is invalid.
     */
    protected static function scheme(string $path): array|false
    {
        if (!preg_match('#^(?<protocol>[^:]+)://(?<uri>.+)$#', $path, $matches)) {
            return false;
        }

        return [
            'protocol' => $matches['protocol'],
            'uri'      => $matches['uri']
        ];
    }

    /**
     * Check whether a stream wrapper protocol is registered by this class
     * and currently available in the PHP runtime.
     *
     * @param string $protocol The stream wrapper protocol to check.
     *
     * @return bool Returns true if the protocol is tracked and currently registered.
     * 
     * @see self::isTracked()
     * @see self::hasProtocol()
     */
    public static function isRegistered(string $protocol): bool
    {
        return self::isTracked($protocol) 
            && self::hasProtocol($protocol);
    }

    /**
     * Check whether a stream wrapper protocol is registered in the PHP runtime.
     *
     * @param string $protocol The stream wrapper protocol to check.
     *
     * @return bool Returns true if the protocol is registered.
     */
    public static function hasProtocol(string $protocol): bool
    {
        return in_array($protocol, stream_get_wrappers(), true);
    }

    /**
     * Check whether a stream wrapper protocol is tracked by this class.
     *
     * @param string $protocol The stream wrapper protocol to check.
     *
     * @return bool Returns true if the protocol is tracked.
     */
    public static function isTracked(string $protocol): bool
    {
        return isset(
            self::$registered[static::class]['protocols'][$protocol]
        );
    }

    /**
     * Get all stream wrapper protocols available in the current PHP runtime.
     *
     * @return array<int, string> Returns a list of registered stream wrapper protocols.
     */
    public static function wrappers(): array
    {
        return stream_get_wrappers();
    }

    /**
     * Get all protocols tracked as registered through this class.
     *
     * @return array<string, true> Returns an associative array of registered protocols.
     */
    public static function protocols(): array
    {
        return self::$registered[static::class]['protocols'] 
            ?? [];
    }

    /**
     * Get the most recently registered stream wrapper protocol.
     *
     * @return string|null Returns the most recently registered protocol, or null if none is set.
     */
    public static function protocol(): ?string
    {
        return self::$registered[static::class]['protocol'] 
            ?? null;
    }
        
    /**
     * Update the stream wrapper registration registry.
     *
     * @param 'protocol'|'protocols' $context The registry entry to update.
     * @param array|string|null $value The value to store or merge into the registry.
     *
     * @return bool Returns true if the registry is successfully updated.
     */
    public static function updateRegistry(
        string $context,
        array|string|null $value = null
    ): bool 
    {
        $class = static::class;

        if ($context === 'protocol') {
            self::$registered[$class]['protocol'] = $value;
            return true;
        }

        if ($context !== 'protocols' || $value === null) {
            return false;
        }

        self::$registered[$class]['protocols'] = array_merge(
            self::$registered[$class]['protocols'] ?? [],
            $value
        );

        return true;
    }

    /**
     * Opens a stream for reading or writing.
     *
     * @param string $path The path to the resource.
     * @param string $mode Stream access mode.
     * @param int $options Stream opening flags.
     * @param string|null &$openedPath Resolved stream path.
     *
     * @return bool Return true on success, false on failure.
     */
    public function stream_open(
        string $path,
        string $mode,
        int $options = 0,
        ?string &$openedPath = null
    ): bool {
        return false;
    }

    /**
     * Reads data from the stream.
     *
     * @param int $count Maximum number of bytes to read.
     *
     * @return string Returns the next portion of stream content.
     */
    public function stream_read(int $count): string|false
    {
        return false;
    }

    /**
     * Writes data to the open stream.
     *
     * @param string $data The data to write.
     * 
     * @return int The number of bytes written.
     */
    public function stream_write(string $data): int
    {
        return 0;
    }

    /**
     * Check whether the stream has reached EOF.
     *
     * @return bool Returns true when no more data is available.
     */
    public function stream_eof(): bool
    {
        return true;
    }

    /**
     * Get the current stream position.
     *
     * @return int Returns the current byte offset.
     */
    public function stream_tell(): int
    {
        return 0;
    }

    /**
     * Seek to a specific stream position.
     * 
     * @param int $offset The offset to seek to
     * @param int $whence SEEK_SET, SEEK_CUR, or SEEK_END.
     * 
     * @return bool
     */
    public function stream_seek(
        int $offset, 
        int $whence = SEEK_SET
    ): bool
    {
        return false;
    }

    /**
     * Close the stream.
     *
     * @return void
     */
    public function stream_close(): void
    {
    }

    /**
     * Flush buffered stream data.
     *
     * @return bool Return true on successful flush, false on failure.
     */
    public function stream_flush(): bool
    {
        return true;
    }

    /**
     * Retrieve stream statistics.
     * 
     * @return array|false Returns stream metadata, false on failure.
     */
    public function stream_stat(): array|false
    {
        return false;
    }

    /**
     * Retrieve the underlying stream resource.
     *
     * @param int $as
     * 
     * @return mixed
     */
    public function stream_cast(int $as): mixed
    {
        return false;
    }

    /**
     * Change stream options.
     *
     * @param int $option
     * @param int $arg1
     * @param int $arg2
     * 
     * @return bool
     */
    public function stream_set_option(
        int $option,
        int $arg1,
        int $arg2
    ): bool 
    {
        return false;
    }

    /**
     * Lock or unlock the stream.
     *
     * @param int $operation
     * 
     * @return bool
     */
    public function stream_lock(int $operation): bool
    {
        return false;
    }

    /**
     * Truncate the stream.
     *
     * @param int $newSize
     * 
     * @return bool
     */
    public function stream_truncate(int $newSize): bool
    {
        return false;
    }

    /**
     * Retrieves metadata for a stream URL.
     *
     * @param string $path Stream URL.
     * @param int $flags Stream metadata flags.
     *
     * @return array|false Returns stream metadata or false on failure.
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return false;
    }

    /**
     * Deletes a file.
     *
     * @param string $path The path to the file.
     * 
     * @return bool Return true on success, false on failure.
     */
    public function unlink(string $path): bool
    {
        return false;
    }

    /**
     * Renames a file or directory.
     *
     * @param string $from The current path.
     * @param string $to The new path.
     * 
     * @return bool Return true on success, false on failure.
     */
    public function rename(string $from, string $to): bool
    {
        return false;
    }

    /**
     * Create a directory.
     *
     * @param string $path
     * @param int $mode
     * @param int $options
     * 
     * @return bool
     */

     /**
     * Create a directory with given permission mode.
     *
     * @param string $path The directory path to create.
     * @param int $mode The directory permission mode (default: `0775`).
     * @param int $options Options to create directory with (e.g, `STREAM_MKDIR_RECURSIVE`).
     * 
     * @return bool Return true on success, false on failure.
     */
    public function mkdir(
        string $path, 
        int $mode = 0775, 
        int $options = 0
    ): bool
    {
        return false;
    }

    /**
     * Remove a directory.
     *
     * @param string $path The path to remove.
     * 
     * @return bool Return true if the directory was successfully removed, false otherwise.
     */
    public function rmdir(string $path, int $options = 0): bool
    {
        return false;
    }

    /**
     * Copy a file from a source path to a destination.
     *
     * @param string $from The source file path to copy from.
     * @param string $to The destination file path to copy to.
     * 
     * @return bool Return true if the file was successfully copied, false otherwise.
     */
    public function copy(string $from, string $to): bool
    {
        return false;
    }

    /**
     * Change file or directory metadata.
     *
     * @param string $path
     * @param integer $option
     * @param mixed $value
     * 
     * @return bool
     */
    public function stream_metadata(
        string $path,
        int $option,
        mixed $value
    ): bool {
        return false;
    }

    /**
     * Open a directory.
     *
     * @param string $path The directory to open.
     * 
     * @return bool Return true on success, false on failure.
     */
    public function dir_opendir(string $path, int $options = 0): bool
    {
        return false;
    }

    /**
     * Read the next directory entry.
     *
     * @return string|false Return the name of the next entry.
     */
    public function dir_readdir(): string|false
    {
        return false;
    }

    /**
     * Rewind the directory pointer.
     *
     * @return bool
     */
    public function dir_rewinddir(): bool
    {
        return false;
    }

    /**
     * Close the directory handle.
     *
     * @return bool
     */
    public function dir_closedir(): bool
    {
        return true;
    }
}