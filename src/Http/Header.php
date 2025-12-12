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
namespace Luminova\Http;

use \Countable;
use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Config\Env;
use \App\Config\Security;
use Luminova\Logger\Logger;
use Luminova\Routing\Router;
use Luminova\Interface\LazyObjectInterface;
use function Luminova\Funcs\http_status_header;
use Luminova\Exceptions\{RuntimeException, InvalidArgumentException};

/**
 * @see https://luminova.ng/docs/0.0.0/http-request-handling/header-variables
 */
class Header implements LazyObjectInterface, Countable
{
    /**
     * The header variables key-pair.
     *
     * @var array|null $variables
     */
    protected ?array $variables = null;

    /**
     * Initialize a header collection.
     *
     * Uses the provided headers when available, otherwise extracts headers from
     * the current request environment.
     *
     * @param array<string,mixed>|null $headers Optional header values to initialize with.
     */
    public function __construct(?array $headers = null)
    {
        $this->variables = ($headers === null || $headers === [])
            ? self::getHeaders()
            : self::extractHeaders($headers);
    }

    /**
     * Retrieve a header value or all headers.
     *
     * @param string|null $name Optional header name to retrieve.
     * @param mixed $default Default value returned when the header does not exist.
     *
     * @return mixed Returns the header value, the default value when not found,
     *               or all headers when `$name` is null.
     * 
     * @see self::many()
     */
    public function get(?string $name = null, mixed $default = null): mixed
    {
        if(!$name){
            return $this->variables;
        }

        return $this->has($name) 
            ? $this->variables[$name]
            : $default;
    }

    /**
     * Retrieve all headers.
     *
     * @return array<string,mixed> Returns the headers.
     * 
     * @see self::many()
     * @see self::get()
     */
    public function all(): array
    {
        return $this->variables ?? [];
    }

    /**
     * Get the values of multiple headers.
     *
     * Missing headers are excluded when `$skipMissing` is true.
     * Otherwise, missing headers are included with a null value.
     *
     * @param array<int, string> $names Header names to retrieve.
     * @param bool $skipMissing Whether to exclude headers that do not exist.
     *
     * @return array<string, mixed> An associative array of header names and values.
     */
    public function many(array $names, bool $skipMissing = true): array
    {
        if ($names === []) {
            return [];
        }

        $headers = [];

        foreach ($names as $name) {
            if (!$this->has($name)) {
                if (!$skipMissing) {
                   $headers[$name] = null;
                }
                continue;
            }

            $headers[$name] = $this->variables[$name];
        }

        return $headers;
    }

    /**
     * Set a header value.
     *
     * @param string $key Header name.
     * @param mixed $value Header value.
     *
     * @return self Return instance of header class.
     */
    public function set(string $key, mixed $value): self
    {
        $this->variables[$key] = $value;
        return $this;
    }

    /**
     * Remove a header by name.
     *
     * @param string $key Header name to remove.
     *
     * @return void
     */
    public function remove(string $key): void
    {
        unset($this->variables[$key]);
    }

    /**
     * Determine whether a header exists.
     *
     * @param string $key Header name to check.
     *
     * @return bool Returns `true` if the header exists, otherwise `false`.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->variables);
    }

    /**
     * Get the number of stored headers.
     *
     * @return int The total number of headers.
     */
    public function count(): int
    {
        return count($this->variables);
    }

    /**
     * Retrieve request headers from the server environment.
     *
     * Uses `apache_request_headers()` when available and falls back to parsing
     * `$_SERVER` variables when it is unavailable or returns no headers.
     *
     * @return array<string,string> The extracted request headers.
     */
    public static function getHeaders(): array
    {
        static $apache = null;

        $apache ??= function_exists('apache_request_headers');

        if (!$apache) {
            return self::extractHeaders($_SERVER);
        }

        return apache_request_headers() 
            ?: self::extractHeaders($_SERVER);
    }

