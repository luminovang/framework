<?php
declare(strict_types=1);
/**
 * Luminova Framework Class-Scope Route Error Attribute.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Attributes;

use \Attribute;

/**
 * @see https://luminova.ng/docs/0.0.0/attributes/assert-controllers-include-attr
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class AllowIncludes
{
    /**
     * Allows direct PHP include/require statements in this class.
     *
     * When enabled, the debugger will skip include/require enforcement.
     */
    public function __construct() {}
}