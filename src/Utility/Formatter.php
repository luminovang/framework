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
namespace Luminova\Utility;

use \PhpToken;
use Luminova\Exceptions\InvalidArgumentException;

/**
 * @see https://luminova.ng/docs/0.0.0/utilities/values-formatting
 */
final class Formatter
{
	/**
	 * Only numeric digits (0–9).
	 * 
	 * @var string SANITIZE_INT
	 */
	public const SANITIZE_INT = 'int';

	/**
	 * Sanitizes a value as a valid identifier.
	 * 
	 * @var string SANITIZE_IDENTIFIER
	 */
	public const SANITIZE_IDENTIFIER = 'identifier';

	/**
	 * Numeric value including negative and decimal numbers.
	 * 
	 * @var string SANITIZE_NUMERIC
	 */
	public const SANITIZE_NUMERIC = 'numeric';

	/**
	 * Alphanumeric, underscore and hyphen.
	 * 
	 * @var string SANITIZE_KEY
	 */
	public const SANITIZE_KEY = 'key';

	/**
	 * Strong password format (uppercase, lowercase, number, special char).
	 * 
	 * @var string SANITIZE_PASSWORD
	 */
	public const SANITIZE_PASSWORD = 'password';

	/**
	 * Username (3–30 chars): letters, digits, underscore, dot, hyphen.
	 * 
	 * @var string SANITIZE_USERNAME
	 */
	public const SANITIZE_USERNAME = 'username';

	/**
	 * Email address format.
	 * 
	 * @var string SANITIZE_EMAIL
	 */
	public const SANITIZE_EMAIL = 'email';

	/**
	 * URL format.
	 * 
	 * @var string SANITIZE_URL
	 */
	public const SANITIZE_URL = 'url';

	/**
	 * Money value: numeric with optional decimal and negative.
	 * 
	 * @var string SANITIZE_MONEY
	 */
	public const SANITIZE_MONEY = 'money';

	/**
	 * Floating point number.
	 * 
	 * @var string SANITIZE_DOUBLE
	 */
	public const SANITIZE_DOUBLE = 'double';

	/**
	 * Alphabetic characters only (A–Z, a–z).
	 * 
	 * @var string SANITIZE_ALPHABET
	 */
	public const SANITIZE_ALPHABET = 'alphabet';

	/**
	 * Phone number: digits, plus sign and hyphen.
	 * 
	 * @var string SANITIZE_PHONE
	 */
	public const SANITIZE_PHONE = 'phone';

	/**
	 * Human name: Unicode letters, digits, spaces and common symbols.
	 * 
	 * @var string SANITIZE_NAME
	 */
	public const SANITIZE_NAME = 'name';

	/**
	 * Timezone identifier (e.g. Africa/Lagos, UTC+1).
	 * 
	 * @var string SANITIZE_TIMEZONE
	 */
	public const SANITIZE_TIMEZONE = 'timezone';

	/**
	 * Time format (HH:MM or HH:MM:SS).
	 * 
	 * @var string SANITIZE_TIME
	 */
	public const SANITIZE_TIME = 'time';

	/**
	 * Date or datetime format (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).
	 * 
	 * @var string SANITIZE_DATE
	 */
	public const SANITIZE_DATE = 'date';

	/**
	 * UUID format (8-4-4-4-12 hexadecimal).
	 * 
	 * @var string SANITIZE_UUID
	 */
	public const SANITIZE_UUID = 'uuid';

	/**
	 * Default sanitizer: strips HTML tags, allows all other characters.
	 * @var string SANITIZE_DEFAULT
	 */
	public const SANITIZE_DEFAULT = 'default';

