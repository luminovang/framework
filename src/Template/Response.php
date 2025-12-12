<?php 
declare(strict_types=1);
/**
 * Class for handling HTTP responses.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Template;

use \Throwable;
use Luminova\Runtime;
use Luminova\Config\Env;
use Luminova\Http\Header;
use Luminova\Utility\Mime;
use Luminova\Http\Downloader;
use Luminova\Utility\Encoder;
use Luminova\Storage\Renderer;
use Luminova\Template\Minifier;
use Luminova\Exceptions\JsonException;
use Luminova\Exceptions\ClassException;
use function Luminova\Funcs\http_status_header;
use Luminova\Exceptions\Http\ResponseException;
use Luminova\Interface\ContentResponseInterface;

/**
 * @phpstan-import-type PreserveTags from ContentResponseInterface
 *
 * @see https://luminova.ng/docs/0.0.0/templates/template-response-handling
 */
final class Response implements ContentResponseInterface
{
    /**
     * Response result.
     * 
     * @var array<string,mixed> $result
     */
    private array $result = [];

    /**
     * Mark response as failed.
     * 
     * @var bool $isFailed
     */
    private bool $isFailed = false;

    /**
     * Shared object.
     * 
     * @var ContentResponseInterface|null $instance
     */
    private static ?ContentResponseInterface $instance = null;

    /**
     * Code block actions to add (e.g. `copy`, `ai`, `run`).
     * 
     * When null, uses `env(output.minify.codeblock.buttons)`.
     *
     * @var array|null $codeblockButtons
     */
    private ?array $codeblockButtons = null;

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
     * @throws ResponseException If content processing fails.
     */
    public function __construct(
        string|array|object|null $content = null,
        private int $status = 200,
        private array $headers = [],
        private bool $compress = false,
        private bool $minify = false,
        private ?array $preserveTags = null
    )
    {
        if($content !== null){
            $this->setContent($content);
        }
    }

    /**
     * {@inheritdoc}
     */
    public static function getInstance(
        string|array|object|null $content = null,
        int $status = 200,
        array $headers = [],
        bool $compress = false,
        bool $minify = false,
        ?array $preserveTags = null
    ): self 
    {
        if (!self::$instance instanceof ContentResponseInterface) {
            self::$instance = new self(
                $content,
                $status,
                $headers,
                $compress,
                $minify,
                $preserveTags
            );
        }

        return self::$instance;
    }

