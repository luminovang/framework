<?php 
declare(strict_types=1);
/**
 * Luminova Framework Template SelfKeyword Engine.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Template\Engines;

use \Throwable;
use Luminova\Runtime;

/**
 * SelfKeyword is an abstract class that provides a mechanism 
 * for template isolation in Luminova Framework.
 * 
 * When template isolation is enabled, it prevents direct access to properties 
 * of `App\Application` via `$this->propertyName`.
 * Instead, it allows access to properties using `$self->propertyName`, 
 * and template variables can be accessed directly as `$varName` instead of `$this->varName`.
 */
abstract class SelfKeyword
{
    /**
     * Internal object identifier.
     * 
     * @var int $objectId
     */
    private readonly int $objectId;

    /**
     * Creates a new instance self.
     */
    public function __construct() 
    {  
        $this->objectId = spl_object_id($this); 
    }

    /**
     * Get the current class object ID
     *
     * @return int Return class object ID.
     */
    public final function getObjectId(): int
    {
        return $this->objectId;
    }

    /**
     * Compare object ID.
     * 
     * This checks if self id has changed since initialized.
     * 
     * @return bool Return true if ID matches the current class object ID.
     */
    public final function isSameObject(): bool 
    {
        try{
            return $this->objectId === Runtime::get(Runtime::TEMPLATE_CONTEXT);
        } finally {
            Runtime::remove(Runtime::TEMPLATE_CONTEXT, false);
        }
    }

    /**
     * Method proxy handler.
     * 
     * Handles attempts to access properties 
     * or methods that are not accessible or do not exist.
     *
     * @param string $name The name of the property or method being accessed.
     * @param array $arguments The arguments passed to the method, if applicable.
     * 
     * @return mixed Return value of the property or method, if applicable.
     * 
     * @throws Throwable When an error occurs during property or method access.
     * @throws \Luminova\Exceptions\LogicException When `$self` is accessed in non-isolation mode.
     * @throws \Luminova\Exceptions\BadMethodCallException When a method is called that does not exist.
     */
    abstract public function __call(string $name, array $arguments): mixed;

    /**
     * Property proxy handler.
     * 
     * Handles attempts to access properties that are not accessible or do not exist.
     *
     * @param string $name The name of the property being accessed.
     * 
     * @return mixed Return value of the property, if applicable.
     * 
     * @throws Throwable When an error occurs during property access.
     * @throws \Luminova\Exceptions\LogicException When `$self` is accessed in non-isolation mode.
     */
    abstract public function __get(string $name): mixed;

    /**
     * Property proxy handler.
     * 
     * Handles attempts to modify properties that are not accessible or do not exist.
     *
     * @param string $name The name of the property being modified.
     * @param mixed $value The value to assign to the property.
     * 
     * @return void
     * 
     * @throws Throwable When an error occurs during property modification.
     * @throws \Luminova\Exceptions\LogicException When `$self` is accessed in non-isolation mode.
     */
    abstract public function __set(string $name, mixed $value): void;

    /**
     * Property proxy handler.
     * 
     * Handles attempts to check if a property is set or not.
     *
     * @param string $name The name of the property being checked.
     * 
     * @return bool Return true if the property is set, false otherwise.
     * 
     * @throws Throwable When an error occurs during property check.
     * @throws \Luminova\Exceptions\LogicException When `$self` is accessed in non-isolation mode.
     */
    abstract public function __isset(string $name): bool;

    /**
     * Property proxy handler.
     * 
     * Handles attempts to unset a property that is not accessible or does not exist.
     *
     * @param string $name The name of the property being unset.
     * 
     * @return void
     */
    abstract public function __unset(string $name): void;
}