	/**
     * Convert a PHP array into a compact PHP array syntax string.
     *
     * Converts the array using `var_export()`, tokenizes the generated PHP code,
     * removes unnecessary whitespace, and transforms legacy `array()` syntax into
     * short array syntax (`[]`). Trailing commas before closing brackets are also
     * removed to produce a minimized representation.
     *
     * @param array $array Array to convert into a minimized string format.
     *
     * @return string|null Returns the minimized array syntax string, or null when
     *                     conversion fails.
     */
    public static function minifyArray(array $array): string
    {
        if ($array === []) {
            return '[]';
        }

        $tokens = PhpToken::tokenize('<?php ' . var_export($array, true));
        $string = '';

        $parent = [];
        $isFromParentArray = false;

        foreach ($tokens as $token) {
            $text = $token->text;
            $id = $token->id;

            if ($id === T_OPEN_TAG) {
                continue;
            }

            if ($id === T_CONSTANT_ENCAPSED_STRING) {
                $string .= $text;
                continue;
            }

            if ($id === T_WHITESPACE) {
                continue;
            }

            if ($id === T_ARRAY) {
                $isFromParentArray = true;
                continue;
            }

            if ($text === '(') {
                if ($isFromParentArray) {
                    $parent[] = true;
                    $string .= '[';
                    $isFromParentArray = false;
                } else {
                    $parent[] = false;
                    $string .= '(';
                }
                continue;
            }

            if ($text === ')') {
                $isParent = array_pop($parent) ?? false;
                $string .= $isParent ? ']' : ')';
                continue;
            }

            $string .= $text;
        }

        $string = preg_replace('/,(\s*])/m', '$1', $string);
        $string = trim($string);

        return $string;
    }

	/** 
	 * Formats a phone number as (xxx) xxx-xxxx or xxx-xxxx depending on the length.
	 *
	 * @param string $phone phone address to format
	 *
	 * @return string Return the formatted phone number.
	 */
	public static function formatPhone(string $phone): string 
	{
		if(!$phone){
			return '';
		}

		$phone = preg_replace('/\D+/', '', $phone);
	
		return match(strlen($phone)){
			7 => preg_replace('/(\d{3})(\d{4})/', "$1-$2", $phone),
			10 => preg_replace('/(\d{3})(\d{3})(\d{4})/', "($1) $2-$3", $phone),
			11 => preg_replace('/(\d{1})(\d{3})(\d{3})(\d{4})/', '$1-$2-$3-$4', $phone),
			default => $phone,
		};
	}

	/**
	 * Extract the registrable main domain from a URL or hostname.
	 *
	 * Removes subdomains and returns the base domain name, including the
	 * top-level domain. The input may be a full URL or a plain hostname.
	 *
	 * Examples:
	 * - `www.example.com`      → `example.com`
	 * - `api.dev.example.com`  → `example.com`
	 * - `example.co.uk`        → `example.co.uk`
	 *
	 * @param string $url The URL or hostname to extract the main domain from.
	 *
	 * @return string|null The extracted main domain, or the original value if parsing fails.
	 * @see self::subDomain()
	 */
	public static function mainDomain(string $url): ?string
	{
		if($url === ''){
			return null;
		}

		$domain = parse_url(
			preg_match('~^(?:f|ht)tps?://~i', $url) 
				? $url
				: "http://{$url}"
			, PHP_URL_HOST);

		if($domain === false || $domain === null){
			return null;
		}

		$count = substr_count($domain, '.');

		if ($count === 2) {
			$parts = explode('.', $domain);

			if (strlen($parts[1]) > 3) {
				$domain = explode('.', $domain, 2)[1];
			}
		} elseif ($count > 2) {
			$domain = self::mainDomain(explode('.', $domain, 2)[1]);
		}

		return $domain;
	}

	/**
	 * Extract the first-level subdomain from a URL or hostname.
	 *
	 * Returns only the first subdomain segment directly before the main domain.
	 * Multi-level subdomains are ignored, and `www` is treated as a non-subdomain.
	 *
	 * Examples:
	 * - `api.example.com`          → `api`
	 * - `api.dev.example.com`      → `dev`
	 * - `www.example.com`          → ``
	 * - `www.api.example.com`      → `api`
	 *
	 * @param string $url The URL or hostname to extract the subdomain from.
	 *
	 * @return string|null The first-level subdomain, or an empty string if none exists.
	 * @see self::mainDomain()
	 */
	public static function subDomain(string $url): ?string
	{
		if($url === ''){
			return null;
		}

		$domain = '';
		$url = parse_url(
			preg_match('~^(?:f|ht)tps?://~i', $url) 
				? $url
				: "http://{$url}"
			, PHP_URL_HOST);

		if($url === false || $url === null){
			return null;
		}

		if (str_contains($url, '.')) {
			$parts = explode('.', $url, 4);

			if (count($parts) >= 3) {
				$domain = ($parts[0] !== 'www') 
					? $parts[0] 
					: $parts[1];
			}
		}

		return $domain;
	}

