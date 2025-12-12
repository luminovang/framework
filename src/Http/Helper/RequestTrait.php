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
namespace Luminova\Http\Helper;

use \Generator;
use \JsonException;
use Luminova\Http\Uri;
use Luminova\Luminova;
use \App\Config\Session;
use Luminova\Http\Method;
use Luminova\Utility\Mime;
use Luminova\Cookies\FileJar;
use Luminova\Http\HttpStatus;
use Luminova\Http\Message\Stream;
use \Psr\Http\Message\UriInterface;
use \Psr\Http\Message\StreamInterface;
use Luminova\Exceptions\LogicException;
use Luminova\Interface\CookieJarInterface;
use \Psr\Http\Message\UploadedFileInterface;
use Luminova\Exceptions\InvalidArgumentException;
use Luminova\Http\{File, Header, Server, UserAgent};

/**
 * @mixin \Luminova\Http\Request
 */
trait RequestTrait
{
    /**
     * Methods that can contain request body data.
     * 
     * @var array<string,bool> $BODY_METHODS
     */
    private static array $BODY_METHODS = [
        'POST'      => true,
        'PUT'       => true,
        'PATCH'     => true,
        'DELETE'    => true,
        'QUERY'     => true,
    ];

    /**
     * Auto request handling.
     *
     * @var bool $isAuto
     */
    private bool $isAuto = true;

    /**
     * Proxy headers.
     * 
     * @var array $proxyHeaders
     */
    private static array $proxyHeaders = [
        'HTTP_X_FORWARDED_FOR',
        'HTTP_FORWARDED_FOR_IP',
        'HTTP_X_REAL_IP',
        'HTTP_VIA',
        'HTTP_FORWARDED',
        'HTTP_PROXY_CONNECTION',
    ];

    /**
     * Lazily resolve and expose read-only properties.
     *
     * @param array{
     *  server: ?Header<\Luminova\Interface\LazyObjectInterface>,
     *  header: ?Server<\Luminova\Interface\LazyObjectInterface>,
     *  userAgent: ?UserAgent<\Luminova\Interface\LazyObjectInterface>
     * } $readonly 
     */
    private array $readonly = [
        'server' => null,
        'header' => null,
        'userAgent' => null
    ];

    /**
     * Target request URI+Query string.
     * 
     * @var string $uriQueryString
     */
    private string $uriQueryString = '/';

    /**
     * Optional request attributes.
     * 
     * @var array<string,mixed> $attributes
     */
    private array $attributes = [];

    /**
     * Raw request contents.
     * 
     * @var string|null $row
     */
    private ?string $raw = null;

    /**
     * Hostname info.
     *
     * @var array|null $hostnameInfo
     */
    private ?array $hostnameInfo = null;

    /**
     * Proxy dynamic HTTP verb accessors (e.g. getPost, getPut).
     *
     * Resolves method calls like `$request->getPost('field', 'default')`
     * to values from the parsed request body.
     *
     * @param string $method Invoked method name.
     * @param array  $arguments [0 => field, 1 => default]
     *
     * @return mixed Return request field value or default. 
     * @throws InvalidArgumentException If method or field is invalid.
     * @internal
     */
    public function __call(string $method, array $arguments): mixed 
    {
        if($method === 'all'){
            return $this->getParsedBody((bool) ($arguments[0] ?? false));
        }

        $field = $arguments[0] ?? null;

        if (!$field || !is_string($field)) {
            throw new InvalidArgumentException(sprintf(
                'Method "%s()" requires a non-empty field name. Use %s::getParsedBody() instead.',
                $method,
                self::class
            ));
        }

        $httpMethod = ($method !== 'get' && str_starts_with($method, 'get')) 
            ? substr($method, 3) 
            : $method;
            
        $httpMethod = strtoupper($httpMethod);

        if(!in_array($httpMethod, Method::METHODS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Method "%s()" is not a supported HTTP request accessor.', 
                $method
            ));
        }

