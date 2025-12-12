<?php
declare(strict_types=1);
/**
 * Luminova Framework Class-Scope CLI Route Group Attribute
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Attributes;

use \Attribute;
use Luminova\Exceptions\RouterException;

#[Attribute(Attribute::TARGET_CLASS)]
final class Group
{
    /**
     * Defines a unique command group to CLI controllers.
     *
     * This attribute assigns a group name to a routable CLI controller, so all commands
     * within that group share a common name during command routing execution. Each controller can
     * only have **one group**.
     *
     * @param string $name The command group name (e.g., 'foo').
     * 
     * @throws RouterException If an invalid command group name is provided.
     * @since 3.5.6
     * @link https://luminova.ng/docs/0.0.0/routing/dynamic-uri-segment-routing
     * @link https://luminova.ng/docs/0.0.0/attributes/cli-class-scope-group-attr
     *
     * @example Usage:
     * Command: (`php index.php foo <arguments> <options>`)
     * ```php
     * namespace App\Controllers\Cli;
     * 
     * use Luminova\Base\Cli\AbstractController;
     * use Luminova\Attributes\Group;
     *
     * #[Group(name: 'foo')]
     * class Command extends AbstractController {
     *      // Must match the group name
     *      protected string $group = 'foo';
     *
     *      // Command implementations here
     * }
     * ```
     * > Note: Only one group can be assigned per controller class.
     */
    public function __construct(public string $name) {}
}