	/**
	 * Sanitizes or strictly validates a string according to the specified type.
	 *
	 * In replacement mode, characters that do not match the type's allowed
	 * pattern are replaced with `$replacement`. In strict mode, passing
	 * `null` as `$replacement` validates the entire value and throws an
	 * exception when the value is invalid.
	 *
	 * Supported types:
	 * - `int`        Digits only (0-9).
	 * - `numeric`    Numeric values, including signs and decimals.
	 * - `key`        Letters, digits, underscores, and hyphens.
	 * - `password`   Password format with letters, digits, and special characters.
	 * - `username`   Letters, digits, underscores, hyphens, and dots.
	 * - `email`      Standard email address format.
	 * - `url`        Valid URL format with optional scheme and port.
	 * - `money`      Decimal numbers with an optional negative sign.
	 * - `double`     Floating-point numbers.
	 * - `alphabet`   Letters only.
	 * - `phone`      Digits, plus signs, and hyphens.
	 * - `name`       Unicode letters, digits, spaces, apostrophes, underscores,
	 *                dots, and hyphens.
	 * - `timezone`   Letters, digits, colons, slashes, commas, underscores,
	 *                spaces, and hyphens.
	 * - `time`       `HH:MM` or `HH:MM:SS`.
	 * - `date`       `YYYY-MM-DD` or `YYYY-MM-DD HH:MM:SS`.
	 * - `uuid`       Standard 8-4-4-4-12 hexadecimal UUID.
	 * - `identifier` Valid programming-style identifier.
	 * - `default`    Removes HTML tags and applies the default sanitization rule.
	 *
	 * @param string $value The input string to sanitize or validate.
	 * @param string $type Sanitization type, such as `Formatter::SANITIZE_*`.
	 * @param string|null $replacement Replacement for disallowed characters,
	 *                                  or `null` to enable strict validation.
	 *
	 * @return string|null The sanitized value, or `null` when the value cannot
	 *                     be sanitized using the selected type.
	 * @throws InvalidArgumentException If the type is unsupported or the value
	 *                                  fails strict validation.
	 *
	 * @example - Example:
	 * ```php
	 * // Sanitization mode.
	 * $value = Formatter::sanitize('<b>Hello</b>', Formatter::SANITIZE_DEFAULT);
	 * // 'Hello'
	 *
	 * // Strict validation.
	 * $uuid = Formatter::sanitize(
	 *     '550e8400-e29b-41d4-a716-446655440000',
	 *     Formatter::SANITIZE_UUID,
	 *     null
	 * );
	 *
	 * // Throws InvalidArgumentException.
	 * Formatter::sanitize('invalid-uuid', Formatter::SANITIZE_UUID, null);
	 * ```
	 *
	 * @see self::getSanitizerPattern()
	 */
	public static function sanitize(
		string $value,
		string $type = self::SANITIZE_DEFAULT,
		?string $replacement = ''
	): ?string 
	{
		$isDefault = $type === self::SANITIZE_DEFAULT;

		if ($isDefault && $value === '') {
			return $value;
		}

		$pattern = self::getSanitizerPattern($type);

		if($pattern === []){
			throw new InvalidArgumentException(
				"Sanitize type '{$type}' is not supported."
			);
		}

		$html = '/<[^>]*>.*?<\/[^>]*>/s';
		//$html = '/<[^>]*>/';

		// Validate only
		if ($replacement === null) {
			if (
				!preg_match($pattern['validate'], $value) || 
				(!$isDefault && preg_match($html, $value))
			) {
				throw new InvalidArgumentException(
					"String does not match the required format for type: {$type}."
				);
			}

			return $value;
		}

		if($pattern['replace'] === false){
			return preg_match($pattern['validate'], $value) ? $value : null;
		}

		if($type === self::SANITIZE_INT && ctype_digit((string)$value)) {
			return $value;
		}

		if($type === self::SANITIZE_NUMERIC && is_numeric($value)){
			return $value;
		}
	
		// Replace all HTML tags first
		if(!$isDefault){
			$value = preg_replace($html, $replacement, $value);

			if($value === null){
				return null;
			}
		}

		$value = preg_replace($pattern['replace'], $replacement, $value);

		if($value === null){
			return null;
		}

		return trim($value);
	}

