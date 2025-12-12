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

use \Psr\Http\Message\StreamInterface;
use Luminova\Exceptions\JsonException;
use Luminova\Exceptions\Http\ResponseException;

/**
 * @phpstan-type PreserveTag 'TEXTAREA'|'SCRIPT'|'STYLE'|'SVG'|'MATH'|'CODE'|'PRE'|'textarea'|'script'|'style'|'svg'|'math'|'code'|'pre'
 * @phpstan-type PreserveTags list<PreserveTag>
 */
interface ContentResponseInterface
{
    /**
     * Create a response instance with optional content processing.
     *
     * Supports HTTP status, headers, content compression, HTML minification,
     * and optional code block enhancements.
     *
     * If `$content` is provided, it is processed immediately.
     *
     * When code block options are not explicitly provided, their values are
     * resolved from the corresponding output configuration settings when
     * HTML minification is enabled.
     *
     * @param string|array|object|null $content Response content.
     * @param int $status HTTP status code (default: 200).
     * @param array<string,mixed> $headers Response headers.
     * @param bool $compress Enable response compression.
     * @param bool $minify Enable HTML minification (default: `false`).
     * @param PreserveTags|null $preserveTags Case-insensitive HTML tag names whose contents are preserved.
     *                                      Null uses `output.minify.preserve.tags`, falling back to
     *                                      `['TEXTAREA', 'CODE']` when the setting is absent.
     *
     * @return ContentResponseInterface Returns a shared response instance.
     * @throws ResponseException If content processing fails.
     */
    public static function getInstance(
        string|array|object|null $content = null,
        int $status = 200,
        array $headers = [],
        bool $compress = false,
        bool $minify = false,
        ?array $preserveTags = null,
    ): self;

    /**
     * Creates or retrieves a response instance.
     *
     * Returns a new independent instance when sharing is disabled.
     * Otherwise, returns the shared instance, creating it if necessary.
     *
     * @param bool $shared Whether to reuse the shared instance.
     *
     * @return ContentResponseInterface Returns a new or shared response instance.
     */
    public static function create(bool $shared = true): self;
    
    /**
     * Set the HTTP status code for the response.
     *
     * @param int $status The HTTP status code to be set.
     * 
     * @return self Return instance of the Response class.
     */
    public function setStatus(int $status): self;

    /**
     * Enable or disable content compression using encoding (e.g., `gzip`, `deflate`).
     *
     * @param bool $compress Whether to compress content (default: true).
     * 
     * @return self Return instance of the Response class.
     */
    public function enableCompression(bool $compress = true): self;

    /**
     * Configures HTML content minification.
     *
     * Overrides the `output.minify.html` environment setting.
     *
     * @param bool $minify Whether to enable HTML minification (default: true).
     * @param PreserveTags|null $preserveTags Case-insensitive HTML tag names whose contents are preserved.
     *                                      Null keeps the current setting. An empty array clears the
     *                                      configured tag list.
     * @param string[]|null $codeBlockButtons Code block actions to enable (e.g. `copy`, `ai`, `run`) (default: `env('output.minify.codeblock.buttons')`) when `null`..
     *
     * @return self Returns the Response instance for method chaining.
     */
    public function enableHtmlMinifier(
        bool $minify = true,
        ?array $preserveTags = null,
        ?array $codeBlockButtons = null
    ): self;

    /**
     * Set an individual HTTP header.
     *
     * @param string $key The header name.
     * @param mixed $value The header value for name.
     * 
     * @return self Return instance of the Response class.
     */
    public function setHeader(string $key, mixed $value): self;

    /**
     * Set multiple HTTP headers at once.
     *
     * @param array<string,mixed> $headers An associative array of headers.
     * 
     * @return self Return instance of the Response class.
     */
    public function setHeaders(array $headers): self;

    /**
     * Send all response headers and the status code to the client without content body.
     * 
     * Optionally validate request headers based on `App\Config\Security` if `$validate` is set to true.
     * 
     * @param bool $validate Whether to apply APIs headers validations (default: false).
     * 
     * @return void
     */
    public function send(bool $validate = false): void;

    /**
     * Send the HTTP status code header with the corresponding status message.
     * Additionally, it sends the 'Status' header for compatibility with older clients.
     * 
     * @return bool Returns true if the status header is valid and successfully sent, otherwise false.
     */
    public function sendStatus(): bool;

    /**
     * Get the current HTTP status code.
     * 
     * @return int Return the current HTTP status code.
     */
    public function getStatusCode(): int;