    /**
     * Extract HTTP headers from server variables.
     *
     * Converts `$_SERVER` header entries (`HTTP_*`, `CONTENT_TYPE`, and
     * `CONTENT_LENGTH`) into standard HTTP header names similar to
     * `apache_request_headers()`.
     *
     * @param array<string,mixed>|null $variables Server variables to parse.
     *        Defaults to `$_SERVER`.
     *
     * @return array<string,string> Parsed HTTP headers.
     */
    public static function extractHeaders(array $variables): array
    {
        $headers = [];

        foreach ($variables as $name => $value) {
            if (
                !self::isHeaderName($name)
                || !is_scalar($value)
            ) {
                continue;
            }

            $headers[self::toHeaderName($name)] = (string) $value;
        }

        return $headers;
    }

    /**
     * Convert a server header key into a standard HTTP header name.
     *
     * Example:
     * `HTTP_X_REQUEST_ID` becomes `X-Request-Id`.
     *
     * @param string $name Server variable name.
     *
     * @return string HTTP header name.
     */
    public static function toHeaderName(string $name): string
    {
        if ($name === 'CONTENT_TYPE') {
            return 'Content-Type';
        }

        if ($name === 'CONTENT_LENGTH') {
            return 'Content-Length';
        }

        $name = substr($name, 5);

        return str_replace(
            '_',
            '-',
            ucwords(strtolower($name), '_')
        );
    }

    /**
     * Determine whether a server variable represents an HTTP header.
     *
     * @param string $name Server variable name.
     *
     * @return bool Returns true for HTTP header variables.
     */
    public static function isHeaderName(string $name): bool
    {
        $name = strtoupper($name);

        return str_starts_with($name, 'HTTP_')
            || $name === 'CONTENT_TYPE'
            || $name === 'CONTENT_LENGTH'
            || $name === 'REDIRECT_HTTP_AUTHORIZATION';
    }