	/**
	 * Returns validation and replacement patterns for a sanitizer type.
	 *
	 * Each supported type defines a `validate` pattern for strict validation and
	 * a `replace` pattern for removing or replacing invalid characters.
	 * A `replace` value of `false` disables replacement and requires validation.
	 *
	 * Unicode-aware patterns use `\p{L}` for letters and `\p{N}` for numbers.
	 *
	 * @param string $type The sanitizer type.
	 *
	 * @return array{validate: string, replace: string|false} The validation and
	 *         replacement patterns, or an empty array if the type is unsupported.
	 */
	private static function getSanitizerPattern(string $type): array
	{
		return match ($type) {
			self::SANITIZE_INT => [
				'validate' => '/^[0-9]+$/',
				'replace'  => '/[^0-9]+/',
			],

			self::SANITIZE_NUMERIC, 'digit' => [
				'validate' => '/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?$/',
				'replace'  => '/[^0-9eE.+-]+/',
			],

			self::SANITIZE_KEY => [
				'validate' => '/^[a-zA-Z0-9_-]+$/',
				'replace'  => '/[^a-zA-Z0-9_-]+/',
			],

			self::SANITIZE_IDENTIFIER => [
				'validate' => '/^\p{L}[\p{L}\p{N}_-]*$/u',
				'replace'  => '/[^\p{L}\p{N}_-]+/u',
			],

			self::SANITIZE_PASSWORD => [
				'validate' => '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@#^&!*_.$)(-])[A-Za-z\d@#^&!*_.$)(-]{8,128}$/',
				'replace'  => false,
			],

			self::SANITIZE_USERNAME => [
				'validate' => '/^[\p{L}\p{N}_.-]{3,30}$/u',
				'replace'  => false,
			],

			self::SANITIZE_EMAIL => [
				'validate' => '/^[^\s@]+@[^\s@.]+(?:\.[^\s@.]+)+$/u',
				'replace'  => false,
			],

			self::SANITIZE_URL => [
				'validate' => '/^[a-z][a-z0-9+.-]*:\/\/[^\s\/]+(?:[\/?#][^\s]*)?$/iu',
				'replace'  => false,
			],

			self::SANITIZE_MONEY => [
				'validate' => '/^-?[0-9]+(?:\.[0-9]{1,2})?$/',
				'replace'  => '/[^0-9.-]+/',
			],

			self::SANITIZE_DOUBLE => [
				'validate' => '/^-?[0-9]+(?:\.[0-9]+)?$/',
				'replace'  => '/[^0-9.-]+/',
			],

			self::SANITIZE_ALPHABET => [
				'validate' => '/^\p{L}+$/u',
				'replace'  => '/[^\p{L}]+/u',
			],

			self::SANITIZE_PHONE => [
				'validate' => '/^\+?[0-9-]+$/',
				'replace'  => '/[^0-9+-]+/',
			],

			self::SANITIZE_NAME => [
				'validate' => '/^[\p{L}\p{N}\s\'_.-]+$/u',
				'replace'  => '/[^\p{L}\p{N}\s\'_.-]+/u',
			],

			self::SANITIZE_TIMEZONE => [
				'validate' => '/^[a-zA-Z0-9\/,_:+ -]+$/',
				'replace'  => '/[^a-zA-Z0-9\/,_:+ -]+/',
			],

			self::SANITIZE_TIME => [
				'validate' => '/^[0-9]{1,2}:[0-9]{2}(?::[0-9]{2})?$/',
				'replace'  => '/[^0-9:]+/',
			],

			self::SANITIZE_DATE => [
				'validate' => '/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/',
				'replace'  => '/[^0-9T:-]+/',
			],

			self::SANITIZE_UUID => [
				'validate' => '/^[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}$/',
				'replace'  => '/[^0-9a-fA-F-]+/',
			],

			self::SANITIZE_DEFAULT => [
				'validate' => '/^(?!.*<[^>]+>).+$/s',
				'replace'  => '/<[^>]*>.*?<\/[^>]*>/s',
			],

			default => [],
		};
	}
}