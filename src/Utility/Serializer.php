<?php
declare(strict_types=1);
/**
 * Luminova Framework Anonymous class and closure serializer.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Utility;

use \Closure;
use \PhpToken;
use \Throwable;
use \ParseError;
use Luminova\Runtime;
use \ReflectionClass;
use Luminova\Luminova;
use \ReflectionFunction;
use Luminova\Config\Env;
use Luminova\Debugger\Tracer;
use Luminova\Storage\PhpEvalStream;
use Luminova\Exceptions\RuntimeException;

/**
 * @see https://luminova.ng/docs/0.0.0/utilities/anonymous-serializer
 */
final class Serializer
{
    /**
     * @var string VERSION
     */
    public const VERSION = '1.0.0';

    /**
     * @var string SIGN_ALGO
     */
    private const SIGN_ALGO = 'sha256';

    /**
     * Return types pattern
     * 
     * @var string TYPE_PATTERN
     */
    private const TYPE_PATTERN = '[\\\\\w|?&\s]+';

    /**
     * Closure function expression.
     *
     * Supports optional static closures.
     *
     * @var string CLOSURE_FN
     */
    private const CLOSURE_FN = '(?:static\s+)?'
        . 'function\s*\([^)]*\)\s*'
        . '(?:use\s*\([^)]*\))?\s*(?::\s*'
        . self::TYPE_PATTERN
        . ')?\s*\{';

    /**
     * Arrow function expression.
     *
     * Supports optional static arrow functions and optional return types.
     *
     * @var string ARROW_FN
     */
    private const ARROW_FN = '(?:static\s+)?fn\s*\([^)]*\)\s*(?::\s*' 
        . self::TYPE_PATTERN 
        . ')?\s*=>';

    /**
     * Test whether a string is a serialized closure function expression.
     *
     * Supports optional static arrow and closure functions and optional return types.
     *
     * @var string ARROW_FN
     */
    private const SERIALIZED_CLOSURE_TEST = '/s:4:"body";s:\d+:"\s*(?:' .
        self::CLOSURE_FN . '|' .
        self::ARROW_FN .
    ')/s';

    /**
     * Match a full named closure function expression.
     *
     * Supports optional static closures, parameters, use variables,
     * return types, and closure body extraction.
     *
     * Examples:
     *
     * - `function () {}`
     * - `static function ($value) use ($item): string {}`
     *
     * @var string CLOSURE_FN_CAPTURE
     */
    private const CLOSURE_FN_CAPTURE = '/^(static\s+)?'
        . 'function\s*\((.*?)\)\s*'
        . '(?:use\s*\((.*?)\))?\s*(?::\s*(' 
        . self::TYPE_PATTERN
        . '))?\s*\{(.*?)\}\s*;?\s*$/s';

    /**
     * Match a full arrow function expression.
     *
     * Supports optional static arrow functions, parameters,
     * return types, and expression body extraction.
     *
     * Examples:
     *
     * - `fn($value) => $value`
     * - `static fn(): string => 'value'`
     *
     * @var string ARROW_FN_CAPTURE
     * // (?:static\s+) For none capture static
     */
    private const ARROW_FN_CAPTURE = '/^(static\s+)?'
        . 'fn\s*\((.*?)\)\s*(?::\s*(' 
        . self::TYPE_PATTERN 
        . '))?\s*=>\s*(.*)$/s';

    /**
     * Extract a closure function expression from serialized code.
     *
     * Supports optional static closures, use declarations,
     * return types, and closure bodies.
     *
     * @var string CLOSURE_MATCH
     */
    private const CLOSURE_MATCH = '/^\s*'
        . '(?:static\s+)?'
        . 'function\s*'
        . '\(.*?\)\s*'
        . '(?:use\s*\(.*?\))?'
        . '(?::\s*' . self::TYPE_PATTERN . ')?'
        . '\s*\{/s';

    /**
     * Extract an arrow function expression from serialized code.
     *
     * Supports optional static arrow functions, return types,
     * and ignores trailing serialized metadata.
     *
     * @var string ARROW_FN_MATCH
     */
    private const ARROW_FN_MATCH = '/^\s*((?:static\s+)?fn\s*\(.*?\)\s*(?::\s*' . 
        self::TYPE_PATTERN . 
    ')?\s*=>\s*.+?)(?:,\s*.*)?$/s';

    /**
     * @var string ANONYMOUS_CLASS_BODY
     */
    private const ANONYMOUS_CLASS_BODY = '(?:\s*\([^)]*\))?'
        . '(?:\s+extends\s+[\w\\\\]+)?'
        . '(?:\s+implements\s+[\w\\\\,\s]+)?'
        . '\s*\{/s';

    /**
     * @var string ANONYMOUS_CLASS_MATCH
     */
    private const ANONYMOUS_CLASS_MATCH = '/^\s*'
        . 'new\s+class'
        . self::ANONYMOUS_CLASS_BODY;

    /**
     * @var string SERIALIZED_CLASS_TEST
     */
    private const SERIALIZED_CLASS_TEST = '/s:4:"body";s:\d+:"\s*new\s+class\b'
        . self::ANONYMOUS_CLASS_BODY;

    /**
     * @var string ANONYMOUS_CLASS_CAPTURE
     */
    private const ANONYMOUS_CLASS_CAPTURE = '/^new\s+class\s*'
        . '(?:\((.*?)\))?\s*'
        . '(?:extends\s+([\\\\\w]+)\s*)?'
        . '(?:implements\s+([\\\\\w]+(?:\s*,\s*[\\\\\w]+)*)\s*)?'
        . '\{(.*)\}\s*;?\s*$/s';

    /**
     * @var array MAGIC_CONSTANTS
     */
    private const MAGIC_CONSTANTS = [
        T_FILE       => '__FILE__',
        T_LINE       => '__LINE__',
        T_DIR        => '__DIR__',
        T_CLASS_C    => '__CLASS__',
        T_FUNC_C     => '__FUNCTION__',
        T_METHOD_C   => '__METHOD__',
        T_NS_C       => '__NAMESPACE__',
        // T_TRAIT_C    => '__TRAIT__',
    ];