    /**
     * Get default response headers.
     *
     * @param ?string $contentType The response content type, or null to omit it.
     *
     * @return array<string,string> Returns the default response headers.
     */
    public static function getDefault(?string $contentType = 'text/html'): array
    {
        $headers = [
            'Vary'                   => 'Accept-Encoding',
            'Cache-Control'          => Env::get(
                'default.cache.control',
                'no-store, max-age=0, no-cache'
            ),
            'Content-Language'       => Env::get('app.locale', 'en'),
            'X-Frame-Options'        => 'SAMEORIGIN',
            'Referrer-Policy'        => 'strict-origin-when-cross-origin',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($contentType !== null && $contentType !== '') {
            $headers['Content-Type'] = $contentType;
        }

        if (self::isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        return $headers;
    }

    /**
     * Returns HTTP headers that prevent clients and intermediary caches
     * from storing or reusing the response.
     *
     * @param ?string $contentType The response content type, or null to omit it.
     * @param string|int|null $retry Optional value for Retry-After header.
     *
     * @return array<string,string> Returns the no-cache response headers.
     */
    public static function getNoCacheHeaders(
        ?string $contentType = null, 
        string|int|null $retry = null
    ): array
    {
        $headers = array_replace(self::getDefault($contentType), [
            'Cache-Control' => 'no-cache, no-store, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => 'Tue, 01 Jan 2000 00:00:00 GMT',
        ]);

        if($retry !== null && $retry !== ''){
            $headers['Retry-After'] = $retry;
        }

        return $headers;
    }

    /**
     * Send HTTP headers that prevent client and proxy caching.
     *
     * Sets standard no-cache headers, an optional content type, and an optional
     * `Retry-After` header before sending the response status.
     *
     * @param int $status HTTP response status code (default: 200).
     * @param string|bool|null $contentType Response content type. Defaults to `text/html`.
     *                                      Set to `false` to omit the `Content-Type` header.
     * @param string|int|null $retry Optional `Retry-After` header value.
     *
     * @return void
     */
    public static function sendNoCacheHeaders(
        int $status = 200, 
        string|bool|null $contentType = null, 
        string|int|null $retry = null
    ): void 
    {
        self::send(
            headers:     self::getNoCacheHeaders($contentType ?? 'text/html', $retry), 
            ifNotSent:   true, 
            charset:     false,
            status:      $status, 
            applyCorsHeaders: false
        );
    }

    /**
     * Sends a 204 (No Content) response with no-cache headers.
     *
     * Removes the content-related headers and optionally includes
     * a `Retry-After` header.
     *
     * @param string|int|null $retry Optional `Retry-After` header value.
     *
     * @return void
     */
    public static function sendNoContentHeaders(string|int|null $retry = null): void
    {
        self::send(
            headers:     self::getNoCacheHeaders(retry: $retry), 
            ifNotSent:   true, 
            charset:     false,
            status:      204, 
            applyCorsHeaders: false
        );
    }

    /**
     * Normalize HTTP headers without sending them.
     *
     * Applies framework header normalization, optionally validates the configured
     * CORS policy, and appends a charset to the `Content-Type` header when missing.
     *
     * If CORS validation fails, any CORS response headers are omitted while all
     * other headers remain unchanged.
     *
     * @param array<string,mixed> $headers Headers to normalize.
     * @param bool $applyCorsHeaders Whether to validate the configured CORS policy and apply to headers.
     *
     * @return array<string,mixed> Returns the normalized headers.
     */
    public static function parse(array $headers, bool $applyCorsHeaders = false): array
    {
        if ($applyCorsHeaders) {
            self::applyRequestCorsPolicyHeaders(
                headers: $headers
            );
        }

        return self::forEachHeader($headers, true, false);
    }

    /**
     * Send HTTP headers to the client.
     *
     * Safely dispatches HTTP headers, optionally validates the configured CORS
     * policy, sends the HTTP status code, removes entity headers for no-content
     * responses (204, 205, and 304), and appends a charset to `Content-Type`
     * when enabled.
     *
     * If CORS validation fails, the request is terminated unless validation is
     * explicitly disabled.
     *
     * @param array<string,string|int|float> $headers Headers to send.
     * @param bool $ifNotSent Skip sending if headers have already been sent.
     * @param bool $charset Append a charset to `Content-Type` when missing.
     * @param int|null $status HTTP status code to send.
     * @param bool|null $applyCorsHeaders Whether to enforce the configured CORS policy.
     *
     * @return void
     *
     * @throws RuntimeException If headers have already been sent and `$ifNotSent` is `false`.
     * @see self::parse() Normalize headers without sending them.
     */
    public static function send(
        array $headers,
        bool $ifNotSent = true, 
        bool $charset = false,
        ?int $status = null,
        ?bool $applyCorsHeaders = null
    ): void 
    {
        $_SERVER['HTTP_LMV_SENT_CONTENT_TYPE'] = $headers['Content-Type'] 
            ?? 'text/html';

        if(self::ifHeadersSent($ifNotSent)){
            return;
        }
        
        $applyCorsHeaders ??= self::shouldEnforceCors();

        if ($applyCorsHeaders) {
            self::applyRequestCorsPolicyHeaders(headers: $headers);
        }

        if ($status !== null) {
            // NO_CONTENT, RESET_CONTENT, NOT_MODIFIED
            // RFC-compliant: no entity headers for responses without body
            if (HttpStatus::isNoContent($status)) {
                unset(
                    $headers['Content-Type'], 
                    $headers['Content-Length'],
                    $headers['Content-Language']
                );

                header_remove('Content-Type');
                header_remove('Content-Length');
                header_remove('Content-Language');
            }

            http_status_header($status);
        }

        $xPowered = (bool) Env::get('x.powered', true);

        self::forEachHeader(
            $headers, 
            $charset, 
            isSend: true,
            xPowered: $xPowered
        );

        if (!$xPowered) {
            header_remove('X-Powered-By');
        }
    }

    /**
     * Sends HTTP response status code if it is valid.
     *
     * @param int $code The HTTP response status code to send.
     * 
     * @return bool Return true if status code is valid and set, false otherwise.
     */
    public static function sendStatus(int $code): bool 
    {
        return http_status_header($code);
    }

    /**
     * Determine whether a given origin is allowed based on configuration.
     *
     * @param string|null $origin Optional origin to check. Defaults to `$_SERVER['HTTP_ORIGIN']`.
     *
     * @return bool Returns true if the origin is allowed, false otherwise.
     * @see self::findAllowedOriginDomain()
     */
    public static function isOriginAllowed(?string $origin = null): bool
    {
        return self::findAllowedOriginDomain($origin) !== null;
    }
    
    /**
     * Retrieve the allowed CORS origin.
     *
     * Returns:
     * - `*` when wildcard origins are allowed.
     * - The request origin when explicitly trusted.
     * - `null` when the origin is missing or not allowed.
     *
     * @param string|null $origin Origin header value. Defaults to the request origin.
     *
     * @return string|null Allowed origin or null when rejected.
     * @see self::isOriginAllowed()
     */
    public static function findAllowedOriginDomain(?string $origin = null): ?string
    {
        return self::findOriginDomain(
            $origin, 
            rejectEmptyOrigin: true
        );
    }

    /**
     * Retrieve the allowed CORS origin.
     *
     * Returns:
     * - `*` when wildcard origins are allowed.
     * - The request origin when explicitly trusted.
     * - `null` when the origin is missing or not allowed.
     *
     * @param string|null $origin Origin header value. Defaults to the request origin.
     * @param bool $rejectEmptyOrigin
     *
     * @return string|null Allowed origin or null when rejected.
     * @see self::isOriginAllowed()
     */
    private static function findOriginDomain(
        ?string $origin = null,
        bool $rejectEmptyOrigin = false
    ): ?string 
    {
        $origin ??= $_SERVER['HTTP_ORIGIN'] ?? '';
        $allowed = Security::$allowOrigins;

        // No Origin header.
        // For CORS headers, wildcard can still be returned.
        // For strict validation, reject empty origin.
        if ($origin === '') {
            if (!$rejectEmptyOrigin && $allowed === '*') {
                return '*';
            }

            return null;
        }

        $whitelist = is_array($allowed) ? $allowed : [$allowed];

        // Allow literal "null" origin.
        if ($origin === 'null') {
            $whitelist = array_flip($whitelist);

            return isset($whitelist['null']) ? 'null' : null;
        }

        // Wildcard allows any valid origin.
        if ($allowed === '*') {
            return '*';
        }

        $host = parse_url($origin, PHP_URL_HOST);

        if (!$host) {
            return null;
        }

        foreach ($whitelist as $domain) {
            if ($domain === $origin) {
                return $origin;
            }

            if ($domain === 'self') {
                if ($host === APP_HOSTNAME  || str_ends_with($host, '.' . APP_HOSTNAME)) {
                    return $origin;
                }

                continue;
            }

            if (
                str_starts_with($domain, '.')
                && ($host === substr($domain, 1) || str_ends_with($host, $domain))
            ) {
                return $origin;
            }
        }

        return null;
    }

    /**
     * Check whether all request headers are allowed by the configured CORS policy.
     *
     * If an unapproved header is found, its name is assigned to `$match`.
     *
     * @param array<string,string|int|float>|null $headers Request headers to validate.
     *        Defaults to the current request headers.
     * @param string|null $match Receives the first header name that is not allowed.
     *
     * @return bool Returns `true` if all headers are allowed, or `false` otherwise.
     */
    public static function isHeadersAllowed(
        ?array $headers = null,
        ?string &$match = null
    ): bool 
    {
        if (Security::$allowHeaders === []) {
            return true;
        }

        static $allowed = [];

        if ($allowed === []) {
            foreach (Security::$allowHeaders as $header) {
                $allowed[strtolower($header)] = true;
            }
        }

        $headers ??= self::getHeaders();

        foreach ($headers as $name => $_) {
            $name = strtolower($name);

            if (!isset($allowed[$name])) {
                $match = $name;
                return false;
            }
        }

        return true;
    }

    /**
     * Normalize and validate multiple HTTP header values.
     *
     * - Trims leading and trailing spaces and tabs.
     * - Validates each value against RFC 7230 rules.
     *
     * @see https://datatracker.ietf.org/doc/html/rfc7230#section-3.2.4
     *
     * @param array|mixed $values Header values or key-value to process.
     *
     * @return array<string,mixed>|string[] Return an array of normalized headers or key-value.
     * @throws InvalidArgumentException If any value is non-scalar or null.
     */
    public static function normalize(mixed $values, bool $withName = false): array
    {
        if (!is_array($values)) {
            $values = [$values];
        }

        if ($values === []) {
            throw new InvalidArgumentException(
                'Header value cannot be an empty array.'
            );
        }

        $normalized = [];

        foreach ($values as $name => $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new InvalidArgumentException(sprintf(
                    'Header value must be scalar or null; %s provided.',
                    is_object($value) ? get_class($value) : gettype($value)
                ));
            }

            $value = trim((string) $value, " \t");
            self::assert($value, true);

            if($withName){
                self::assert($name, false);
            }

            $normalized[$name] = $value;
        }

        return $withName 
            ? $normalized
            : array_values($normalized);
    }

    /**
     * Validate an HTTP header name or value.
     *
     * Notes:
     * - Header values do NOT support obs-fold (RFC 7230 §3.2).
     * - Header names must be non-empty ASCII tokens.
     *
     * @param mixed $value Header name or value to validate.
     * @param bool $isValue True to validate a header value, false for a header name.
     *
     * @throws InvalidArgumentException When the header name or value is invalid.
     * @see https://datatracker.ietf.org/doc/html/rfc7230#section-3.2
     */
    public static function assert(mixed $value, bool $isValue = true): void
    {
        if($isValue){
            if (!preg_match('/^[\x20\x09\x21-\x7E\x80-\xFF]*$/D', (string) $value)) {
                throw new InvalidArgumentException(sprintf(
                    'Invalid header value: "%s".',
                    $value
                ));
            }
            return;
        }

        if ($value === '' || !is_string($value)) {
            throw new InvalidArgumentException(sprintf(
                'Header name must be a non-empty string; %s provided.',
                is_object($value) ? get_class($value) : gettype($value)
            ));
        }

        if (!preg_match('/^[a-zA-Z0-9\'`#$%&*+.^_|~!-]+$/D', $value)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid header name: "%s".',
                $value
            ));
        }
    }

    /**
     * Checks whether the incoming request complies with the configured CORS policy.
     *
     * Validates the request origin, HTTP method (for preflight requests), and
     * requested headers against the configured security policies.
     *
     * @param array<string,string|int|float>|null $reqHeaders Optional request headers to validate.
     *
     * @return bool Returns true if the request passes all CORS validations; otherwise false.
     * 
     * @see self::validateRequestCorsPolicy()
     */
    public static function isValidRequestCorsPolicy(?array $reqHeaders = null): bool
    {
        return self::validateRequestCorsPolicy(
            reqHeaders: $reqHeaders
        );
    }

    /**
     * Validates the request and prepares the corresponding CORS response headers.
     *
     * Modifies the supplied headers array with the appropriate CORS headers.
     * Removes CORS headers when validation fails.
     *
     * @param array<string,string|int|float> &$headers Response headers to modify.
     * @param array<string,string|int|float>|null $reqHeaders Optional request headers to validate.
     *
     * @return void
     * 
     * @see self::validateRequestCorsPolicy()
     * @see self::isValidRequestCorsPolicy()
     */
    public static function applyRequestCorsPolicyHeaders(
        array &$headers,
        ?array $reqHeaders = null
    ): void 
    {
        self::validateRequestCorsPolicy(
            reqHeaders: $reqHeaders,
            headers: $headers
        );
    }

    /**
     * Validates the incoming request against the configured CORS policy.
     *
     * @param array|null $reqHeaders Requested headers to validate.
     * @param array $headers Response headers to populate.
     * @param array{status:int,message:string,reason:?string} $error Validation error details.
     *
     * @return bool Returns true if the request passes the CORS policy.
     * 
     * @see self::isValidRequestCorsPolicy()
     * @see self::applyRequestCorsPolicyHeaders()
     */
    public static function validateRequestCorsPolicy(
        ?array $reqHeaders = null,
        array &$headers = [],
        array &$error = []
    ): bool 
    {
        $error = [];

        $isProduction = Runtime::isProduction();
        $isPreflight = self::isPerflight();

        $origin = self::findOriginDomain(
            rejectEmptyOrigin: Security::$forbidEmptyOrigin
        );

        if ($origin === null) {
            $missingOrigin = Security::$forbidEmptyOrigin
                && empty($_SERVER['HTTP_ORIGIN']);

            return self::rejectCorsPolicy(
                $missingOrigin ? 400 : 403,
                $missingOrigin
                    ? 'Invalid request: missing origin.'
                    : 'Access denied: request origin not allowed.',
                $isProduction ? null : (
                    $missingOrigin
                        ? '\App\Config\Security::forbidEmptyOrigin'
                        : '\App\Config\Security::allowOrigins'
                ),
                $headers,
                $error
            );
        }

        $headers['Access-Control-Allow-Origin'] = $origin;

        if ($origin !== '*' && Security::$allowCredentials) {
            $headers['Access-Control-Allow-Credentials'] = 'true';
        }

        if ($origin !== '*') {
            $headers['Vary'] = isset($headers['Vary'])
                ? $headers['Vary'] . ', Origin'
                : 'Origin';
        }

        if (Security::$exposeHeaders !== []) {
            $headers['Access-Control-Expose-Headers'] = implode(
                ', ',
                Security::$exposeHeaders
            );
        }

        if ($isPreflight) {
            $method = strtoupper(trim(
                $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] ?? ''
            ));

            if ($method === '') {
                return self::rejectCorsPolicy(
                    400,
                    'Invalid CORS preflight request.',
                    headers: $headers,
                    error: $error
                );
            }

            $allowedMethods = array_map(
                static fn(string $method): string => strtoupper(trim($method)),
                Security::$allowMethods ?: [
                    'GET', 'HEAD', 'POST', 'PUT',
                    'PATCH', 'DELETE', 'OPTIONS', 'QUERY'
                ]
            );

            if (!in_array($method, $allowedMethods, true)) {
                return self::rejectCorsPolicy(
                    403,
                    'The requested HTTP method is not allowed.',
                    $isProduction ? null : '\App\Config\Security::allowMethods',
                    $headers,
                    $error
                );
            }

            $headers['Access-Control-Allow-Methods'] = implode(
                ', ',
                $allowedMethods
            );

            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])) {
                $reqHeaders = array_filter(
                    array_map(
                        'trim',
                        explode(',', $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])
                    ),
                    static fn(string $header): bool => $header !== ''
                );
            }
        }

        $header = null;

        if (
            Security::$allowHeaders !== []
            && !self::isHeadersAllowed($reqHeaders, $header)
        ) {
            return self::rejectCorsPolicy(
                403,
                "The requested header '{$header}' is not allowed.",
                $isProduction ? null : '\App\Config\Security::allowHeaders',
                $headers,
                $error
            );
        }

        if ($isPreflight && !empty($reqHeaders)) {
            $headers['Access-Control-Allow-Headers'] = implode(', ', $reqHeaders);
        }

        return true;
    }

    /**
     * Undocumented function
     *
     * @return bool
     */
    private static function isSecure(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));

        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return true;
        }

        if (strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https') {
            return true;
        }

        return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    /**
     * Resolve or normalize and optionally send HTTP headers.
     *
     * Removes invalid headers, applies framework default headers, optionally adds
     * the `X-Powered-By` header, and appends the configured charset to
     * `Content-Type` when missing.
     *
     * When `$isSend` is true, normalized headers are sent immediately using
     * `header()`. Otherwise, the normalized headers are returned as an array.
     *
     * @param array<string,mixed> $headers Headers to process.
     * @param bool $withCharset Append charset to `Content-Type` when missing.
     * @param bool $isSend Send headers instead of returning them.
     * @param bool $xPowered Include the `X-Powered-By` header when enabled.
     *
     * @return array<string,string> Normalized headers when `$isSend` is false,
     *                              otherwise an empty array.
     */
    private static function forEachHeader(
        array $headers, 
        bool $withCharset = false, 
        bool $isSend = true,
        bool $xPowered = false
    ): array 
    {
        if (isset($headers['X-System-Default-Headers'])) {
            $headers = array_replace(
                self::getDefault(), 
                $headers
            );

            unset($headers['X-System-Default-Headers']);
        }

        if ($xPowered) {
            $headers['X-Powered-By'] ??= Luminova::copyright();
        } else {
            unset($headers['X-Powered-By']);
        }

        if($withCharset){
            $type = $headers['Content-Type'] 
                ?? $headers['content-type'] 
                ?? null;

            if(
                $type !== null 
                && $type !== '' 
                && !str_contains(strtolower((string) $type), 'charset=')
            ){
                $charset =  Env::get('app.charset', 'utf-8');
                $headers['Content-Type'] = "{$type}; charset={$charset}";
            }
        }

        $normalized = [];
        $track = [];

        foreach ($headers as $header => $values) {
            if (
                $header === '' 
                || $values === false 
                || $values === null 
                || !is_string($header)
            ) {
                continue;
            }

            if ($values === []) {
                $values = '';
            }

            $parsed = [];
            $values = is_array($values) ? array_unique($values) : [$values];

            foreach ($values as $value) {
                if(!is_scalar($value)){
                    continue;
                }

                if ($isSend) {
                    header("{$header}: {$value}", !isset($track[$header]));
                    $track[$header] = true;
                    
                    continue;
                }
                
                $parsed[] = $value;
            }

            if (!$isSend) {
                $normalized[$header] = implode(', ', $parsed);
            }
        }

        return $normalized;
    }

    /**
     * Check if headers are already sent.
     *
     * @param bool $ifNotSentIgnore If true return `true` otherwise throw or log in production.
     * 
     * @return bool Return false if not sent, true if sent and `$ifNotSentIgnore` is true, otherwise error.
     * @throws RuntimeException in development mode.
     */
    private static function ifHeadersSent(bool $ifNotSentIgnore): bool 
    {
        $file = null;
        $line = null;

        if (!headers_sent($file, $line)) {
            return false;
        }

        if ($ifNotSentIgnore) {
            return true;
        }

        $message = 'Headers have already been sent. 
            Set $ifNotSent to true to skip sending instead of';

        if (Runtime::isProduction()) {
            Logger::tryLog('warning', "{$message} logging this warning.", [
                'file' => $file,
                'line' => $line
            ]);
            
            return true;
        }

        $e = new RuntimeException("{$message} throwing this exception.");
        $e->setFile($file);
        $e->setLine($line);

        throw $e;
    }

    /**
     * Determine whether CORS should be automatically enforced for the current request.
     *
     * Enforcement is determined by the configured CORS policy mode:
     *
     * - `none`: Disable automatic CORS enforcement.
     * - `all`: Enforce CORS for all requests.
     * - `api`: Enforce CORS for API requests.
     * - `web`: Enforce CORS for non-API requests.
     * - `preflight`: Enforce CORS only for valid CORS preflight requests.
     * - Other values: Enforce CORS when the requested URI matches the configured prefix.
     *
     * A valid preflight request must use the OPTIONS method and include both the
     * Origin and Access-Control-Request-Method headers {@see Security::$allowMethods}.
     *
     * @return bool Returns true if CORS should be automatically enforced.
     */
    public static function shouldEnforceCors(): bool 
    {
        return match(Security::$httpCorsPolicyMode) {
            'none'  => false,
            'all'   => true,
            'api'   => Router::isApiRequest(),
            'web'   => !Router::isApiRequest(),
            'preflight'   => self::isPerflight(),
            default => Router::isUriPrefix(Security::$httpCorsPolicyMode)
        };
    }

    /**
     * Determines whether the current request is a CORS preflight request.
     *
     * A preflight request must use the OPTIONS method and include both the
     * Origin and Access-Control-Request-Method headers.
     *
     * @return bool Returns true if the request is a CORS preflight request; otherwise false.
     */
    public static function isPerflight(): bool
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS'
            && isset(
                $_SERVER['HTTP_ORIGIN'],
                $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']
            );
    }

    /**
     * Undocumented function
     *
     * @param int $status
     * @param string $message
     * @param string|null $reason
     * @param array $headers
     * @param array $error
     * 
     * @return bool
     */
    private static function rejectCorsPolicy(
        int $status,
        string $message,
        ?string $reason = null,
        array &$headers = [],
        array &$error = []
    ): bool 
    {
        unset(
            $headers['Access-Control-Allow-Origin'],
            $headers['Access-Control-Allow-Headers'],
            $headers['Access-Control-Allow-Credentials'],
            $headers['Access-Control-Allow-Methods'],
            $headers['Access-Control-Expose-Headers']
        );

        $error = [
            'status'  => $status,
            'message' => $message,
            'reason'  => $reason
        ];

        return false;
    }
}