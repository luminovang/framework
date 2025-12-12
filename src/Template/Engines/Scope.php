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

use \Throwable;
use Luminova\Template\View;
use Luminova\Exceptions\BadMethodCallException;

/**
 * {@inheritDoc}
 *
 * Grants scoped access to the application object, exported services, and view options,
 * while preventing direct access to `$this` inside templates.
 * 
 * @mixin \Luminova\Template\View
 * 
 * @category View
 * @property \Luminova\Foundation\Core\AbstractApplication|null $app
 * @property \Luminova\Template\Engines\Layout|null $layout
 * 
 * @since 3.6.8
 */
final class Scope extends SelfKeyword
{
    /**
     * Creates a new Scope wrapper for template isolation.
     *
     * @param View $view The current view instance.
     * 
     * > The class replaces `$this` in templates as `$self`.
     */
    public function __construct(public readonly View $view)
    {
        // Detach app from view for isolation mode
        $this->view->isIsolationObject = true;

        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    public function __call(string $method, array $arguments): mixed
    {
        try {
            return $this->view->call($method, $arguments, true);
        } catch(BadMethodCallException $e){
            if(method_exists($this->view, $method)){
                return $this->view->{$method}(...$arguments);
            }

            throw $e;
        } catch(Throwable $e){
            throw $e;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function __set(string $name, mixed $value): void 
    {
        $this->view->__set($name, $value);
    }

    /**
     * {@inheritDoc}
     *
     * First checks the view's internal property registry.
     * If not found, logs a critical error and returns null.
     */
    public function __get(string $property): mixed
    {
        // if($property === 'view'){
        //     return $this->view;
        // }

        if($property === 'layout'){
            return $this->view->layout;
        }

        if($property === 'app'){
            return $this->view->app;
        }

        $result = $this->view->getProperty(
            $property, 
            any: true, 
            resolve: false
        );

        if($result === View::KEY_NOT_FOUND){
            return $this->view->__log($property);
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function __isset(string $property): bool
    {
        return $this->view->__isset($property);
    }

    /**
     * {@inheritDoc}
     */
    public function __unset(string $property): void 
    {
        $this->view->__unset($property);
    }
}