    /**
     * Retrieve the value of a specific HTTP header.
     * 
     * @param string $name The header name.
     * 
     * @return mixed Return the header value, or null if not found.
     */
    public function getHeader(string $name): mixed;

    /**
     * Retrieve all set HTTP headers.
     * 
     * @return array<string,mixed> Return an array of all headers.
     */
    public function getHeaders(): array;

    /**
     * Retrieve response metadata built by `setContent()`.
     * 
     * **Returned Array Keys:**
     * - `exit`: Response exit code (e.g., `STATUS_*`).
     * - `status`: HTTP status code to send.
     * - `headers`: Validated response headers.
     * - `contents`: Processed response body.
     *
     * @return array{
     *      exit: int,
     *      status: int,
     *      headers: array<string,mixed>,
     *      contents: string
     * } Response data previously built using `setContent()`.
     * 
     * @see self::setContent()
     * @see self::output()
     * 
     * @example - Example:
     * ```php
     * $response = new Response();
     * $response->setContent('<p>Hello world!</p>');
     * 
     * $result = $response->getResult();
     * 
     * echo $result['contents'];
     * ```
     */
    public function getResult(): array;

    /**
     * Clear all previously set HTTP headers.
     * 
     * @return void
     */
    public function clearHeaders(): void;

    /**
     * Clear any redirects headers.
     * 
     * Removes headers:
     * - Refresh
     * - Location
     * 
     * @return void
     * 
     * @see self::hasRedirects()
     */
    public function clearRedirects(): void;

    /**
     * Check if the response headers contain any redirects.
     * 
     * Check for headers:
     * - Refresh
     * - Location
     * 
     * @return bool Return true if redirects are set, false otherwise.
     * 
     * @see self::clearRedirects()
     */
    public function hasRedirects(): bool;

    /**
     * Marks the response as failed.
     *
     * When enabled, response methods such as `output()`, `render()`,
     * `json()`, and `html()` return `STATUS_ERROR` instead of
     * `STATUS_SUCCESS`, regardless of content or HTTP status code.
     *
     * This allows middleware to signal failures, such as authentication
     * errors, so the routing system can terminate execution.
     *
     * @param bool $failed Whether the response is failed (default: `true`).
     *
     * @return self Returns the Response instance.
     *
     * @example - Example
     * ```php
     * $response = (new Response())
     *     ->asFailed()
     *     ->setContent(['message']);
     *
     * $response->output(); // Returns STATUS_ERROR
     * ```
     *
     * @note Use this method for middleware failures or when explicitly
     *       returning `STATUS_ERROR`.
     */
    public function asFailed(bool $failed = true): self;

    /**
     * Checks whether the response is marked as failed.
     *
     * @return bool Returns `true` if the response is failed, otherwise `false`.
     */
    public function isFailed(): bool;

    /**
     * Render and send response content along with optional headers.
     *
     * - Processes headers and content (minification, compression).
     * - Sends headers and outputs the response body.
     *
     * @param string $content Response content to render.
     * @param array<string,mixed> $headers Optional headers to send with the content.
     * 
     * @return int Returns `STATUS_SUCCESS` if content is sent, or `STATUS_SILENCE` for empty responses.
     * 
     * @throws ResponseException If any error occur while rendering response.
     */
    public function render(string $content, array $headers = []): int;

    /**
     * Build and process response content without sending it.
     *
     * - Converts non-string content to JSON automatically.
     * - Processes headers, minification, compression, and content length.
     * - Stores the result internally for later retrieval via `getResult()`.
     *
     * @param string|array|object $content Response body or data to convert to JSON.
     * 
     * @return self Return instance of the Response class.
     * @throws ResponseException If processing fails.
     * 
     * @see self::getResult()
     * @see self::output()
     * @see self::json()
     * @see self::html()
     * @see self::text()
     * @see self::xml()
     * 
     * @example - Example:
     * ```php
     * $response = new Response();
     * $response->setContent('<p>Hello world!</p>');
     * 
     * $result = $response->getResult();
     * echo $result['contents'];
     * ```
     */
    public function setContent(string|array|object $content): self;

    /**
     * Send the processed response to the client.
     *
     * - Outputs HTTP status, headers, and body generated by `setContent()`.
     * - Clears output buffers before sending content.
     * - Optionally skips sending headers if they have already been sent.
     *
     * @param bool $ifHeaderNotSent If `true`, headers are only sent 
     *              if they **have not** already been sent (default: false).
     * 
     * @return int Response exit code: `STATUS_SUCCESS`, `STATUS_SILENCE`, or `STATUS_ERROR`.
     *
     * @see self::setContent()
     * @see self::asFailed()
     */
    public function output(bool $ifHeaderNotSent = false): int;

