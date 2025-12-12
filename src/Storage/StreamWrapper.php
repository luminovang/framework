<?php
declare(strict_types=1);
/**
 * Luminova Framework stream wrapper.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 * @see https://www.macs.hw.ac.uk/~hwloidl/docs/PHP/function.stream-wrapper-register.html
 */
namespace Luminova\Storage;

use function Luminova\Funcs\make_dir;
use Luminova\Base\AbstractStreamWrapper;
use Luminova\Exceptions\{ErrorCode, RuntimeException};

/**
 * @see https://luminova.ng/docs/0.0.0/storages-files-directories/file-stream-wrapper
 */
class StreamWrapper extends AbstractStreamWrapper
{
    /**
     * The full path of the file or directory, excluding the scheme.
     * 
     * @var string $fullPath 
     */
    protected string $fullPath = '';

    /**
     * The URI scheme (e.g., "foo") for this stream wrapper.
     * 
     * @var string|null $scheme
     */
    protected ?string $scheme = null;

    /**
     * Registered schemes associated with the StreamWrapper.
     * 
     * @var array $schemes
     */
    private static array $schemes = [];

    /**
     * File or directory resource currently opened by this wrapper.
     * 
     * @var resource|null $resource
     */
    protected mixed $resource = null;

    /**
     * List of entries in the currently opened directory.
     * 
     * @var array|null $dirEntries 
     */
    private static ?array $dirEntries = null;

    /**
     * Index of the current position within the directory entries.
     * 
     * @var int $dirIndex
     */
    private static int $dirIndex = 0;

    /**
     * {@inheritDoc}
     */
    public static function register(string $scheme): bool
    {
        if(!parent::register($scheme)){
            return false;
        }

        self::$schemes[$scheme] = $scheme;
        self::$dirEntries = null;
        self::$dirIndex = 0;
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function stream_open(string $path, string $mode, int $options = 0, ?string &$openedPath = null): bool 
    {
        $scheme = self::scheme($path);

        if ($scheme !== false) {
            $this->scheme = $scheme['protocol'];
            $this->fullPath = $scheme['uri'];
        } 

        if (!isset(self::$schemes[$this->scheme])) {
            return false;
        }

        $directory = dirname($this->fullPath);

        if (!is_dir($directory) && !make_dir($directory, 0755)) {
            return false;
        }

        $this->resource = fopen($this->fullPath, $mode);

        if ($this->resource) {
            $openedPath = $this->fullPath; 
            return true; 
        }

        return false;
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_read(int $count): string 
    {
        $read = $this->call('fread', $count);

        return ($read === false) 
            ? ''
            : $read;
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_write(string $data): int 
    {
        $write = $this->call('fwrite', $data);
        return ($write === false) 
            ? 0 
            : $write;
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_seek(int $offset, int $whence = SEEK_SET): bool 
    {
        $seek = $this->call('fseek', $offset, $whence);
        return ($seek === false) 
            ? false 
            : $seek === 0;
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_tell(): int 
    {
        $tell = $this->call('ftell');
        return ($tell === false) 
            ? 0 
            : $tell;
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_close(): void 
    {
        $this->call('fclose');
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_eof(): bool 
    {
        return $this->call('feof');
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_stat(): array 
    {
        $stat = $this->call('fstat');

        return ($stat === false) 
            ? []
            : $stat;
    }

    /**
     * {@inheritDoc}
     * 
     * @throws RuntimeException Throws if no resource is found.
     */
    public function stream_flush(): bool 
    {
        return (bool) $this->call('fflush');
    }

    /**
     * {@inheritDoc}
     */
    public function unlink(string $path): bool 
    {
        if (!$this->setLocalUriPath($path)){
            return false;
        }

        if (file_exists($this->fullPath)) {
            return unlink($this->fullPath);
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function rename(string $from, string $to): bool
    {
        $scheme = self::scheme($to);

        if ($scheme === false || !$this->setLocalUriPath($from)){
            return false;
        }

        return rename($this->fullPath, $scheme['uri']);
    }

    /**
     * {@inheritDoc}
     */
    public function mkdir(string $path, int $mode = 0775, int $options = 0): bool
    {
        $recursive = (bool) ($options & STREAM_MKDIR_RECURSIVE);

        if (!$this->setLocalUriPath($path) || is_dir($path)){
            return false;
        }

        return mkdir($this->fullPath, $mode, $recursive);
    }
        
    /**
     * {@inheritDoc}
     */
    public function copy(string $from, string $to): bool
    {
        $scheme = self::scheme($to);

        if ($scheme === false || !$this->setLocalUriPath($from)){
            return false;
        }

        return copy($this->fullPath, $scheme['uri']);
    }

    /**
     * {@inheritDoc}
     */
    public function rmdir(string $path, int $options = 0): bool
    {
        if (!$this->setLocalUriPath($path)){
            return false;
        }

        return rmdir($this->fullPath);
    }

    /**
     * {@inheritDoc}
     */
    public function url_stat(string $path, int $flags): array
    {
        if (!$this->setLocalUriPath($path)){
            return [];
        }

        $stat = stat($this->fullPath);
        return ($stat === false) 
            ? []
            : $stat;
    }
   
    /**
     * {@inheritDoc}
     */
    public function dir_readdir(): string|false
    {
        if (is_array(self::$dirEntries) && isset(self::$dirEntries[self::$dirIndex])) {
            return self::$dirEntries[self::$dirIndex++];
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function dir_opendir(string $directory, int $options = 0): bool
    {
        if (!$this->setLocalUriPath($directory)){
            return false;
        }

        if (is_dir($this->fullPath)) {
            if(scandir($this->fullPath) !== false){
                self::$dirEntries = scandir($this->fullPath);
                self::$dirIndex = 0;
                return true;
            }
        }

        return false;
    }

    /**
     * {@inheritDoc}
     * 
     * > Always returns true.
     */
    public function dir_rewinddir(): bool
    {
        self::$dirIndex = 0;
        return true;
    }

    /**
     * {@inheritDoc}
     *
     * > Always returns true.
     */
    public function dir_closedir(): bool
    {
        self::$dirEntries = null;
        self::$dirIndex = 0;
        return true;
    }

    /**
     * Checks if the current resource is valid.
     *
     * @return bool Return true if a valid resource, false otherwise.
     */
    protected function isResource(): bool 
    {
        return $this->resource !== null 
            && is_resource($this->resource);
    }

    /**
     * Calls a function on the open resource, if available.
     *
     * @param string $fn The function name to call.
     * @param mixed ...$arguments Arguments to pass to the function.
     * 
     * @return mixed Return the result of the function, or false on failure.
     * @throws RuntimeException Throws if no resource is found.
     */
    protected function call(string $fn, mixed ...$arguments): mixed 
    {
        if($this->isResource()){
            return $fn($this->resource, ...$arguments);
        }

        throw new RuntimeException(
            "Operation '{$fn}' is not allowed because the resource is invalid or unavailable.",
            ErrorCode::NOT_ALLOWED
        );
    }

    /**
     * Sets the context for local operations based on the path.
     *
     * @param string $path The path to parse and set.
     * 
     * @return bool Return true if context is successfully set.
     */
    protected function setLocalUriPath(string $path): bool
    {
        $matches = self::scheme($path);

        if ($matches === false) {
            return false;
        }

        $this->scheme = $matches['protocol'];
        $this->fullPath = $matches['uri'];

        if (!isset(self::$schemes[$this->scheme])) {
            return false;
        }

        return true;
    }
}