    /**
     * {@inheritdoc}
     */
    public static function create(bool $shared = true): self 
    {
        if(!$shared){
            return new self();
        }

        if(!self::$instance instanceof ContentResponseInterface){
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Static proxy method.
     *
     * @param string $method Method to call.
     * @param array $arguments Optional arguments to pass.
     * 
     * @return mixed Return result of called method
     */
    public static function __callStatic(string $method, array $arguments): mixed 
    {
        $instance = new self();

        if(method_exists($instance, $method)){
            return $instance->{$method}(...$arguments);
        }

        $instance = null;
        throw new ClassException(sprintf(
            'Method: %s does not exist in: %s',
            $method,
            self::class
        ));
    }

    /**
     * {@inheritdoc}
     */
    public function setStatus(int $status): self 
    {
        $this->status = $status;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function enableCompression(bool $compress = true): self 
    {
        $this->compress = $compress;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function enableHtmlMinifier(
        bool $minify = true, 
        ?array $preserveTags = null,
        ?array $codeBlockButtons = null
    ): self 
    {
        $this->minify = $minify;
        $this->preserveTags = $preserveTags 
            ?? $this->preserveTags;
            
        $this->codeblockButtons = $codeBlockButtons 
            ?? $this->codeblockButtons;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function setHeader(string $key, mixed $value): self 
    {
        $this->headers[$key] = $value;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function setHeaders(array $headers): self 
    {
        $this->headers = $headers;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function send(bool $validate = false): void 
    { 
        Runtime::cleanOutputBuffers('all');
        Runtime::setOutputHandler(true, false);

        Header::send(
            array_replace(
                Header::getDefault(null), 
                $this->headers
            ), 
            status: $this->status,
            applyCorsHeaders: $validate
        );

        Runtime::cleanOutputBuffers('all');
    }

    /**
     * {@inheritdoc}
     */
    public function sendStatus(): bool
    {
        return http_status_header($this->status);
    }

    /**
     * {@inheritdoc}
     */
    public function getStatusCode(): int
    {
        return $this->status;
    }

    /**
     * {@inheritdoc}
     */
    public function getHeader(string $name): mixed
    {
        return $this->headers[$name] ?? null;
    }

    /**
     * {@inheritdoc}
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * {@inheritdoc}
     */
    public function getResult(): array
    {
        return $this->result;
    }

    /**
     * {@inheritdoc}
     */
    public function clearHeaders(): void
    {
        $this->headers = [];
    }
    
    /**
     * {@inheritdoc}
     */
    public function clearRedirects(): void
    {
        if(!$this->hasRedirects()) {
            return;
        }

        unset(
            $this->headers['Location'], 
            $this->headers['Refresh']
        );

        if(!isset($this->result['headers'])){
            return;
        }

        unset(
            $this->result['headers']['Location'], 
            $this->result['headers']['Refresh']
        );
    }
    
    /**
     * {@inheritdoc}
     */
    public function hasRedirects(): bool
    {
        return isset($this->headers['Location']) 
            || isset($this->headers['Refresh']);
    }

    /**
     * {@inheritdoc}
     */
    public function asFailed(bool $failed = true): self 
    {
        $this->isFailed = $failed;
        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function isFailed(): bool 
    {
        return $this->isFailed;
    }

    /**
     * {@inheritdoc}
     */
    public function setContent(string|array|object $content): self
    {
        if(!is_string($content)){
            $content = self::toJson($content);

            if(empty($this->headers['Content-Type'])){
                $this->headers['Content-Type'] = 'application/json';
            }
        }

        [$headers, $contents] = $this->process($content);

        $this->result = [
            'exit'     => $this->isFailed 
                ? STATUS_ERROR 
                : STATUS_SUCCESS,
            'status'   => $this->status,
            'headers'  => Header::parse($headers, false),
            'contents' => $contents,
        ];

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function output(bool $ifHeaderNotSent = true): int 
    {
        if($this->result === []){
            return STATUS_ERROR;
        }

        Runtime::cleanOutputBuffers('all');
        Runtime::setOutputHandler(true);
        Header::send(
            $this->result['headers'], 
            $ifHeaderNotSent, 
            false,  
            $this->status
        );

        if($this->result['contents'] !== ''){
            echo $this->result['contents'];
        }

        return (int) $this->result['exit'];
    }

    /**
     * {@inheritdoc}
     */
    public function render(string $content, array $headers = []): int
    {
        $this->headers += $headers;

        return $this->setContent($content)
            ->output();
    }

    /**
     * {@inheritdoc}
     */
    public function json(
        array|object $content, 
        int $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_BIGINT_AS_STRING
    ): int 
    {
        return $this->render(self::toJson($content, $flags), [
            'Content-Type' => 'application/json'
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function text(string $content): int 
    {
        return $this->render($content, [
            'Content-Type' => 'text/plain'
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function html(string $content): int 
    {
        return $this->render($content, [
            'Content-Type' => 'text/html'
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function xml(string $content): int 
    {
        return $this->render($content, [
            'Content-Type' => 'application/xml'
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function download(
        mixed $source, 
        ?string $name = null, 
        int $chunkSize = 8192,
        int $delay = 0
    ): bool 
    {
        $downloader = null;

        try{
            $downloader = new Downloader(
                $source, 
                $name, 
                $this->headers
            );

            return $downloader->download(
                chunkSize: $chunkSize, 
                delay: $delay
            );
        } finally{
            $downloader->close();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function stream(
        string $filepath,
        bool $eTag = true,
        bool $weakEtag = false,
        int $expiry = 0,
        int $length = (1 << 21),
        int $delay = 0
    ): bool 
    {
        if (!is_file($filepath) || !is_readable($filepath)) {
            return false;
        }

        $filename = basename($filepath);
        $path = dirname($filepath);

        return (new Renderer($path, $eTag, $weakEtag))
            ->send(
                $filename, 
                $expiry, 
                $this->headers, 
                $length, 
                $delay
            );
    }

    /**
     * {@inheritdoc}
     */
    public function redirect(string $uri, bool $useRefresh = false): never
    {
        if ($this->status < 300 || $this->status > 308) {
            $this->status = 0;
        }

        if (
            !$useRefresh
            && str_contains($_SERVER['SERVER_SOFTWARE'] ?? '', 'Microsoft-IIS')
        ) {
            $useRefresh = true;
        } 
        
        if (!$useRefresh && $this->status === 0) {
            $method = $_SERVER['REQUEST_METHOD'] ?? null;

            if ($method !== null && self::getProtocolVersion() >= 1.1) {
                $this->status = match (strtoupper($method)) {
                    'GET'    => 302,
                    'PUT',                  
                    'POST', 
                    'DELETE' => 303,
                    default  => 307,
                };
            }
        }

        $this->status = $this->status ?: 302;

        if ($useRefresh) {
            $this->setHeader('Refresh', "0;url={$uri}")->send();
        } else {
            $this->setHeader('Location', $uri)->send();
        }

        exit(STATUS_SUCCESS);
    }

    /**
     * Get the HTTP protocol version being used (e.g., `1.0`, `1.1`).
     *
     * @return float Return the HTTP protocol version.
     */
    private static function getProtocolVersion(): float
    {
        $protocol = $_SERVER['SERVER_PROTOCOL'] ?? null;

        if (
            $protocol !== null 
            && preg_match('/^HTTP\/(\d+\.\d+)$/', $protocol, $matches)
        ) {
            return (float) $matches[1];
        }

        return 1.1;
    }

    /**
     * Converts an array or object to JSON with the appropriate content type header.
     *
     * @param array|object $content Data to encode as JSON.
     * @param int $flags Optional JSON encoding flags.
     * 
     * @return string Return JSON string
     * @throws JsonException If encoding fails.
     */
    private static function toJson(
        array|object $content, 
        int $flags = JSON_UNESCAPED_SLASHES 
            | JSON_UNESCAPED_UNICODE 
            | JSON_BIGINT_AS_STRING
    ): string 
    {
        try {
            return json_encode(
                $content, 
                $flags
                | JSON_THROW_ON_ERROR 
            );
        }catch(Throwable $e){
            throw new JsonException(
                $e->getMessage(), 
                $e->getCode(), 
                $e->getPrevious()
            );
        }
    }

    /**
     * Process contents.
     * 
     * It processes response content and headers, applying minification, compression,
     * and setting required defaults like Content-Type and Content-Length.
     *
     * @param string $content Response body content.
     * 
     * @return array{0:array<string,mixed>,1:string} [processed headers, processed content]
     * @throws ResponseException If processing fails.
     */
    private function process(string $content): array
    {
        $length = 0;
  
        if(empty($this->headers['Content-Type'])){
            $this->headers['Content-Type'] = Mime::guess($content) ?: 'text/plain';
        }
       
        try{
            $isNoContent = (
                $content === '' 
                || $this->status === 204 
                || $this->status === 304
            );

            if($isNoContent){
                $content = '';
                $this->status = ($this->status !== 304) ? 204 : $this->status;
                
                unset(
                    $this->headers['Content-Type'], 
                    $this->headers['Content-Length']
                );
            } else {
                if(
                    $this->minify
                    && str_contains($this->headers['Content-Type'] ?? '', 'text/html')
                ){
                    $this->preserveTags ??= (array) Env::get('output.minify.preserve.tags', [
                        'TEXTAREA', 'CODE'
                    ]);

                    $this->codeblockButtons ??= (array) Env::get(
                        'output.minify.codeblock.buttons', 
                        []
                    );

                    $minifier = (new Minifier(preserveHtmlTags: $this->preserveTags))
                        ->codeBlockButtons($this->codeblockButtons)
                        ->minify($content, 'html');

                    $content = $minifier->getContent();
                    $length = $minifier->getLength();
                }

                if($this->compress){
                    [$encoding, $content, $length] = Encoder::compressResponse($content);

                    if($encoding !== null){
                        $this->headers['Content-Encoding'] = $encoding;
                    }
                }

                if($length <= 0){
                    $length = strlen($content);
                }

                $this->headers['Content-Length'] = $length;
            }

            $headers = array_merge(
                $this->headers, 
                ['X-System-Default-Headers' => true]
            );

            return [$headers, $content];
        }catch(Throwable $e){
            throw new ResponseException(
                $e->getMessage(), 
                $e->getCode(), 
                $e
            );
        }
    }
}