    /**
     * Send a JSON response.
     *
     * @param array|object $content An array or JSON object data to be encoded as JSON string.
     * @param int $flags Optional JSON encoding flags.
     * 
     * @return int Return status code: `STATUS_SUCCESS` if successful, otherwise `STATUS_ERROR`.
     * 
     * @throws ResponseException If any error occur while rendering response.
     * @throws JsonException Throws if a JSON encoding error occurs.
     */
    public function json(
        array|object $content, 
        int $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_BIGINT_AS_STRING
    ): int;

    /**
     * Send a plain text response.
     *
     * @param string $content Text content to send.
     * 
     * @return int Return status code: `STATUS_SUCCESS` if successful, otherwise `STATUS_ERROR`.
     * 
     * @throws ResponseException If any error occur while rendering response.
     */
    public function text(string $content): int;

    /**
     * Send an HTML response.
     *
     * @param string $content HTML content to send.
     * 
     * @return int Return status code: `STATUS_SUCCESS` if successful, otherwise `STATUS_ERROR`.
     * 
     * @throws ResponseException If any error occur while rendering response.
     */
    public function html(string $content): int;

    /**
     * Send an XML response.
     *
     * @param string $content XML content to send.
     * 
     * @return int Return status code: `STATUS_SUCCESS` if successful, otherwise `STATUS_ERROR`.
     * 
     * @throws ResponseException If any error occur while rendering response.
     */
    public function xml(string $content): int;

    /**
     * Send a file or content to the client as a browser download.
     *
     * @param StreamInterface|string|resource $source File path, open stream resource,
     *                                                stream object, or raw string content.
     * @param string|null $name Optional name for the downloaded file.
     * @param int $chunkSize Maximum number of bytes to send per chunk.
     *                       Defaults to 8192 (8 KB).
     * @param int $delay Delay between chunks in microseconds. Defaults to 0.
     *
     * @return bool Returns true if the download succeeds, or false otherwise.
     * @throws \Luminova\Exceptions\FileException If directory does not exist.
     *
     * @see self::stream()
     * @see \Luminova\Http\Downloader For advanced download options.
     */
    public function download(
        mixed $source,
        ?string $name = null,
        int $chunkSize = 8192,
        int $delay = 0
    ): bool;

    /**
     * Stream a file to the client in chunks.
     *
     * Creates a file renderer for the file's parent directory and streams
     * the file with optional ETag validation, caching, and chunk delays.
     *
     * @param string $filepath Full path to the file, for example
     *                         `/writeable/storages/images/image.png`.
     * @param bool $eTag Whether to generate and validate ETag headers (default: true).
     * @param bool $weakEtag Whether to use a weak ETag (default: false).
     * @param int $expiry Cache lifetime in seconds. Set to 0 to disable caching.
     * @param int $length Maximum number of bytes read per chunk. Defaults to 2 MB.
     * @param int $delay Delay between chunks in microseconds. Defaults to 0.
     *
     * @return bool Returns true if the file is streamed successfully, or false
     *              if the file cannot be streamed.
     *
     * @see self::download()
     * @see \Luminova\Storage\Renderer For advanced file rendering options.
     */
    public function stream(
        string $filepath,
        bool $eTag = true,
        bool $weakEtag = false,
        int $expiry = 0,
        int $length = (1 << 21),
        int $delay = 0
    ): bool;

    /**
     * Redirects the client to the specified URL and terminates execution.
     *
     * Supports standard HTTP redirects using the `Location` header or
     * client-side refresh redirects using the `Refresh` header. Automatically
     * selects a suitable redirect status based on the request method when
     * no valid redirect status has been configured.
     *
     * Falls back to a `Refresh` redirect on Microsoft IIS when using
     * the standard redirect method.
     *
     * @param string $uri The target URL to redirect to.
     * @param bool $useRefresh Whether to use the `Refresh` header instead of `Location`.
     *
     * @return never
     * @see Luminova\Funcs\redirect() Global redirect helper.
     *
     * @example - Usage:
     *
     * ```php
     * new Response(302)->redirect('users/1000');
     * ```
     */
    public function redirect(string $uri, bool $useRefresh = false): never;
}