    /**
     * @var array<int,object> $registry
     */
    private static array $registry = [];

    /**
     * @var array<string,Closure> $cache
     */
    private static array $cache = [];

    /**
     * Private constructor to prevent direct instantiation.
     *
     * @param array $payload The closure data payload.
     */
    private function __construct(private array $payload) {}

    /**
     * Returns the data to be serialized.
     *
     * @return array Returns the data to be serialized.
     */
    public function __serialize(): array
    {
        return $this->payload;
    }

    /**
     * Awake the object from serialized data.
     *
     * @param array $data The data to unserialize.
     * @return void
     */
    public function __unserialize(array $data): void
    {
        $this->payload = $data;
    }

    /**
     * Serializes an anonymous class or closure into a storable string representation.
     *
     * The generated payload contains the source code and execution context needed
     * to recreate the original object, including captured variables, scope
     * information, and bound object context when available.
     *
     * An optional HMAC signature can be added to the payload to verify its
     * integrity before restoration.
     *
     * Supports anonymous classes, regular closures, and arrow functions,
     * including closures that capture variables from their surrounding scope.
     *
     * @param object $anonymous The anonymous class instance or closure to serialize.
     * @param bool $sign Whether to sign the serialized payload for integrity verification.
     * @param string|null $key Optional signing key. 
     *      Defaults to `env('app.key')` when signing is enabled.
     *
     * @return string Returns the serialized representation of the anonymous class or closure.
     *
     * @throws RuntimeException If serialization fails due to unsupported values,
     *                          source extraction errors, or other serialization errors.
     *
     * @example - Serializing a closure:
     * ```php
     * $fn = function ($name) {
     *     return "Hello, {$name}!";
     * };
     *
     * $serialized = Serializer::serialize($fn);
     * ```
     *
     * @example - Serializing an anonymous class:
     * ```php
     * $object = new class('World') {
     *     public function __construct(private string $name) {}
     *
     *     public function greet(): string {
     *         return "Hello, {$this->name}!";
     *     }
     * };
     *
     * $serialized = Serializer::serialize($object);
     * ```
     */
    public static function serialize(
        object $anonymous, 
        bool $sign = true,
        ?string $key = null
    ): string
    {
        try{
            $payload = self::encode($anonymous);

            if($sign){
                $payload['sig'] = self::sign($payload, $key);
            }

            return serialize(new self($payload));
        } catch (Throwable $e) {
            self::error($e, depth: 2);
        }

        return '';
    }

    /**
     * Restores an anonymous class instance or closure from a serialized string.
     *
     * This method validates and parses the serialized payload, restores the
     * original source code and execution context, including captured variables,
     * scope information, and bound object context when available.
     *
     * The restored object is cached internally to avoid unnecessary recreation
     * of identical anonymous classes or closures.
     *
     * Optional signature verification settings can be provided to validate
     * the integrity and authenticity of the serialized payload before restoration.
     *
     * @param string $serialized Serialized payload generated by {@see self::serialize()}.
     * @param array{key?:?string,allowed_classes?:?string[]} $options Optional restoration options:
     *     - `key`: Optional signing key for payload signature verification.
     *     - `allowed_classes` - Optional list of classes to allow.
     *
     * @return object|null Returns the restored anonymous class instance or closure,
     *                     or null if the input is not a recognized serialized payload.
     *
     * @throws RuntimeException If the payload is invalid, signature verification
     *                          fails, or restoration fails.
     *
     * @example - Restoring a closure:
     * ```php
     * $fn = function ($name) {
     *     return "Hello, {$name}!";
     * };
     *
     * $serialized = Serializer::serialize($fn);
     * $closure = Serializer::unserialize($serialized);
     *
     * echo $closure('World'); // Hello, World!
     * ```
     *
     * @example - Restoring an anonymous class:
     * ```php
     * $serialized = Serializer::serialize($object);
     * $restored = Serializer::unserialize($serialized);
     *
     * echo $restored->greet(); // Hello, World!
     * ```
     */
    public static function unserialize(string $serialized, array $options = []): ?object
    {
        if(!self::isAnonymous($serialized)){
            return null;
        }
        
        $data = self::parse($serialized, $options);

        $key = Luminova::hash(
            'xxh128', 
            $data['sig'] ?? $serialized, 
            fallbackAlgo: 'md5'
        );

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        return self::decode(
            $data,
            $data['head'] ?? [],
            $key,
        );
    }

    /**
     * Determines whether serialized data contains a closure payload.
     *
     * Checks whether the serialized data matches the expected object signature
     * and closure payload format generated by this serializer.
     *
     * Performs a lightweight format check without deserializing or validating
     * the closure implementation.
     *
     * @param string $serialized The serialized data to inspect.
     *
     * @return bool True if the data matches the expected closure payload format,
     *              otherwise false.
     */
    public static function isClosure(string $serialized): bool
    {
        return self::isValidSerialized(
            $serialized,
            [self::SERIALIZED_CLOSURE_TEST]
        );
    }

    /**
     * Determines whether serialized data contains an anonymous function or class.
     *
     * Checks whether the serialized data matches the expected object signature
     * and either a closure or anonymous class payload format.
     *
     * Performs a lightweight format check without deserializing the data.
     *
     * @param string $serialized The serialized data to inspect.
     *
     * @return bool True if the data contains a closure or anonymous class payload,
     *              otherwise false.
     */
    public static function isAnonymous(string $serialized): bool
    {
        return self::isValidSerialized(
            $serialized,
            [self::SERIALIZED_CLOSURE_TEST, self::SERIALIZED_CLASS_TEST]
        );
    }

