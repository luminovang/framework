<?php
declare(strict_types=1);
/**
 * Luminova Framework abstract Config class for managing application configurations.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Base;

use \ReflectionObject;
use \JsonSerializable;
use \ReflectionProperty;
use \Psr\Log\AbstractLogger;
use Luminova\Exceptions\InvalidArgumentException;
use Luminova\Interface\{RequestInterface, LazyObjectInterface};

/**
 * @see https://luminova.ng/docs/0.0.0/abstract-classes/base-configs
 */
abstract class AbstractConfig implements LazyObjectInterface, JsonSerializable
{
    /**
     * Initialize the configuration instance and trigger the creation hook.
     */
    public function __construct()
    {
        $this->onCreate();
    }

    /**
     * Runs after the instance is created.
     *
     * Use this method to override properties or perform initialization.
     */
    protected function onCreate(): void {}

    /**
     * Magic getter for accessing defined properties.
     *
     * Returns the property value if it exists on the object,
     * otherwise returns null.
     *
     * @param string $key Property name.
     * @return mixed|null Return property value or null.
     */
    public function __get(string $key): mixed
    {
        return property_exists($this, $key)
            ? $this->{$key}
            : null;
    }

    /**
     * Magic setter for defining properties.
     *
     * @param string $property Property name.
     * @param mixed $value Property value.
     * 
     * @return void
     */
    public function __set(string $property, mixed $value): void
    {
        $this->{$property} = $value;
    }

    /**
     * Magic method caller for instance context.
     *
     * Calls the method if it exists on the object,
     * otherwise returns null instead of throwing an error.
     *
     * @param string $method Method name.
     * @param array $arguments Method arguments.
     * 
     * @return mixed|null Return method result or null.
     */
    public function __call(string $method, array $arguments): mixed
    {
        if(!method_exists($this, $method)){
            return null;
        }

        return $this->{$method}(...$arguments);
    }

    /**
     * Magic method caller for static context.
     *
     * Calls the static method if it exists on the class,
     * otherwise returns null instead of throwing an error.
     *
     * @param string $method Method name.
     * @param array $arguments Method arguments.
     * 
     * @return mixed|null Return method result or null.
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        if(!method_exists(static::class, $method)){
            return null;
        }

        return static::class::{$method}(...$arguments);
    }

    /**
     * Get all object properties (declared + dynamic) as an associative array.
     *
     * @return array<string,mixed> Return properties.
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Ensure the current instance matches the expected configuration class.
     *
     * Throws if the instance is not of the expected type.
     *
     * @param class-string<AbstractConfig> $expected Fully qualified class name to validate against.
     * 
     * @return void
     * @throws InvalidArgumentException If the instance is not of the expected type.
     */
    public final function assertInstanceOf(string $expected): void
    {
        if (!is_a($expected, AbstractConfig::class, true)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid expected class: "%s" must extend "%s".',
                $expected,
                AbstractConfig::class
            ));
        }

        if($this instanceof $expected){
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'Invalid configuration instance: expected "%s", got "%s".',
            $expected,
            static::class
        ));
    }

    /**
     * Check if the current instance matches the expected configuration class.
     *
     * Validates that $expected is itself a subclass of Configuration,
     * then checks if $this is an instance of it.
     *
     * @param class-string<AbstractConfig> $expected Fully qualified class name.
     * 
     * @return bool Returns true if instance matches, otherwise false.
     */
    public final function isInstanceOf(string $expected): bool
    {
        return $this instanceof $expected;
    }

    /**
     * Build a custom HTML template for log email notifications.
     *
     * Return a string to override the default template,
     * or null to fall back to the built-in template.
     *
     * @param RequestInterface $request Current request instance.
     * @param AbstractLogger $logger Logger instance.
     * @param string $message Log message.
     * @param string $level Log level (e.g. info, warning, error).
     * @param array<string|int,mixed> $context Additional log data.
     *
     * @return string|null Return the HTML email template or null to use default.
     * @see App\Config\Logger
     */
    public static function getEmailLogTemplate(
        RequestInterface $request,
        AbstractLogger $logger,
        string $message,
        string $level,
        array $context
    ): ?string
    {
        return null;
    }

    /**
     * Convert the configuration object into an array.
     *
     * Includes public properties by default. Protected properties can optionally
     * be included when requested. Static properties are also included.
     *
     * @param bool $includeProtected Whether to include protected instance properties.
     *
     * @return array<string, mixed> Returns the configuration properties as an associative array.
     */
    public final function toArray(bool $includeProtected = false): array
    {
        $ref = new ReflectionObject($this);
        $filter = ReflectionProperty::IS_PUBLIC;

        if ($includeProtected) {
            $filter |= ReflectionProperty::IS_PROTECTED;
        }

        $data = [];

        foreach ($ref->getProperties($filter) as $property) {
            $static = $property->isStatic();

            if (!$static && !$property->isInitialized($this)) {
                continue;
            }

            $data[$property->getName()] = $property->getValue(
                $static ? null : $this
            );
        }

        return $data;
    }
}