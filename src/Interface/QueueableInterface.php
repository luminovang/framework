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
namespace Luminova\Interface;

/**
 * Contract for tasks that can be dispatched to a queue for background execution.
 *
 * Implementing classes must be invokable so the queue worker can execute them.
 * They must also specify whether the task should be automatically deleted
 * after successful execution.
 */
interface QueueableInterface extends InvokableInterface
{
    /**
     * Determine whether the background task should be deleted after successful execution.
     *
     * @return bool True to delete the task after successful execution,
     *              false to retain it.
     */
    public function deleteOnCompletion(): bool;
}