<?php
declare(strict_types=1);
/**
 * Luminova Framework storage system.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Storage;

use Luminova\Base\AbstractStreamWrapper;
use Luminova\Exceptions\RuntimeException;

/**
 * @see https://luminova.ng/docs/0.0.0/storages-files-directories/code-evaluation-stream-wrapper
 */
final class PhpEvalStream extends AbstractStreamWrapper
{
    /**
     * Default stream wrapper protocol.
     */
    private const PROTOCOL = 'luminova.eval';

    /**
     * Stream content.
     */
    private string $content = '';

    /**
     * Current stream read position.
     */
    private int $position = 0;

    /**
     * {@inheritDoc}
     */
    public static function register(?string $protocol = null): bool
    {
        return parent::register($protocol ?? self::PROTOCOL);
    }

    /**
     * Evaluates PHP code through the registered stream wrapper.
     *
     * Encodes the source code into a URL-safe Base64 string and
     * executes it using include, allowing the evaluated code to
     * return a value like a regular PHP file.
     *
     * @param string $code PHP source code to evaluate.
     * @param string|null $protocol Optional stream wrapper protocol.
     *
     * @return mixed Returns the value returned by the evaluated code.
     * @throws RuntimeException If the stream wrapper cannot be registered.
     */
    public static function eval(string $code, ?string $protocol = null): mixed
    {
        $protocol ??= self::PROTOCOL;

        if (!self::register($protocol)) {
            throw new RuntimeException(
                'Failed to register PHP evaluation stream.'
            );
        }

        $encoded = rtrim(strtr(base64_encode($code), '+/', '-_'), '=');

        return include $protocol . '://' . $encoded;
    }

    /**
     * {@inheritDoc}
     * 
     * Opens the URL containing encoded PHP source.
     *
     * Decodes the source code from the stream URL and prepares
     * it for execution by the PHP include mechanism.
     */
    public function stream_open(
        string $path,
        string $mode,
        int $options = 0,
        ?string &$openedPath = null
    ): bool 
    {
        [$protocol, $encoded] = array_pad(explode('://', $path, 2), 2, null);

        if ($encoded === null || !self::isTracked($protocol)) {
            return false;
        }

        $encoded = strtr($encoded, '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);

        $code = base64_decode($encoded, true);

        if ($code === false) {
            return false;
        }

        $this->content = "<?php {$code};";
        $this->position = 0;
        $openedPath = $path;

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function stream_read(int $count): string
    {
        $data = substr($this->content, $this->position, $count);
        $this->position += strlen($data);

        return $data;
    }

    /**
     * {@inheritDoc}
     */
    public function stream_eof(): bool
    {
        return $this->position >= strlen($this->content);
    }

    /**
     * {@inheritDoc}
     */
    public function stream_tell(): int
    {
        return $this->position;
    }

    /**
     * {@inheritDoc}
     */
    public function stream_stat(): array|false
    {
        $stat = stat(__FILE__);

        if ($stat === false) {
            return false;
        }

        $size = strlen($this->content);
        $stat['size'] = $stat[7] = $size;

        return $stat;
    }

    /**
     * {@inheritDoc}
     */
    public function url_stat(string $path, int $flags): array|false
    {
        return $this->stream_stat();
    }
}