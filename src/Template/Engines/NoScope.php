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
namespace Luminova\Template\Engines;

use Luminova\Debugger\Tracer;
use Luminova\Exceptions\LogicException;

/**
 * Guard object used when template isolation is disabled.
 *
 * Prevents access to the `$self` keyword and throws a logic exception
 * whenever an unsupported interaction occurs.
 *
 * The exception includes the file and line where `$self` was accessed
 * to simplify debugging during development.
 *
 * @throws LogicException When `$self` is accessed in non-isolation mode.
 */
final class NoScope extends SelfKeyword
{
    /**
     * {@inheritDoc}
     * 
     * Handles access to inaccessible or undefined properties.
     *
     * @return never
     * @throws LogicException When accessed.
     */
    public function __get(string $property): never
    {
        self::e();
    }

    /**
     * {@inheritDoc}
     * 
     * Handles attempts to modify inaccessible or undefined properties.
     *
     * @return never
     * @throws LogicException When accessed.
     */
    public function __set(string $property, mixed $value): never
    {
        self::e();
    }

    /**
     * {@inheritDoc}
     * 
     * Handles attempts to check if property isset.
     * 
     * @return bool Always return false.
     */
    public function __isset(string $property): false
    {
        return false;
    }

    /**
     * {@inheritDoc}
     * 
     * Handles attempts to unset inaccessible or undefined properties.
     *
     * @return never
     * @throws LogicException When accessed.
     */
    public function __unset(string $property): never
    {
        self::e();
    }

    /**
     * {@inheritDoc}
     * 
     * Handles calls to inaccessible or undefined methods.
     *
     * @return never
     * @throws LogicException When accessed.
     */
    public function __call(string $method, array $arguments): never
    {
        self::e();
    }

    /**
     * {@inheritDoc}
     * 
     * Handles attempts to convert the guard to a string.
     *
     * @return never
     * @throws LogicException When accessed.
     */
    public function __toString(): never
    {
        self::e();
    }

    /**
     * Throws a logic exception with the original access location.
     *
     * @return never
     * @throws LogicException When `$self` is accessed in non-isolation mode.
     */
    private static function e(): never
    {
        [$file, $line] = Tracer::trace(2);

        $exception = new LogicException(
            'The "$self" keyword is only available in isolation mode. ' .
            'Enable template isolation via "App\Config\Template->$templateIsolation" to use it.'
        );

        if ($file) {
            $exception->setLine($line)->setFile($file);
        }

        throw $exception;
    }
}