        return $this->parsedBody[$httpMethod][$field] 
            ?? $arguments[1] 
            ?? null;
    }

    /**
     * Lazily read-only properties getter proxy.
     *
     * Supported properties:
     * - server: Server instance
     * - header: Header instance
     * - userAgent: Browser UserAgent
     *
     * @param string $property Property name.
     * 
     * @return Server|Header|UserAgent
     * @throws InvalidArgumentException If property is not defined.
     * @internal
     */
    public function __get(string $property): mixed
    {
        $property = ($property === 'agent') ? 'userAgent' : $property;

        if (!array_key_exists($property, $this->readonly)) {
            throw new InvalidArgumentException("Undefined property: {$property}");
        }

        return $this->fromReadonlyLazyProperty($property);
    }

    /**
     * Disallow dynamic property setting.
     *
     * @param string $property Property name.
     *
     * @return void
     * @throws LogicException If attempting to modify a read-only property.
     * @internal
     */
    public function __set(string $property, mixed $value): void
    {
        $property = ($property === 'agent') ? 'userAgent' : $property;

        throw new LogicException(array_key_exists($property, $this->readonly) 
            ? "Cannot modify read-only property: {$property}"
            : "Undefined or inaccessible property: {$property}"
        );
    }

    /**
     * Lazily resolve and expose read-only properties.
     *
     * Supported properties:
     * - server: Server instance
     * - header: Header instance
     * - userAgent: Browser UserAgent
     *
     * Values are initialized on first access and cached for subsequent calls.
     * Attempting to modify any read-only property will throw an exception.
     *
     * @param string $property Property name.
     * 
     * @return Server|Header|UserAgent|null
     */
    private function fromReadonlyLazyProperty(string $property): mixed
    {
        if ($this->readonly[$property] === null) {
            $this->readonly[$property] = match ($property) {
                'server' => $this->isAuto 
                    ? Server::fromGlobal()
                    : new Server($this->getServerParams()),
                'header' => new Header($this->isAuto ? null : $this->serverParams),
                'userAgent' => new UserAgent(),
                default => null
            };
        }

        return $this->readonly[$property];
    }

    /**
     * {@inheritDoc}
     */
    public function isProxy(): bool
    {
        static $proxy = null;

        if($proxy !== null){
            return $proxy;
        }

        foreach (self::$proxyHeaders as $header) {
            if (($this->isAuto && isset($_SERVER[$header])) || isset($this->serverParams[$header])){
                return $proxy = true;
            }
        }
        
        return $proxy = false;
    }

    /**
     * {@inheritDoc}
     */
    public function isGraphQL(): bool
    {
        $body = $this->parsedBody[$this->getAnyMethod()] ?? [];

        if ($body === [] || !isset($body['query'])) {
            return false;
        }

        $query = $body['query'] ?? '';

        if (empty($query) || !is_string($query) || json_validate($query)) {
            return false;
        }

        return str_contains($query, '(') 
            && str_contains($query, '{')
            && str_ends_with($query, '}');
    }

    /**
     * {@inheritdoc}
     */
    public function getFiles(): array
    {
        return $this->parseRequestFile(
            $this->files ?: $_FILES, 
            isGenerator: false
        ) ?: [];
    }

    /**
     * {@inheritdoc}
     */
    public function getRequestTarget(): string
    {
        return $this->uriQueryString ?: '/';
    }

    /**
     * {@inheritdoc}
     */
    public function getServerParams(): array
    {
        if ($this->isAuto) {
            return $_SERVER;
        }

        return $this->serverParams ?? [];
    }

    /**
     * {@inheritdoc}
     */
    public function __toArray(): array
    {
        return $this->getParsedBody();
    }

    /**
     * {@inheritdoc}
     */
    public function jsonSerialize(): mixed
    {
        return $this->getParsedBody();
    }

    /**
     * {@inheritdoc}
     */
    public function getCookieParams(): array
    {
        $cookies = $this->cookies 
            ?? $this->header->get('Cookie') 
            ?? $this->server->get('HTTP_COOKIE');

        if(empty($cookies)){
            return [];
        }

        $options = [
            ...FileJar::DEFAULT_OPTIONS,
            'domain' => '.' . $this->getHost()
        ];

        return is_string($cookies) 
            ? FileJar::parseFromHeader(explode('; ', $cookies), default: $options)
            : FileJar::parseFromGlobal($cookies, default: $options);
    }

    /**
     * {@inheritdoc}
     */
    public static function getFromMultipart(string $data, string $boundary): array
    {
        $params = [];
        $files = [];
        $parts = explode($boundary, $data);
        array_pop($parts);

        foreach ($parts as $part) {
            $tPart = trim($part);
            if (
                $tPart === '' || 
                $tPart == "--" || 
                $tPart == "--\r\n"
            ) {
                continue;
            }

            [$rawHeaders, $content] = explode("\r\n\r\n", $part, 2) + [null, null];
            $content = rtrim($content ?? '');
            $headers = self::getMultipartHeaders($rawHeaders);

            if (
                $headers !== [] &&
                isset($headers['content-disposition']) && 
                preg_match('/name="([^"]+)"/', $headers['content-disposition'], $matches)
            ) {
                $isFile = preg_match('/filename="([^"]+)"/', $headers['content-disposition'], $fileMatches);
                $value = $isFile ? [
                    'name'      => $fileMatches[1],
                    'type'      => $headers['content-type'] ?? 'application/octet-stream',
                    'size'      => strlen($content),
                    'error'     => UPLOAD_ERR_OK,
                    'content'   => $content,
                    'tmp_name'  => null
                ] : (json_validate($content) ? json_decode($content, true, 512, JSON_BIGINT_AS_STRING) : $content);

                if(str_contains($matches[1], '[') && str_ends_with($matches[1], ']')){
                    $info = self::getFieldInfo($matches[1]);

                    if($isFile){
                        $files[$info['field']] = self::getArrayField($files[$info['field']] ?? []);

                        if($info['key'] === null){
                            $files[$info['field']][] = $value;
                        }else{
                            $files[$info['field']][$info['key']] = $value;
                        }
                    }else{
                        $params[$info['field']] = self::getArrayField($params[$info['field']] ?? []);

                        if($info['key'] === null){
                            $params[$info['field']][] = $value;
                        }else{
                            $params[$info['field']][$info['key']] = $value;
                        }
                    }
                }elseif($isFile){
                    $files[$matches[1]] = $value;
                }else{
                    $params[$matches[1]] = $value;
                }
            }
        }

        return ['params' => $params, 'files' => $files];
    }

    /**
     * {@inheritdoc}
     */
    public function toMultipart(): string
    {
        $boundary = '------LuminovaFormBoundary';
        $boundary .= Luminova::hash('xxh3', microtime(true), fallbackAlgo: 'md5');
        
        $body = 'boundary=';

        foreach ($this->getParsedBody() as $key => $value) {
            $isArray = is_array($value);
            $body .= "{$boundary}\r\n";

            if ($isArray && (!empty($value['tmp_name']) || !empty($value['content']))) {
                $filePath = $value['tmp_name'] ?? null;
                $fileSize = $value['size'] ?? self::fnBox('filesize', $filePath);
                $fileType = $value['type'] ?? Mime::guess($filePath) ?? 'application/octet-stream';
                $fileName = $value['name'] ?? self::fnBox('basename', $filePath);
                
                $fileContent = ($filePath === null) 
                    ? $value['content'] 
                    : file_get_contents($filePath);

                $body .= "Content-Disposition: form-data; name=\"{$key}\"; filename=\"{$fileName}\"\r\n";
                if($fileSize){
                    $body .= "Content-Length: {$fileSize}\r\n";
                }
                $body .= "Content-Type: {$fileType}\r\n\r\n";
                $body .= "{$fileContent}\r\n";
            } else {
                $body .= "Content-Disposition: form-data; name=\"{$key}\"\r\n\r\n";
                $body .= $isArray ? json_encode($value) . "\r\n" : "{$value}\r\n";
            }
        }

        $body .= "{$boundary}--\r\n";

        return $body;
    }

    /**
     * {@inheritdoc}
     */
    public function toString(): string
    {
        if($this->raw !== null){
            return $this->raw;
        }

        $type = $this->getContentType();

        if (str_contains($type, 'application/json')) {
            try{
                return $this->raw = (json_encode($this->getParsedBody(), JSON_THROW_ON_ERROR) ?: '');
            }catch(JsonException){
                return '';
            }
        }
        
        if (str_contains($type, 'multipart/form-data')) {
            return $this->raw = 'Content-Type: multipart/form-data; ' . $this->toMultipart();
        }
    
        return $this->raw = http_build_query($this->getParsedBody());
    }

    /**
     * {@inheritdoc}
     */
    public function getBody(): StreamInterface
    {
        if($this->body instanceof StreamInterface){
            return $this->body;
        }

        $body = '';

        if ($this->body !== []) {
            $body = http_build_query($this->body, '', '&', PHP_QUERY_RFC3986);
            $this->body = [];
        }

        return $this->body = Stream::fromString($body, readOnly: true);
    }

    /**
     * {@inheritDoc}
     */
    public function isBodySupported(?string $method = null): bool
    {
        $method = ($method === null) 
            ? $this->getMethod()
            : strtoupper($method);

        return isset(self::$BODY_METHODS[$method]);
    }

    /**
     * {@inheritdoc}
     */
    public function getHeaders(): array
    {
        return $this->header->all();
    }

    /**
     * {@inheritdoc}
     */
    public function hasHeader(string $name): bool 
    {
        return $this->header->has($name);
    }

    /**
     * Retrieve a specific HTTP header.
     *
     * @param string $name Header name (case-insensitive).
     * 
     * @return array Returns an array of v
     */
    public function getHeader(string $name): array
    {
        return (array) $this->header->get($name, []);
    }

     /**
     * Retrieve a specific HTTP header as a comma-separated string.
     *
     * @param string $header Header name (case-insensitive).
     * 
     * @return string Returns concatenated header values, or empty string if missing.
     */
    public function getHeaderLine(string $header): string
    {
        return implode(', ', $this->getHeader($header));
    }

    /**
     * {@inheritdoc}
     */
    public function withStatus(int $code, string $reasonPhrase = ''): static
    {
        if ($code < 100 || $code >= 600) {
            throw new InvalidArgumentException(sprintf(
                'Invalid HTTP status code: %d was provided, status code must be between 1xx and 5xx.',
                $code
            ));
        }

        $new = clone $this;
        $new->statusCode = $code;
        $new->reasonPhrase = $reasonPhrase ?: HttpStatus::phrase($code);
        return $new;
    }

    /**
     * {@inheritdoc}
     */
    public function withoutHeader(string $name): static
    {
        $new = clone $this;
        $new->header->remove($name);
        unset($new->headers[$name]);

        return $new;
    }

    /**
     * {@inheritdoc}
     */
    public function withHeader(string $name, $value): static
    {
        Header::assert($name, isValue: false);
        $value = Header::normalize($value);

        $new = clone $this;
        $new->headers[$name] = (array) $value;


        return $new;
    }

    /**
     * {@inheritdoc}
     */
    public function withProtocolVersion(string $version): static
    {
        if ($this->protocolVersion === $version) {
            return $this;
        }

        $new = clone $this;
        $new->protocolVersion = $version;

        return $new;
    }

    /**
     * {@inheritdoc}
     */
    public function withAddedHeader(string $name, $value): static
    {
        Header::assert($name, isValue: false);
        $value = Header::normalize($value);
        $normalized = strtolower($name);

        $new = clone $this;
        $new->headers[$normalized] = array_merge(
            $new->headers[$normalized] ?? [], 
            (array) $value
        );

        return $new;
    }

    /**
     * {@inheritdoc}
     */
    public function withBody(StreamInterface $body): static
    {
        $new = clone $this;
        $new->body = $body;

        return $new;
    }

    /**
     * {@inheritdoc}
     */
    public function withMethod(string $method): static
    {
        if ($method === '') {
            throw new InvalidArgumentException('HTTP method cannot be empty');
        }

        if ($this->method === $method) {
            return $this;
        }

        $clone = clone $this;
        $clone->method = $method;
        return $clone;
    }

    /**
     * {@inheritdoc}
     */
    public function withRequestTarget(string $requestTarget): static
    {
        $clone = clone $this;
        $clone->uriQueryString = ($requestTarget !== '') ? $requestTarget : '/';
        return $clone;
    }

    /**
     * {@inheritdoc}
     */
    public function withUri(UriInterface $uri, bool $preserveHost = false): static
    {
        $clone = clone $this;
        $clone->uri = $uri;
        $clone->uriQueryString = $clone->buildRequestTarget();

        if (!$preserveHost && $uri->getHost() !== '') {
            $clone->headers['host'] = [$uri->getHost()];
        }

        return $clone;
    }

    /**
     * Check if header IIS with UrlRewriteModule? was set indicating that url was rewritten.
     *
     * @return bool Return true if header IIS with UrlRewriteModule? was set and its 1.
     */
    private function wasUrlRewrite(): bool
    {
        if ((int) $this->server->get('IIS_WasUrlRewritten', 0) === 1) {
            $this->server->remove('IIS_WasUrlRewritten');
            $this->header->remove('IIS-WasUrlRewritten');
            return true;
        }

        return false;
    }

    /**
     * Parses and sets up request cookies.
     * 
     * @return CookieJarInterface
     */
    private function parseRequestCookies(): CookieJarInterface
    {
        $cookie = new FileJar([], ['readOnly' => true]);
        $cookies = $this->cookies 
            ?? $this->header->get('Cookie') 
            ?? $this->server->get('HTTP_COOKIE');

        if(empty($cookies)){
            return $cookie;
        }

        $config = new Session();
        $options = [
            ...FileJar::DEFAULT_OPTIONS,
            'domain' => '.' . $this->getHost()
        ];

        $cookie->setCookies(
            is_string($cookies) 
                ? FileJar::parseFromHeader(explode('; ', $cookies), false, $options)
                : FileJar::parseFromGlobal($cookies, false, $options)
        );

        if($cookie->has($config->cookieName)){
            $cookie->setCookie($config->cookieName)
                ->setOptions([
                    'domain'    =>  $config->sessionDomain,
                    'path'      =>  $config->sessionPath,
                    'secure'    =>  true,
                    'httponly'  =>  true,
                    'expires'   =>  $config->expiration,
                    'samesite'  =>  $config->sameSite,
                    'raw'       =>  false
                ]);
        }
        
        return $cookie;
    }

    /**
     * Build request URI.
     *
     * @return string
     */
    private function buildRequestTarget(): string
    {
        if (!$this->uri || $this->uri === '/') {
            return '/';
        }

        if($this->uri instanceof UriInterface){
            $path = $this->uri->getPath() ?: '/';
            $query = $this->uri->getQuery();
        }else{
            $parts = parse_url((string) $this->uri);
            $query = $parts['query'] ?? '';
            $path = $parts['path'] ?? '/';
        }

        return ($query !== '') ? $path . '?' . $query : $path;
    }

    /**
     * Parses and validates the current request hostname and optional port.
     *
     * Extracts the host from the request headers or server variables, validates
     * its format and port, and caches the parsed information for reuse by
     * `getHostname()` and `getPort()`.
     *
     * The returned mode indicates the parsing result:
     * - 0: No hostname was provided.
     * - 1: Valid hostname or IP address.
     * - 2: Invalid hostname or port.
     * - 3: Hostname was provided but could not be parsed.
     *
     * IPv6 addresses are returned with brackets to preserve valid host authority syntax.
     *
     * @return array{host: ?string, port: ?int, mode: int} The parsed hostname information.
     */
    private function parseHostname(): array
    {
        if ($this->hostnameInfo !== null) {
            return $this->hostnameInfo;
        }

        $data = [
            'host' => null,
            'port' => null,
            'mode' => 0
        ];

        $hostname = $this->header->get('Host')
            ?: $this->server->get('HTTP_HOST')
            ?: $this->server->get('SERVER_NAME')
            ?: null;

        if (!is_string($hostname) || ($hostname = trim($hostname)) === '') {
            return $this->hostnameInfo = $data;
        }

        $data['mode'] = 3;
        $parts = parse_url("http://{$hostname}");

        if (
            is_array($parts)
            && isset($parts['host'])
            && !isset($parts['user'], $parts['pass'])
            && !isset($parts['path'], $parts['query'], $parts['fragment'])
        ) {
            $host = strtolower($parts['host']);
            $port = $parts['port'] ?? null;

            $validPort = $port === null || ($port >= 1 && $port <= 65535);

            $validHost = filter_var($host, FILTER_VALIDATE_IP) !== false
                || (
                    strlen($host) <= 253
                    && preg_match(
                        '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*\.?$/i',
                        $host
                    ) === 1
                );

            $data['mode'] = ($validPort && $validHost) ? 1 : 2;
            $data['host'] = str_contains($host, ':')
                ? "[{$host}]"
                : $host;

            if ($port !== null) {
                $data['port'] = $port;
            }
        }

        return $this->hostnameInfo = $data;
    }

    /**
     * Check of referer and origin.
     * 
     * @param string $context Context (e.g, `referer` or `origin`).
     * @param bool $strict Strict: $sameOrigin For `referer` and allow referer for `origin`.
     * @param bool $subdomains Allow subdomains If not `$sameOrigin` or strictly allow in `origin`. 
     * 
     * @return bool
     */
    private function isSameOriginFrom(
        string $context, 
        bool $strict = false, 
        bool $subdomains = false,
        ?array &$parts = null
    ): bool
    {
        $origin = '';
        $isReferer = $context === 'referer';

        if(!$isReferer){
            $origin = $this->header->get('Origin') 
                ?? $this->server->get('HTTP_ORIGIN');
        }

        if($isReferer || (!$origin && $strict)){
            $origin = $this->header->get('Referer') 
                ?? $this->server->get('HTTP_REFERER');
        }

        if(!$origin){
            return false;
        }

        $parts = parse_url($origin) ?: null;

        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            $parts = null;
            return false;
        }

        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            $parts = null;
            return false;
        }

        if ($isReferer && $strict) {
            $host = strtolower($this->getHostname(false));

            if (!$host || strtolower($parts['host']) !== $host) {
                $parts = null;
                return false;
            }

            return true;
        }

        $host = strtolower($parts['host']);
        $appHost = strtolower(APP_HOSTNAME);
        $isSame = $host === $appHost;

        if (!$subdomains) {
            if($isSame){
                return true;
            }
        }elseif($isSame || str_ends_with($host, '.' . $appHost)){
            return true;
        }

        $parts = null;
        return false;
    }

    /**
     * Extract the request URI from server parameters.
     *
     * Derived from Zend Framework 1.x (2010).
     * @param bool $asString
     *
     * @internal
     */
    private function detectRequestUri(bool $asString = false): UriInterface|string
    {
        $uri = '/';

        if ($this->wasUrlRewrite() && $this->server->has('UNENCODED_URL')) {
            // IIS7 with URL Rewrite: make sure we get the unencoded URL (double slash problem)
            $uri = $this->server->get('UNENCODED_URL');
            $this->server->remove('UNENCODED_URL');
        } elseif (($query = $this->server->get('REQUEST_URI')) !== null) {
            // Regular REQUEST_URI, handle fragment removal and query string parsing
            $uri = strtok($query, '#');
        } elseif ($this->server->has('ORIG_PATH_INFO')) {
            // IIS 5.0, PHP as CGI
            $uri = $this->server->get('ORIG_PATH_INFO');
            if (($query = $this->server->get('QUERY_STRING')) !== null) {
                $uri .= '?' . $query;
            }

            $this->server->remove('ORIG_PATH_INFO');
        }

        // Set the request URI
        $this->server->set('REQUEST_URI', $uri);

        if($asString){
            return $uri;
        }

        return Uri::fromString($uri);
    }

    /**
     * Parse and initialize request URL, server params, and headers.
     * 
     * @return void
     * @throws InvalidArgumentException If the provided URI is malformed.
     */
    private function parseRequestUrl(): void
    {
        $this->isAuto = $this->uri !== null;

        if (!$this->isAuto) {
            $this->uri = $this->detectRequestUri(true);

            $this->uriQueryString = strtok($this->uri, '?');
            $_SERVER['PATH_INFO'] = $this->uriQueryString;
            return;
        }

        $parts = $this->normalizeUriParts($this->uri);
        $method = strtoupper($this->method ?? 'GET');
        $path = $parts['path'] ?? '/';

        $this->serverParams = array_replace(
            Server::getDefault(), 
            $this->serverParams ?? []
        );

        $this->serverParams['REQUEST_METHOD'] = $method;
        $this->serverParams['PATH_INFO'] = $path;

        if (!empty($parts['host'])) {
            $this->serverParams['SERVER_NAME'] = $parts['host'];
            $this->serverParams['HTTP_HOST'] = $parts['host'];
        }

        if (!empty($parts['scheme'])) {
            $https = ($parts['scheme'] === 'https');
            $this->serverParams['HTTPS'] = $https ? 'on' : 'off';
            $this->serverParams['SERVER_PORT'] = $https ? 443 : 80;
        }

        if (!empty($parts['port'])) {
            $this->serverParams['SERVER_PORT'] = $parts['port'];
            $this->serverParams['HTTP_HOST'] .= ':' . $parts['port'];
        }

        if (!empty($parts['user'])) {
            $this->serverParams['PHP_AUTH_USER'] = $parts['user'];
        }

        if (!empty($parts['pass'])) {
            $this->serverParams['PHP_AUTH_PW'] = $parts['pass'];
        }

        if (
            $this->body 
            && empty($this->serverParams['CONTENT_TYPE']) 
            && $this->isBodySupported($method)
        ) {
            $this->serverParams['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
        }

        if ($this->protocolVersion !== null) {
            $protocol = $this->protocolVersion;

            if (!str_starts_with($protocol, 'HTTP/')) {
                $protocol = 'HTTP/' . $protocol;
            }

            $this->serverParams['SERVER_PROTOCOL'] = $protocol;
        }
        
        $query = $parts['query'] ?? '';

        $this->uriQueryString = $path;
        $this->serverParams['REQUEST_URI'] = ($query === '') ? $path : "{$path}?{$query}";
        $this->serverParams['QUERY_STRING'] = $query;

        $this->serverParams = array_merge(
            $this->headers ?? [], 
            $this->serverParams
        );
    }

    /**
     * Normalize URI parts.
     *
     * @param UriInterface|string $uri
     * 
     * @return array{
     *     scheme?: string|null,
     *     host?: string|null,
     *     port?: int|null,
     *     user?: string|null,
     *     pass?: string|null,
     *     path?: string,
     *     query?: string|null,
     *     fragment?: string,
     *     authority?: string
     * } Return URL parts.
     * @throws InvalidArgumentException If failed to parse URI.
     */
    private function normalizeUriParts(UriInterface|string $uri): array
    {
        if ($uri instanceof Uri) {
            return $uri->toArray();
        }

        if ($uri instanceof UriInterface) {
            [$user, $pass] = array_pad(explode(':', $uri->getUserInfo(), 2), 2, null);

            return [
                'scheme' => $uri->getScheme() ?: null,
                'host'   => $uri->getHost() ?: null,
                'port'   => $uri->getPort(),
                'path'   => $uri->getPath() ?: '/',
                'query'  => $uri->getQuery() ?: null,
                'user'   => $user,
                'pass'   => $pass,
            ];
        }

        $parts = parse_url((string) $uri);
        
        if ($parts === false) {
            throw new InvalidArgumentException(sprintf('Malformed URI "%s".', $uri));
        }

        return $parts;
    }

    /**
     * Parse the request body based on the request method.
     * 
     * @return void
     */
    private function parseRequestBody(): void
    {
        if ($this->parsedBody !== []) {
            return;
        }

        $method = $this->getMethod();
        $isStream = ($this->body instanceof StreamInterface);
    
        if($isStream || $this->body){
            if($isStream){
                $this->parsedBody = [$method => $this->readStreamBody($this->body)];
                return;
            }

            $this->parsedBody = [$method => $this->body[$method] ?? $this->body];
        }else{
            $this->parsedBody = [];
            $this->parsedBody[$method] = ($method === 'POST') ? $_POST : $_GET;
            $input = $this->getRaw();

            if(!empty($input)){
                $this->parsedBody[$method] = array_merge(
                    $this->parsedBody[$method],
                    $this->readStreamBody($input)
                );
                $input = null;
            }
        }

        if(!$this->isGet()){
            $this->parsedBody[$method] = $this->parsedBody[$method] + $this->getQueryParams();
        }

        if ($this->files === []) {
            $this->files = $_FILES ?? [];
        }
    }

    /**
     * Read request body from stream or raw input.
     * 
     * @param StreamInterface|array|string $input The request input.
     * 
     * @return array<string,mixed> Return request body.
     */
    private function readStreamBody(StreamInterface|array|string $input): array 
    {
        $body = [];
        $type = $this->getContentType();

        if(is_array($input)){
            $body = $input;
        }else{
            $input = (string) $input;

            if(str_contains($type, 'multipart/form-data')){
                $boundary = $this->getBoundary();

                if($boundary){
                    $result = self::getFromMultipart($input, '--' . $boundary);

                    $body = $result['params'] ?? [];
                    $this->files = $result['files'] ?? [];

                    $result = null;
                }
            } elseif(str_contains($type, 'application/json') && json_validate($input)) {
                try{
                    $body = json_decode(
                        $input, 
                        true, 
                        512, 
                        JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING
                    ) ?: [];
                }catch(JsonException){}
            }

            if($body === [] && preg_match('/^[\w%]+=[^&]*(&[\w%]+=[^&]*)*$/', $input)){
                parse_str($input, $body);
            }

            if($body === [] && $input){
                $body = [$input];
            }
        }

        if ($this->files === []) {
            $this->files = $_FILES ?? [];
        }

        if($this->isGet()){
            return $body;
        }

        return $body + $this->getQueryParams();
    }

    /**
     * Parse the uploaded file(s) information and return file instances.
     *
     * @param array|null $file File information array.
     * @param int|null $index Optional file index for multiple files.
     * 
     * @return Generator<int,UploadedFileInterface,void,void>|UploadedFileInterface|null Return the parsed file information or null if the file array is empty.
     */
    private function parseRequestFile(
        ?array $file, 
        ?int $index = null,
        bool $isGenerator = true
    ): Generator|UploadedFileInterface|null
    {
        if($file === [] || $file === null){
            return null;
        }

        if (is_array($file['name'] ?? null)) {
            return ($index === null)
                ? $this->createFileGenerator($file, asGenerator: $isGenerator)
                : (isset($file['name'][$index]) ? $this->createFileInstance($file, $index) : null);
        }

        if (isset($file[0]['name'])) {
            return ($index === null) 
                ? $this->createFileGenerator($file, true, $isGenerator) 
                : $this->createFileInstance($file[$index] ?? [], $index, true);
        }

        return $this->createFileInstance($file, isFlat: true);
    }

    /**
     * Parses raw multipart headers into an associative array.
     *
     * @param string $rawHeaders The raw header string from a multipart request.
     * 
     * @return array Return an associative array where keys are lowercase header names 
     *          and values are their corresponding values.
     */
    private static function getMultipartHeaders(string $rawHeaders): array 
    {
        $headers = [];

        foreach (explode("\r\n", $rawHeaders) as $headerLine) {
            if (str_contains($headerLine, ': ')) {
                [$key, $value] = explode(': ', $headerLine, 2);
                $headers[strtolower($key)] = $value;
            }
        }

        return $headers;
    }

    /**
     * Extracts the base field name and key from a given field string.
     *
     * @param string $field The field name, which may include array-style brackets (e.g., "foo[bar]").
     * @return array{field: string, key: string|null} Return an associative array with:
     *               - 'field' => The base field name.
     *               - 'key'   => The key inside brackets, or null if absent.
     */
    private static function getFieldInfo(string $field): array 
    {
        if (preg_match('/^([^\[]+)\[([^\]]*)\]$/', $field, $matches)) {
            return [
                'field' => $matches[1], 
                'key' => ($matches[2] === '') ? null : $matches[2]
            ];
        }

        return ['field' => $field, 'key' => null];
    }

    /**
     * Ensures field value is always returned as an array.
     *
     * @param mixed $field The input value, which may be a scalar, an array, or null.
     * 
     * @return array If the input is already an array, it is returned as-is. 
     *               If null or an empty array, returns an empty array.
     *               Otherwise, wraps the input in an array.
     */
    private static function getArrayField(mixed $field): array 
    {
        if (!$field || $field === []) {
            return [];
        }

        return is_array($field) ? $field : [$field];
    }

    /**
     * Create `UploadedFileInterface` instances from uploaded file data.
     *
     * Can return either a generator (lazy) or an array (eager), depending on `$asGenerator`.
     *
     * @param UploadedFileInterface[]array $files File data from the request (like $_FILES or normalized array)
     * @param bool $isFlat Flatten developer-friendly flat structure
     * @param bool $asGenerator Return a Generator if true; otherwise return an array
     *
     * @return Generator<int,UploadedFileInterface>|array<int,UploadedFileInterface>
     */
    private function createFileGenerator(array $files, bool $isFlat = false, bool $asGenerator = true): mixed
    {
        $generator = function (array $files, bool $isFlat): Generator {
            $entries = $isFlat ? $files : array_keys($files['name']);

            foreach ($entries as $index => $file) {
                yield $index => $this->createFileInstance($isFlat ? $file : $files, $index, $isFlat);
            }
        };

        if ($asGenerator) {
            return $generator($files, $isFlat);
        }

        return iterator_to_array($generator($files, $isFlat));
    }

    /**
     * Extract multiple file attributes from a normalized file array.
     *
     * @param array $file Normalized file array.
     * @param string[] $keys List of file attribute keys to extract
     *                       (e.g. `name`, `tmp_name`, `size`, `type`, `error`).
     * @param int|null $index Optional index for multi-file inputs.
     *
     * @return array<string,mixed> Associative array of resolved file attributes.
     */
    private static function fileEntries(array $file, array $keys, ?int $index): array
    {
        $entries = [];

        foreach ($keys as $key) {
            $value = ($index === null)
                ? ($file[$key] ?? null)
                : ($file[$key][$index] ?? null);

            if ($value === null && $key === 'size') {
                $value = 0;
            }

            $entries[$key] = $value;
        }

        return $entries;
    }

    /**
     * Create a File instance from the provided file data.
     *
     * @param UploadedFileInterface|array $file File data from the request.
     * @param int $index Index for handling multiple file uploads (default: 0).
     * @param bool $isFlat Wether index for handling multiple file uploads for flat structure (default: false).
     * 
     * @return UploadedFileInterface Return the created File instance.
     */
    private function createFileInstance(
        UploadedFileInterface|array $file, 
        int $index = 0, 
        bool $isFlat = false
    ): ?UploadedFileInterface
    {
        if ($file === []) {
            return null;
        }

        if ($file instanceof UploadedFileInterface) {
            return $file;
        }

        $entries = self::fileEntries(
            $file,
            ['name', 'tmp_name', 'size', 'type', 'error', 'content', 'full_path'],
            $isFlat ? null : $index
        );

        $name    = $entries['name'];
        $temp    = $entries['tmp_name'];
        $size    = (int) $entries['size'];
        $type    = $entries['type'];
        $error   = (int) ($entries['error'] ?? UPLOAD_ERR_OK);
        $content = $entries['content'];
        $path    = $entries['full_path']; // For JS Upload Libraries

        $isBlob = ($content !== null || $this->isBlobUpload($temp, $type, $name, $path));
        $size = ($content && $size === 0) ? strlen($content) : $size;

        // Sanitize and derive name
        $path = ($path && $path !== 'blob') ? basename($path) : $path;
        $name ??= ($path && $path !== 'blob') ? $path : bin2hex(random_bytes(8));

        // Derive extension
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if(!$type && $extension){
           $type = Mime::guess($extension);
        }
        
        $type ??= Mime::guess($temp) ?: 'application/octet-stream';
        $extension = $extension ?: (Mime::findExtension($type) ?: '');

        if ($extension && !str_ends_with($name, ".{$extension}")) {
            $name .= ".{$extension}";
        }

        // Error handling for missing content or temp
        $error = ($error === UPLOAD_ERR_OK && ($size === 0 || ($content === null && $temp === null)) )
            ? UPLOAD_ERR_NO_FILE
            : $error;

        return new File(
            $index,
            $name,
            $type,
            $size,
            $extension,
            $temp,
            $error,
            $content,
            $isBlob
        );
    }

    /**
     * Determine if the file is uploaded as a blob or part of a chunked upload.
     * 
     * Chunked uploads commonly have a file name like 'blob', a MIME type of 'application/octet-stream',
     * and still a temporary file path ('tmp_name'). If these conditions are met, the file may be part of
     * a chunked upload or treated as a BLOB.
     *
     * @param string|null $temp The temporary file path of the uploaded file.
     * @param string|null $type The MIME type of the uploaded file.
     * @param string|null $name The original file name.
     * @param string|null $path Optional full path provided by JS libraries.
     *
     * @return bool Returns true if the file is detected as a blob upload, false otherwise.
     */
    private function isBlobUpload(?string $temp, ?string $type, ?string $name, ?string $path): bool
    {
        if (
            $temp === null || 
            $name === null || 
            $name === 'blob' || 
            $path === 'blob' ||
            !$type || 
            $type === 'application/octet-stream' 
        ) {
            return true;
        }

        $pattern = '/chunk|part|blob/i';
        return (
            ($temp && preg_match($pattern, $temp)) || 
            ($name && preg_match($pattern, $name)) || 
            ($path && preg_match($pattern, $path))
        );
    }

    /**
     * Call function PHP function if path is null.
     *
     * @param string $fn The name of the function to call.
     * @param string|null $path The path to apply the function to.
     *
     * @return mixed Return the result of called function to the path.
     */
    private static function fnBox(string $fn, ?string $path): mixed 
    {
        return ($path === null) ? null : $fn($path);
    }
}