    /**
     * Validates a serialized closure payload and its optional signature.
     *
     * This method verifies that the serialized data contains a valid closure
     * payload, safely restores the serializer object, and checks the payload
     * integrity using its stored signature when applicable.
     *
     * The signing key can be provided through options or resolved from the
     * application configuration when required.
     *
     * @param string $serialized Serialized closure payload to validate.
     * @param array{key?:?string,allowed_classes?:string[]} $options Validation options:
     *      - `key` Signing key used to verify the payload signature.
     *      - `allowed_classes` - Optional list of classes to allow.
     *
     * @return bool True if the serialized closure payload is valid, otherwise false.
     *
     * @throws RuntimeException If signature verification requires a key that is not available.
     */
    public static function isValid(string $serialized, array $options = []): bool
    {
        if(!self::isAnonymous($serialized)){
            return false;
        }

        $data = self::phpUnserialize(
            $serialized, 
            $options
        );

        return $data !== null && self::validate(
            $data->payload, 
            $options['key'] ?? null
        );
    }

    /**
     * Validates serialized data against the expected 
     * object signature and payload patterns.
     *
     * First verifies that the serialized data starts with this serializer's
     * class signature, then checks whether it matches any of the supplied
     * payload patterns.
     *
     * An empty pattern list accepts any serialized object matching the
     * expected class signature.
     *
     * @param string $serialized The serialized data to validate.
     * @param array $patterns Regular expression patterns used to validate the payload.
     *
     * @return bool True if the serialized data matches the expected signature
     *              and at least one supplied pattern, otherwise false.
     */
    private static function isValidSerialized(string $serialized, array $patterns): bool
    {
        $serialized = trim($serialized);
        
        if ($serialized === '') {
            return false;
        }

        $class = self::class;
        $length = strlen($class);

        if (!str_starts_with($serialized, "O:{$length}:\"{$class}\"")) {
            return false;
        }

        if ($patterns === []) {
            return true;
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $serialized) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Encodes a closure into a serializable representation.
     *
     * Extracts the closure source code, captured variables, scope information, and
     * bound object reference required to rebuild the closure later. The generated
     * payload preserves the original execution context, including namespace,
     * class scope, and `$this` binding when available.
     *
     * The closure code is processed to replace PHP magic constants with their
     * original resolved values, and captured variables are converted into metadata
     * that can be restored during decoding.
     *
     * @param Closure|object $anonymous Closure instance to encode.
     *
     * @return array Serializable closure payload.
     *
     * @throws RuntimeException If the closure source code cannot be extracted.
     */
    private static function encode(object $anonymous): array
    {
        $isFunction = ($anonymous instanceof Closure);
        $reflection = $isFunction
            ? new ReflectionFunction($anonymous)
            : new ReflectionClass($anonymous);

        if(!$isFunction && !$reflection->isAnonymous()){
            throw new RuntimeException(sprintf(
                'Expected an anonymous class instance found: %s.',
                get_debug_type($anonymous)
            ));
        }
        
        [$code, $namespace, $function] = self::extract($reflection);

        if(!$code){
            throw new RuntimeException(sprintf(
                'Failed to serialize anonymous %s.',
                $isFunction ? 'function' : 'class'
            ));
        }

        $code = self::normalize($code);

        try{
            [
                $id,
                $class,
                $variables,
                $namespace,
                $thisObject
            ] = $isFunction 
                ? self::functionInfo($reflection, $anonymous, $namespace)
                : self::classInfo($reflection, $anonymous, $code, $namespace);

            if ($id !== null) {
                self::$registry[$id] = $thisObject;
            }

            $filename = $reflection->getFileName();

            $payload = [
                'head'     => [
                    'ver'  => self::VERSION,
                    'ns'   => trim((string) $namespace),
                    'an'   => (int) !$isFunction,
                ],
                'sig'     => null,
                'body'    => $code,
                'use'     => $variables,
                'scope'   => (string) $class,
                'this'    => $id,
            ];

            if($function !== null){
                $payload['head']['fn'] = $function;
                $payload['head']['fp'] = $filename;
            }

            if(!Runtime::isProduction()){
                $payload['head']['file'] = $filename;
                $payload['head']['line'] = $reflection->getStartLine();
            }

            return $payload;
        } finally {
            $reflection = null;
            $thisObject = null;
        }
    }

    /**
     * Undocumented function
     *
     * @param ReflectionFunction $reflection
     * @param Closure $closure
     * @param string|null $namespace
     * 
     * @return array
     */
    private static function functionInfo(
        ReflectionFunction $reflection, 
        Closure $closure,
        ?string $namespace = null
    ): array 
    {
        $key = null;
        $class = null;
        $scope = $reflection->getClosureScopeClass();
        $thisObject = $reflection->getClosureThis();

        if ($thisObject !== null) {
            $key = spl_object_hash($closure) 
                . spl_object_id($thisObject);
        }

        if($scope !== null){
            $class = $scope->getName();
            $namespace = $scope->getNamespaceName();

            $scope = null;
        }

        return [
            $key,
            $class,
            self::getUseVariables($reflection->getStaticVariables()),
            $namespace,
            $thisObject
        ];
    }

    /**
     * Undocumented function
     *
     * @param ReflectionClass $reflection
     * @param object $object
     * @param string|null $namespace
     * 
     * @return array
     */
    private static function classInfo(
        ReflectionClass $reflection, 
        object $object,
        string $code,
        ?string $namespace = null
    ): array 
    {
        $class = $reflection->getName();
        $namespace = $reflection->getNamespaceName();

        return [
            null,
            $class,
            self::getStaticVariables($reflection, $object, $code),
            $namespace,
            null
        ];
    }

    /**
     * Extracts and prepares constructor arguments from an anonymous class.
     *
     * Parses the anonymous class instantiation expression to identify its
     * constructor arguments, then matches each argument to the corresponding
     * reflected property. Property values are converted into serializable
     * metadata so they can be restored when rebuilding the anonymous class.
     *
     * Supported property values include:
     * - Closures, stored as placeholders for reassignment during restoration.
     * - Objects, serialized for later restoration.
     * - Scalars, arrays, and null values, stored directly.
     *
     * Unsupported values or serialization failures trigger an exception.
     *
     * @param ReflectionClass $reflection Reflected anonymous class.
     * @param object $object Anonymous class instance.
     * @param string $code Source code containing the class instantiation.
     *
     * @return array Returns serialized property metadata indexed by property name.
     * @throws RuntimeException If value is not allowed
     */
    private static function getStaticVariables(
        ReflectionClass $reflection,
        object $object,
        string $code
    ): array 
    {
        preg_match('/new\s+class\s*\((.*?)\)/s', $code, $matches);

        if(!isset($matches[1])){
            return [];
        }

        $properties = [];

        foreach(explode(',', $matches[1]) as $pos => $var){
            if(!str_starts_with($var, '$')){
                continue;
            }

            $property = $reflection->getProperties()[$pos] ?? null;

            if($property === null){
                continue;
            }

            $name = ltrim($var, '$');

            $properties[$name] = self::parseStaticVariable(
                $name, 
                $property->isStatic()
                    ? $property->getValue()
                    : $property->getValue($object)
            );
        }

        return $properties;
    }

    /**
     * Normalize the serialized closure string ending.
     *
     * Removes serialization artifacts such as trailing separators and
     * extra closing brackets added when a closure is passed directly
     * as an argument to a serializer.
     *
     * Handles both traditional closures and arrow functions:
     *
     * - Normal closures: `function () {}`
     * - Arrow functions: `fn() => new Class()`
     *
     * Example:
     *
     * Input:
     * `fn() => new \stdClass())`
     *
     * Output:
     * `fn() => new \stdClass()`
     *
     * @param string $code The serialized closure code.
     * @param bool   $isArrow Whether the closure is an arrow function.
     *
     * @return string The normalized closure code.
     */
    private static function trimEnd(string $code, bool $isArrow = false): string
    {
        // Remove trailing separators but preserve internal formatting.
        $code = rtrim($code, " \t\n\r\0\x0B;,");

        // Normal closure already ends correctly.
        if (!$isArrow && str_ends_with($code, '}')) {
            return $code;
        }

        // Handle direct serialize(fn() => new Class()) case:
        // fn() => new \stdClass()
        // becomes:
        // fn() => new \stdClass()
        //          )
        if ($isArrow && preg_match('/\R\s*\)\s*$/', $code)) {
            $code = preg_replace('/\R\s*\)\s*$/', '', $code);
            return rtrim($code);
        }

        // Count only when the end looks suspicious.
        $open  = substr_count($code, '(');
        $close = substr_count($code, ')');
        $excess = $close - $open;

        if ($close > $open && $excess >= 1) {
            // Arrow function has one extra bracket.
            // Normal closure has ");" wrapper.
            //$code = substr($code, 0, -($isArrow ? 1 : 2));
            $code = substr($code, 0, -$excess);
        }

        return rtrim($code, " \t\n\r\0\x0B;,");
    }

    /**
     * Normalize serialized closure code.
     *
     * Extracts the closure expression from serialized output and removes
     * serialization artifacts such as trailing separators or extra closing
     * brackets added when closures are passed directly as arguments.
     *
     * Supports:
     *
     * - Traditional closures: `function () {}`
     * - Arrow functions: `fn() => expression`
     *
     * If the code cannot be identified as a supported closure type, an
     * exception is thrown.
     *
     * @param string $code Serialized closure code.
     *
     * @return string Normalized closure code.
     *
     * @throws RuntimeException When the code is not a valid closure expression.
     */
    private static function normalize(string $code): string
    {
        return match(true) {
            preg_match(self::CLOSURE_MATCH, $code) === 1
                => self::trimEnd($code, false),
            preg_match(self::ARROW_FN_MATCH, $code) === 1
                => self::trimEnd($code, true),
            preg_match(self::ANONYMOUS_CLASS_MATCH, $code) === 1
                => self::trimEnd($code, false),
            default => throw new RuntimeException(
                'Incorrect closure code, failed serializing.'
            )
        };
    }

    /**
     * Resolves PHP magic constants using the original execution context.
     *
     * Retrieves execution metadata through the generated context function and
     * resolves supported magic constants using the original source location,
     * class, and namespace information. Falls back to the supplied default
     * value when the original context cannot be determined.
     *
     * Supported magic constants:
     * - __FILE__: Original source filename.
     * - __LINE__: Original source line number.
     * - __DIR__: Directory containing the original source file.
     * - __CLASS__: Original class name.
     * - __METHOD__: Original class and method name.
     * - __NAMESPACE__: Original namespace.
     *
     * @param string $name Magic constant name.
     * @param string $function Generated execution context function identifier.
     * @param mixed $default Original magic constant value used as fallback.
     *
     * @return mixed Returns the resolved magic constant value or its default.
     */
    public static function __(
        string $name,
        string $function,
        mixed $default
    ): mixed 
    {
        $function = "__{$function}";
        $options = $function();

        return match ($name) {
            '__FILE__'
                => Tracer::trace(2)[0] ?? ($options['filename'] ?: $default),
            '__LINE__'
                => Tracer::trace(2)[1] ?: $default,
            '__DIR__'
                => dirname(Tracer::trace(2)[0] ?? $options['filename']) ?: $default,
            '__CLASS__'
                => $options['class'] ?: $default,
            '__METHOD__'
                => ($options['class'] ?: $default) . '::' . $default,
            '__NAMESPACE__'
                => $options['namespace'] ?: $default,
            default => $default
        };
    }

    /**
     * Parse the serialized closure string and extract the payload data.
     *
     * @param string $serialized
     * @param array{key?:?string,allowed_classes?:?string[]} $options Optional unserialize options:
     *     - `key` - Optional sign key of serialized closure verification.
     *     - `allowed_classes` - Optional list of classes to allow.
     * 
     * 
     * @return array Returns the extracted payload data from the serialized closure.
     * @throws RuntimeException If the signature verification fails or if the serialized data is invalid.
     */
    private static function parse(string $serialized, array $options): array
    {
        $data = self::phpUnserialize(
            $serialized, 
            $options
        );

        if(
            $data === null 
            || !self::validate($data->payload, $options['key'] ?? null)
        ){
            self::error(
                new RuntimeException('Closure signature verification failed.'), 
                depth: 3
            );
        }

        return $data->payload;
    }

    /**
     * Unserialize code.
     *
     * @param string $serialized
     * @param array{allowed_classes?:?string[]} $options
     * 
     * @return object|null
     */
    private static function phpUnserialize(string $serialized, array $options): ?object
    {
        $classes = array_values($options['allowed_classes'] ?? []);
        $classes[] = self::class;

        $result = unserialize($serialized, [
            'allowed_classes' => array_unique($classes)
        ]);

        return is_object($result) ? $result : null;
    }

    /**
     * Validate closure signature.
     *
     * @param array $data The closure data payload to validate.
     * @param string|null $key The key to use for signature verification. If null, 
     *          the method will attempt to use the application key from the environment variables.
     * 
     * @return bool Returns true if the signature is valid or if no signature is present, 
     *      false if the signature is invalid.
     */
    private static function validate(array $data, ?string $key): bool
    {
        if($data === []){
            return false;
        }

        $sig = $data['sig'] ?? null;

        if($sig === null){
            return true;
        }

        $key = self::generateSignature($data, $key);

        if(!$key){
            self::error(new RuntimeException(
                'Application key is required to unserialize secured closure.'
            ), depth: 4);
        }

        $data['sig'] = null;
        $sig = base64_decode($sig);
        $expected = hash_hmac(self::SIGN_ALGO, serialize($data), $key, true);

        return hash_equals($expected, $sig);
    }

    /**
     * Generates a cryptographic signature for serialized closure payload data.
     *
     * The payload is serialized and signed using an HMAC algorithm with the
     * application signing key. The generated binary signature is encoded as
     * Base64 for safe storage or transmission.
     *
     * This signature is used to verify the integrity and authenticity of serialized
     * closure data before it is restored or executed.
     *
     * @param array $payload Data payload to sign.
     *
     * @return string Base64-encoded HMAC signature.
     *
     * @throws RuntimeException If no application signing key is available.
     */
    private static function sign(array $payload, ?string $key = null): string 
    {
        $key = self::generateSignature($payload, $key);

        if(!$key){
            throw new RuntimeException(
                'Application key is required to serialize closure with security.'
            );
        }

        $data = serialize($payload);

        return base64_encode(hash_hmac(
            self::SIGN_ALGO, 
            $data, 
            $key, 
            true
        ));
    }

    /**
     * Generate sign key.
     * 
     * @param array $data Closure payload for additionally key entropy.
     * @param string|null $key Optional base key.
     * 
     * @return string|null Return generate key or null if based key is not found.
     */
    private static function generateSignature(array $data, ?string $key = null): ?string
    {
        $key ??= Env::get('app.key');

        if (!$key) {
            return null;
        }

        $id = $data['this'] ?? '';
        $body = $data['body'] ?? '';
        $vars  = isset($data['use']) ? serialize($data['use']) : '';

        $scope = $data['scope'] ?? '';
        $namespace = $data['head']['ns'] ?? '';

        return Luminova::hash(
            'xxh128',
            $key . $namespace . $scope . $id . $body . $vars,
            fallbackAlgo: 'md5'
        );
    }

    /**
     * Extract closure or anonymous class source code and namespace from reflection.
     *
     * Reads the reflected source location, tokenizes the source, and extracts
     * the complete closure, arrow function, or anonymous class declaration.
     *
     * @param ReflectionFunction|ReflectionClass $reflection Closure or anonymous class reflection.
     *
     * @return array{0:?string,1:?string,2:?string} Extracted source code and namespace.
     */
    private static function extract(
        ReflectionFunction|ReflectionClass $reflection
    ): array
    {
        $lines = self::findLines($reflection);

        if ($lines === null) {
            return [null, null];
        }

        $tokens = PhpToken::tokenize('<?php ' . implode('', $lines));

        if ($reflection instanceof ReflectionClass) {
            return self::extractAnonymousClass($tokens);
        }

        $function = bin2hex(random_bytes(8));
        $isCapturing = false;
        $isArrow = false;
        $isStatic = false;
        $isSeenArrow = false;
        $isReadingNamespace = false;

        $namespace = '';
        $result = '';

        $constants = 0;
        $parentheses = 0;
        $brackets = 0;
        $braces = 0;

        foreach ($tokens as $token) {
            $namespace .= self::findNamespace(
                $token, 
                $isReadingNamespace
            );

            if (!$isCapturing) {
                if (!$isStatic && $token->is(T_STATIC)) {
                    $isStatic = true;
                    continue;
                }

                if ($token->is([T_FUNCTION, T_FN])) {
                    $isCapturing = true;
                    $isArrow = $token->is(T_FN);
                    $result = $isStatic ? 'static ' : '';
                } elseif ($token->isIgnorable()) {
                    continue;
                }
            }

            if (!$isCapturing) {
                continue;
            }

            if (!$isArrow && $token->is(T_FN)) {
                $isArrow = true;
            }

            /*
            * Normal closure:
            */
            if (!$isArrow) {
                $result .= self::replaceMagicConstant(
                    $token,
                    $function,
                    $constants
                );

                if ($token->is('{')) {
                    $braces++;
                } elseif ($token->is('}')) {
                    $braces--;

                    if ($braces === 0) {
                        break;
                    }
                }

                continue;
            }

            /*
            * Arrow function:
            */
            if ($token->is('(')) {
                $parentheses++;
            } elseif ($token->is(')')) {
                if ($parentheses > 0) {
                    $parentheses--;
                } elseif ($isSeenArrow) {
                    break;
                }
            } elseif ($token->is('[')) {
                $brackets++;
            } elseif ($token->is(']')) {
                $brackets--;
            } elseif ($token->is('{')) {
                $braces++;
            } elseif ($token->is('}')) {
                $braces--;
            } elseif ($token->is(T_DOUBLE_ARROW)) {
                $isSeenArrow = true;
            } elseif (
                $isSeenArrow
                && $token->is(',')
                && $parentheses === 0
                && $brackets === 0
                && $braces === 0
            ) {
                break;
            }

            $result .= self::replaceMagicConstant(
                $token,
                $function,
                $constants
            );
        }

        return [
            trim($result) ?: null,
            $namespace ? trim($namespace, ";\t\n\r ") : null,
            $constants > 0 ? $function : null
        ];
    }

    /**
     * Extract an anonymous class declaration from tokenized source.
     *
     * Captures the declaration from `new class` through its matching closing
     * brace, accounting for nested braces and constructor arguments.
     *
     * @param PhpToken[] $tokens Tokenized PHP source.
     *
     * @return array Extracted anonymous class source or null when unavailable.
     */
    private static function extractAnonymousClass(array $tokens): array
    {
        $function = bin2hex(random_bytes(8));
        $isCapturing = false;
        $bodyStarted = false;
        $isReadingNamespace = false;

        $result = '';
        $namespace = '';

        $constants = 0;
        $parentheses = 0;
        $brackets = 0;
        $headerBraces = 0;
        $bodyBraces = 0;

        foreach ($tokens as $token) {
            $namespace .= self::findNamespace($token, $isReadingNamespace);

            if (!$isCapturing) {
                if (!$token->is([T_NEW, T_CLASS])) {
                    continue;
                }

                $isCapturing = true;
            }

            $result .= self::replaceMagicConstant(
                $token,
                $function,
                $constants
            );

            if (!$bodyStarted) {
                if ($token->is('(')) {
                    $parentheses++;
                } elseif ($token->is(')')) {
                    $parentheses--;
                } elseif ($token->is('[')) {
                    $brackets++;
                } elseif ($token->is(']')) {
                    $brackets--;
                } elseif ($token->is('{')) {
                    if (
                        $parentheses === 0
                        && $brackets === 0
                        && $headerBraces === 0
                    ) {
                        $bodyStarted = true;
                        $bodyBraces = 1;
                    } else {
                        $headerBraces++;
                    }
                } elseif ($token->is('}') && $headerBraces > 0) {
                    $headerBraces--;
                }

                continue;
            }

            if ($token->is('{')) {
                $bodyBraces++;
            } elseif ($token->is('}')) {
                $bodyBraces--;

                if ($bodyBraces === 0) {
                    break;
                }
            }
        }

        return [
            trim($result) ?: null,
            $namespace ? trim($namespace, ";\t\n\r ") : null,
            $constants > 0 ? $function : null
        ];
    }

    /**
     * Replaces PHP magic constants with runtime resolver calls.
     *
     * Identifies standalone PHP magic constant tokens and replaces them with
     * calls to the serializer's magic constant resolver. String literals and
     * comments are preserved without modification.
     *
     * @param PhpToken $token
     * @param string $function
     * @param int &$constants
     * 
     * @return string
     */
    private static function replaceMagicConstant(
        PhpToken $token,
        string $function,
        int &$constants = 0
    ): string
    {
        if (!isset(self::MAGIC_CONSTANTS[$token->id])) {
            return $token->text;
        }

        $magic = self::MAGIC_CONSTANTS[$token->id];
        $default = $token->is(T_METHOD_C) 
            ? '__FUNCTION__'
            : $magic;

        $self = self::class;
        $constants++;

        return "{$self}::__('{$magic}', '{$function}', {$default})";
    }

    /**
     * Extract namespace from php token
     *
     * @param PhpToken $token
     * @param bool $isReadingNamespace
     * 
     * @return string
     */
    private static function findNamespace(
        PhpToken $token, 
        bool &$isReadingNamespace
    ): string 
    {
        $namespace = '';

        if ($token->is(T_NAMESPACE)) {
            $isReadingNamespace = true;
        }

        if ($isReadingNamespace) {
            $namespace = $token->text;

            if ($token->is(';')) {
                $isReadingNamespace = false;
            }
        }

        return $namespace;
    }

    /**
     * Read source lines from the reflected definition.
     *
     * @param ReflectionFunction|ReflectionClass $reflection Reflection instance.
     *
     * @return array<int,string>|null Source lines or null when unavailable.
     */
    private static function findLines(
        ReflectionFunction|ReflectionClass $reflection
    ): ?array
    {
        $file = $reflection->getFileName();

        if ($file === false || ($lines = file($file)) === false) {
            return null;
        }

        $start = $reflection->getStartLine();
        $end = $reflection->getEndLine();

        if ($start === false || $end === false || $start < 1 || $end < $start) {
            return null;
        }

        return array_slice(
            $lines, 
            $start - 1, 
            $end - $start + 1
        );
    }

    /**
     * Create closure from code string.
     *
     * @param array $data Code data.
     * @param array $head Code head.
     * @param string|null $key Cache key.
     * 
     * @return object
     */
    private static function decode( 
        array $data, 
        array $head, 
        ?string $key
    ): object 
    {
        static $eval = null;
        $cwd = null;
        $file = $head['file'] ?? null;

        [$code, $isStatic] = self::buildFunction(
            $data, 
            $head
        );
        
        if($file && is_file($file)){
            $cwd = getcwd();
            $file = dirname($file);

            if ($file !== $cwd && is_dir($file)) {
                chdir($file);
            }
        }
        
        try {
            $result = ($eval ??= function_exists('eval'))
                ? eval($code)
                : PhpEvalStream::eval($code);
        } catch (ParseError|Throwable $e) {
            self::error($e, depth: 3);
        } finally {
            if($cwd && $file && $file !== $cwd){
                chdir($cwd);
            }
        }

        if ($result instanceof Closure) {
            $self = $data['this'] ?? null;
            $scope = $data['scope'] ?? null;

            return self::$cache[$key] = ($isStatic || $self === null)
                ? Closure::bind($result, null, $scope)
                : Closure::bind($result, self::$registry[$self] ?? null, $scope);
        }

        if (is_object($result)) {
            return $result;
        }

        self::error(
            new RuntimeException(sprintf(
                "Failed to create %s from code.",
                ($head['an'] ?? false) ? 'anonymous class' : 'closure'
            )), 
            depth: 3
        );
    }

    /**
     * Builds executable closure code from a function string.
     *
     * Extracted variables are converted into closure assignments and `use` bindings
     * when required, including reference handling for captured variables.
     *
     * @param array $data Function or closure definition code.
     * @param array $head Variables available for injection into the generated closure.
     *
     * @return array{0:string,1:bool} Generated closure code ready for evaluation.
     * @throws RuntimeException If the closure body is empty or invalid.
     */
    private static function buildFunction(
        array $data, 
        array $head
    ): array 
    {
        $isClass = (bool) ($head['an'] ?? false);
        $code = rtrim($data['body'], " \t\n\r\0\x0B;,");
        $file = $head['file'] ?? null;
        $line = $head['line'] ?? null;

        $use = '';
        $body = null;
        $isStatic = false;
        $assign = '';
        $return = '';
        $params = '';
        $assignments = '';
        $reference = [];

        if (preg_match(self::ARROW_FN_CAPTURE, $code, $matches)) {
            $isStatic = trim($matches[1]) === 'static';
            $params   = trim($matches[2]);
            $return   = trim($matches[3] ?? '');
            $raw      = rtrim(trim($matches[4]), ';');

            if ($raw === '') {
                self::error(
                    new RuntimeException("Invalid arrow function body"),
                    depth: 4
                );
            }

            $body = "return {$raw}";
    
            [$assignments, $use, $assign] = self::getUseGlobals(
                $data['use'] ?? [], 
                $reference, 
                true
            );
        } elseif (preg_match(self::CLOSURE_FN_CAPTURE, $code, $matches)) {
            $isStatic = trim($matches[1]) === 'static';
            $params   = trim($matches[2]);
            $use      = trim($matches[3] ?? '');
            $return   = trim($matches[4] ?? '');
            $body     = rtrim(trim($matches[5]), ';');

            $reference = str_contains($use, '&$') 
                ? self::getReference($use)
                : [];

            [$assignments,,$assign] = self::getUseGlobals(
                $data['use'] ?? [], 
                $reference, 
                false
            );
        } 
        elseif (preg_match(self::ANONYMOUS_CLASS_CAPTURE, $code, $matches)) {
            $isClass = true;
            $raw = rtrim(trim($matches[0]), ';');

            if ($raw === '') {
                self::error(
                    new RuntimeException("Invalid anonymous class body"),
                    depth: 4
                );
            }

            $body = "return {$raw}";

            [$assignments,,] = self::getUseGlobals(
                $data['use'] ?? [], 
                $reference, 
                true
            );
        }

        if($body === null) {
            self::error(
                new RuntimeException("Invalid serialized code format"), 
                depth: 4
            );
        }

        $__magic__ = '';

        if(isset($head['fn'])){
            $m = [];
            $m['filename']  = $head['fp'];
            $m['namespace'] = $head['ns'];
            $m['class']     = $data['scope'];
            $magic = var_export($m, true);

            $function = "__{$head['fn']}";
            $__magic__ = "if(!function_exists('{$function}')){function {$function}(): array { return {$magic};}} ";
        }

        if($isClass){
            return [
                self::phpEvalContainer(
                    "{$__magic__} {$assignments} ",
                    $body,
                    '',
                    $file,
                    $line
                ),
                false
            ];
        }

        return [
            self::phpEvalHandler(
                "{$__magic__} {$assignments}",
                $assign,
                $params,
                $use,
                $return,
                $body,
                $isStatic,
                $file,
                $line
            ), 
            $isStatic
        ];
    }

    /**
     * Generate the PHP code used to reconstruct and execute a closure.
     *
     * The generated closure wraps the original body in a `try/catch` block to
     * preserve debugging information. Framework exceptions are recreated with
     * the resolved source location, while other exceptions are converted into
     * `ErrorException` instances with traced file and line information.
     *
     * @param string      $assignments PHP statements that initialize captured variables.
     * @param string      $assign      Closure assignment target.
     * @param string      $params      Closure parameter declaration.
     * @param string      $use         Variables captured by the closure.
     * @param string      $return      Closure return type declaration.
     * @param string      $body        Closure executable body.
     * @param bool        $isStatic    Whether to generate a static closure.
     * @param string|null $file      Original closure source file, if available.
     * @param int|null    $line        Original closure source line, if available.
     *
     * @return string Generated PHP closure code.
     */
    private static function phpEvalHandler(
        string $assignments,
        string $assign,
        string $params,
        string $use,
        string $return,
        string $body,
        bool $isStatic = false,
        ?string $file = null,
        ?int $line = null,
    ): string
    {
        $return = ($return !== '') ? ": {$return}" : '';
        $use    = ($use !== '') ? " use ({$use})" : '';
        $static = $isStatic ? ' static ' : ' ';

        return self::phpEvalContainer(
            "{$assignments} return {$assign}{$static}function({$params}){$use}{$return} {",
                $body,
            "};",
            $file,
            $line
        );
    }

    /**
     * Builds a PHP evaluation container with exception handling.
     *
     * Wraps the supplied PHP body in a try-catch block, executes it within
     * the specified start and end delimiters, and enriches caught exceptions
     * with source file and line information when available.
     *
     * Non-framework exceptions are converted to ErrorException instances,
     * while Luminova exceptions retain their original class and are rethrown
     * with the original exception as their previous exception.
     *
     * @param string $start Opening PHP code or expression used to start the container.
     * @param string $body PHP code to execute inside the exception handler.
     * @param string $end Closing PHP code or expression used to end the container.
     * @param ?string $source Optional source file path associated with the evaluated code.
     * @param ?int $line Optional source line number associated with the evaluated code.
     *
     * @return string The generated PHP evaluation container.
     */
    private static function phpEvalContainer(
        string $start,
        string $body,
        string $end,
        ?string $source = null,
        ?int $line = null,
    ): string 
    {
        $source ??= '';
        $line ??= 0;

        return <<<PHP
        {$start}
            try {
                {$body};
            } catch (Throwable \$e) {
                [\$file, \$line] = \\Luminova\\Debugger\\Tracer::trace(1);
                \$message = \$e->getMessage();
                \$name = null;

                if ('{$source}' !== '') {
                    \$name = basename('{$source}');

                    if (is_file('{$source}')) {
                        \$message .= ".\\nAnonymous source: {$source}:{$line}";
                    }
                }

                if (\$file === null || \$file === '') {
                    \$file = (\$name ?? 'function') . '@anonymous';
                }

                if (!\$e instanceof \\Luminova\\Exceptions\\LuminovaException) {
                    throw new \\ErrorException(
                        \$message,
                        \$e->getCode(),
                        1,
                        \$file,
                        \$line,
                        \$e->getPrevious() ?? \$e
                    );
                }

                \$class = get_class(\$e);

                throw (new \$class(
                    \$message, 
                    \$e->getCode(), 
                    previous: \$e->getPrevious() ?? \$e
                ))->setFile(\$file)->setLine(\$line);
            }
        {$end}
        PHP;
    }

    /**
     * Extracts referenced variables from a closure `use` declaration.
     *
     * Detects variables captured by reference and returns their names so they can
     * be recreated with reference bindings when rebuilding the closure.
     *
     * @param string $use Closure `use` variable declaration content.
     *
     * @return array List of referenced variable names.
     */
    private static function getReference(string $use): array
    {
        $references = [];

        foreach (explode(',', $use) as $part) {
            $part = trim($part);

            if (!str_starts_with($part, '&')) {
                continue;
            }

            $name = ltrim($part, '&$ ');
            $references[$name] = true;
        }

        return $references;
    }

    /**
     * Extracts and prepares captured variables from a reflected closure.
     *
     * Each captured variable is converted into metadata containing its type
     * identifier and value, allowing it to be restored when rebuilding the closure.
     *
     * Supported captured values:
     * - Closures, stored as placeholders for reassignment during restoration.
     * - Objects, serialized for later restoration.
     * - Scalars, arrays, and null values, stored directly.
     *
     * Unsupported values or serialization failures trigger an exception.
     *
     * @param array<string,mixed> $variables Captured variables and their values.
     *
     * @return array Captured variable metadata indexed by variable name.
     * @throws RuntimeException If value is not allowed
     */
    private static function getUseVariables(array $variables): array
    {
        $vars = [];

        foreach ($variables as $name => $value) {
            $vars[$name] = self::parseStaticVariable($name, $value);
        }

        return $vars;
    }

    /**
     * Converts a captured variable into serializable metadata.
     *
     * Assigns a type identifier to the variable and prepares its value for
     * storage. Closures are stored as placeholders, objects are serialized,
     * and supported primitive values are stored directly.
     *
     * Unsupported values or serialization failures trigger an exception.
     *
     * @param string $name  Captured variable name.
     * @param mixed  $value Captured variable value.
     *
     * @return array{t: 1, v: scalar|array|null}|array{t: 2, v: string}|array{t: 3, v: null} Returns the variable metadata.
     * @throws RuntimeException If value is not allowed
     */
    private static function parseStaticVariable(string $name, mixed $value): array
    {
        if ($value instanceof Closure) {
            return ['t'  => 3, 'v'  => null];
        }

        if (is_object($value)) {
            try {
                return ['t'  => 2, 'v'  => serialize($value),];
            } catch (Throwable $e) {
                self::error(new RuntimeException(
                    "Cannot serialize captured variable \${$name} of type: " . get_debug_type($value),
                    0,
                    $e
                ));
            }
        }

        if (is_scalar($value) || is_null($value) || is_array($value)) {
            return ['t'  => 1, 'v'  => $value];
        }

        self::error(new RuntimeException(
            "Cannot capture variable \${$name} of type: " . get_debug_type($value)
        ));
    }

    /**
     * Generates variable assignments and `use` bindings for a rebuilt closure.
     *
     * Converts captured variables into executable PHP assignments and prepares the
     * `use` list required by arrow functions. Reference captures are restored using
     * variable references to preserve the original closure behavior.
     *
     * @param array $vars Captured variable metadata.
     * @param array $reference Variables captured by reference.
     * @param bool $isArrowFunction Whether the closure is an arrow function.
     *
     * @return array{0:string,1:string,2:string} Generated assignments, use bindings, 
     *      and closure assignment target.
     */
    private static function getUseGlobals(
        array $vars,
        array $reference = [],
        bool $isArrowFunction = false
    ): array 
    {
        $globals = [];
        $assignments = '';
        $assign = '';

        foreach ($vars as $name => $meta) {
            $byRef = array_key_exists($name, $reference);

            if ($isArrowFunction) {
                $globals[$name] = $byRef ? "&\${$name}" : "\${$name}";
            }

            if ($meta['t'] === 3) {
                $assign = "\${$name} = ";
                continue;
            }

            $value = $meta['v'];
            $value = (is_string($value) && str_starts_with($value, '$'))
                ? $GLOBALS[ltrim($name, '$')] // ${ltrim($value, '$')}
                : $value;

            $value = var_export($value, true);

            if ($meta['t'] === 2) {
                $value = "unserialize({$value}, ['allowed_classes' => true])";
            }

            if ($byRef) {
                $tmp = "__ref_{$name}";
                $assignments .= "\${$tmp} = {$value}; ";
                $assignments .= "\${$name} =& \${$tmp}; ";
                continue;
            }

            $assignments .= "\${$name} = {$value}; ";
        }

        return $isArrowFunction
            ? [$assignments, implode(', ', $globals), $assign]
            : [$assignments, '', $assign];
    }

    /**
     * Converts and throws an exception with normalized source information.
     *
     * Ensures all errors are represented as `RuntimeException` instances, attaches
     * the originating file and line information when available, and rethrows the
     * exception.
     *
     * @param Throwable $e Exception or error to normalize.
     * @param string|null $file Source file override.
     * @param int|null $line Source line override.
     * @param int $depth Trace depth used to locate the original caller.
     *
     * @return never
     *
     * @throws RuntimeException
     */
    private static function error(
        Throwable $e,
        ?string $file = null, 
        ?int $line = null,
        int $depth = 2
    ): never
    {
        if(!$e instanceof RuntimeException){
            $e = new RuntimeException(
                $e->getMessage(), 
                $e->getCode(), 
                $e
            );
        }

        if(!$file){
            [$file, $line] = Tracer::trace($depth);
        }

        if($file){
            $e->setFile($file)->setLine($line);
        }

        throw $e;
    }
}