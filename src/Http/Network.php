<?php
declare(strict_types=1);
/**
 * Luminova Framework HTTP network request class.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Http;

use \Throwable;
use \App\Kernel;
use Luminova\Luminova;
use Luminova\Http\Client\Guzzle;
use \Psr\Http\Client\ClientInterface;
use Luminova\Promise\{Promise, Rejected};
use \GuzzleHttp\Exception\GuzzleException;
use Luminova\Interface\{ExceptionInterface, PromiseInterface};
use \GuzzleHttp\Exception\RequestException as GuzzleRequestException;
use \Psr\Http\Message\{ResponseInterface, RequestInterface, UriInterface};
use Luminova\Exceptions\{RuntimeException, Http\RequestException, BadMethodCallException};

/**
 * Network client for making HTTP requests synchronously or asynchronously.
 * 
 * Supports dynamic method resolution for HTTP verbs such as GET, POST, PUT, etc.
 * Use `config()` to set default configuration (e.g., base_uri).
 * 
 * Use `SharedHttpConfig` for settings intended to work with either built-in
 * client. For driver-specific settings, use the shape for the active client.
 * In particular, Guzzle timeouts use seconds and Novio timeouts use milliseconds.
 *
 * @phpstan-import-type GuzzleConfig from \Luminova\Http\Client\Guzzle
 * @phpstan-import-type NovioConfig from \Luminova\Http\Client\Novio
 * @phpstan-type SharedHttpConfig array{
 *     base_uri?: string,
 *     allow_redirects?: bool,
 *     decode_content?: bool|string,
 *     form_params?: array<array-key, mixed>,
 *     headers?: array<string, string|list<string>>,
 *     http_errors?: bool,
 *     idn_conversion?: bool|int,
 *     proxy?: string|array{http?: string, https?: string, no?: list<string>},
 *     query?: array<array-key, mixed>,
 *     sink?: string|resource,
 *     stream?: bool,
 *     verify?: bool|string
 * }
 * @phpstan-type NetworkConfig SharedHttpConfig|GuzzleConfig|NovioConfig
 *
 * @template T of object
 *
 * ResponseInterface: 
 * 
 * @method static ResponseInterface get(UriInterface|string $url, NetworkConfig $options = [])
 * @method static ResponseInterface put(UriInterface|string $url, NetworkConfig $options = [])
 * @method static ResponseInterface patch(UriInterface|string $url, NetworkConfig $options = [])
 * @method static ResponseInterface delete(UriInterface|string $url, NetworkConfig $options = [])
 * @method static ResponseInterface head(UriInterface|string $url, NetworkConfig $options = [])
 * @method static ResponseInterface options(UriInterface|string $url, NetworkConfig $options = [])
 *
 * PromiseInterface:
 * 
 * @method static PromiseInterface getAsync(UriInterface|string $url, NetworkConfig $options = [])
 * @method static PromiseInterface postAsync(UriInterface|string $url, NetworkConfig $options = [])
 * @method static PromiseInterface putAsync(UriInterface|string $url, NetworkConfig $options = [])
 * @method static PromiseInterface patchAsync(UriInterface|string $url, NetworkConfig $options = [])
 * @method static PromiseInterface deleteAsync(UriInterface|string $url, NetworkConfig $options = [])
 * @method static PromiseInterface headAsync(UriInterface|string $url, NetworkConfig $options = [])
 * @method static PromiseInterface optionsAsync(UriInterface|string $url, NetworkConfig $options = [])
 *
 * @see https://luminova.ng/docs/0.0.0/http-clients/http-clients-network-utility
 */
final class Network
{
    /**
     * Custom flag to skip header in request.
     * 
     * @var int SKIP_HEADER
     */
    public final const SKIP_HEADER = 5319;

    /**
     * The network client interface to use.
     * 
     * @var \Luminova\Interface\ClientInterface<ClientInterface>|ClientInterface|null $http
     */
    private static ?ClientInterface $http = null;

    /**
     * The network client interface to use.
     * 
     * @var NetworkConfig $config
     */
    private static array $config = [];

    /**
     * Prevent direct instantiation.
     */
    private function __construct() {}

    /**
     * Handle dynamic static method calls for HTTP verbs.
     *
     * @param string $method The HTTP method name or async variant.
     * @param array{0?: UriInterface|string, 1?: NetworkConfig} $arguments URL and optional request options.
     *
     * @return ResponseInterface|PromiseInterface|mixed Response object or a Promise for async requests.
     *
     * @throws BadMethodCallException Throws if invalid parameters are passed.
     * @throws RequestException If an error occurs during the request.
     * @throws \Luminova\Exceptions\Http\ConnectException If a connection to the server cannot be established.
     * @throws \Luminova\Exceptions\Http\ClientException If the client encounters a 4xx HTTP error.
     * @throws \Luminova\Exceptions\Http\ServerException If the server encounters a 5xx HTTP error.
     * 
     * @example - Enables static calls like:
     * ```php
     * Network::get('https://api.example.com/user/100');
     * Network::postAsync('https://api.example.com', [...]);
     * ```
     * @example - Using base URL
     * 
     * ```php
     * Network::config(['base_uri' => 'https://example.com']);
     * 
     * Network::get('/user/100');
     * ```
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        return self::resolve($method, $arguments, true);
    }

    /**
     * Define immutable global configurations for HTTP requests.
     *
     * This method sets global options such as `base_uri`, headers, or timeouts.
     * It must be called **before** making any network request (especially when using static methods),
     * as the configuration becomes locked after the first usage.
     *
     * @param NetworkConfig $config Configuration for the client selected by the service kernel.
     * @return void
     *
     * @example - Setting a base URL for all static requests:
     *
     * ```php
     * Network::config([
     *     'base_uri' => 'https://example.com/'
     * ]);
     *
     * // Then, you can make relative requests:
     * Network::get('user/100/info');
     * ```
     *
     * > **Note:** This method is best suited for static usage, where a default base URL
     * or common settings (e.g., headers) are required across all requests.
     * Once the client is created, the config cannot be changed.
     */
    public static function config(array $config): void
    {
        self::$config = $config;
    }

    /**
     * Set the HTTP client used by the Network class.
     *
     * Overrides the default client for all outgoing requests.
     * If not set, the default Luminova `\Luminova\Http\Client\Novio` client is used.
     *
     * @param ClientInterface $client HTTP client implementation.
     * 
     * @return void
     */
    public static function client(ClientInterface $client): void
    {
        self::$http = $client;
    }

    /**
     * Retrieves the current HTTP client instance.
     * 
     * This method returns the Luminova `Novio` or `Guzzle` client object if it is being used; otherwise, 
     * it returns the client interface object.
     *
     * @return ClientInterface|null Returns the instance of the HTTP client used for requests.
     */
    public static function getClient(): ClientInterface
    {
        if(!self::$http instanceof ClientInterface){
            return self::create();
        }

        if(self::$http instanceof Guzzle){
            return self::$http->getClient();
        }

        return self::$http;
    }

    /**
     * Execute a synchronous GET request.
     *
     * Sends a GET request to the given URI and returns the server response.
     *
     * @param UriInterface|string $uri The target URI.
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return ResponseInterface Returns the request response object.
     *
     * @throws RequestException  On request errors.
     * @throws \Luminova\Exceptions\Http\ConnectException  On connection failures.
     * @throws \Luminova\Exceptions\Http\ClientException   On 4xx client errors.
     * @throws \Luminova\Exceptions\Http\ServerException   On 5xx server errors.
     */
    public static function get(
        UriInterface|string $uri = '',
        array $options = []
    ): ResponseInterface {
        try {
            return self::create()->request('GET', $uri, $options);
        } catch (Throwable $e) {
            return self::handleRequestException($e, false);
        }
    }

    /**
     * Dispatch an HTTP request and return a promise.
     *
     * By default, the request is sent asynchronously. To force synchronous
     * execution, pass `['async' => false]` in the options array.
     *
     * @param UriInterface|string $uri Request URI object or URI string.
     * @param string $method HTTP method (GET, POST, etc.).
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return PromiseInterface Promise resolving to the HTTP response.
     *
     * @example - Example:
     * ```php
     * Network::fetch(
     *     'https://example.com',
     *     'GET',
     *     ['headers' => ['Accept' => 'application/json']]
     * )->then(
     *     fn (ResponseInterface $response) => 
     *         echo $response->getBody()->getContents()
     * )->catch(
     *     fn (Throwable $e) => echo $e->getMessage()
     * );
     * ```
     */
    public static function fetch(
        UriInterface|string $uri = '',
        string $method = 'GET',
        array $options = []
    ): PromiseInterface 
    {
        return self::requestAsync($method, $uri, $options);
    }

    /**
     * Execute a synchronous POST request.
     *
     * Sends a POST request to the given URI and returns the server response.
     *
     * @param UriInterface|string $uri Target URI.
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return ResponseInterface Returns the request response object.
     *
     * @throws RequestException On request errors.
     * @throws \Luminova\Exceptions\Http\ConnectException On connection failures.
     * @throws \Luminova\Exceptions\Http\ClientException On 4xx client errors.
     * @throws \Luminova\Exceptions\Http\ServerException On 5xx server errors.
     */
    public static function post(
        UriInterface|string $uri = '',
        array $options = []
    ): ResponseInterface 
    {
        try {
            return self::create()->request('POST', $uri, $options);
        } catch (Throwable $e) {
            return self::handleRequestException($e, false);
        }
    }

    /**
     * Send a synchronous HTTP request.
     *
     * Executes an HTTP request using the given method and URI and
     * returns the server response.
     *
     * @param string $method HTTP method (e.g., GET, POST).
     * @param UriInterface|string $uri Request URI object or URI string.
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return ResponseInterface Returns the request response object.
     *
     * @throws RequestException  On request errors.
     * @throws \Luminova\Exceptions\Http\ConnectException  On connection failures.
     * @throws \Luminova\Exceptions\Http\ClientException   On 4xx client errors.
     * @throws \Luminova\Exceptions\Http\ServerException   On 5xx server errors.
     */
    public static function request(
        string $method,
        UriInterface|string $uri = '',
        array $options = []
    ): ResponseInterface 
    {
        try {
            return self::create()->request($method, $uri, $options);
        } catch (Throwable $e) {
            return self::handleRequestException($e, false);
        }
    }

    /**
     * Send a synchronous HTTP request using a request object.
     *
     * Dispatches a fully configured request instance and returns
     * the server response.
     *
     * @param RequestInterface<T> $request Prepared request instance.
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return ResponseInterface Returns the request response object.
     *
     * @throws RequestException  On request errors.
     * @throws \Luminova\Exceptions\Http\ConnectException  On connection failures.
     * @throws \Luminova\Exceptions\Http\ClientException   On 4xx client errors.
     * @throws \Luminova\Exceptions\Http\ServerException   On 5xx server errors.
     */
    public static function send(
        RequestInterface $request,
        array $options = []
    ): ResponseInterface 
    {
        return self::doSend($request, $options);
    }

    /**
     * Send an HTTP request asynchronously.
     *
     * Dispatches the given request using the configured HTTP client and
     * returns a promise that resolves to the response.
     *
     * @param RequestInterface<T> $request Fully configured request instance.
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return PromiseInterface Promise resolving to the request response.
     */
    public static function sendAsync(
        RequestInterface $request,
        array $options = []
    ): PromiseInterface 
    {
        return self::doSend($request, $options, true, true);
    }

    /**
     * Send an HTTP request asynchronously using a URI.
     *
     * Creates and dispatches an asynchronous request for the given HTTP method
     * and URI, returning a promise that resolves to the response.
     *
     * @param string $method HTTP method (GET, POST, etc.).
     * @param UriInterface|string $uri Request URI object or URI string.
     * @param NetworkConfig $options Request options for the active client.
     *
     * @return PromiseInterface Promise resolving to the request response.
     */
    public static function requestAsync(
        string $method,
        UriInterface|string $uri = '',
        array $options = []
    ): PromiseInterface 
    {
        try {
            return self::create()->requestAsync($method, $uri, $options);
        } catch (Throwable $e) {
            return self::handleRequestException($e, true);
        }
    }

    /**
     * Create or return the shared HTTP client instance.
     *
     * @return ClientInterface|\Luminova\Interface\ClientInterface<ClientInterface>
     */
    private static function create(): ClientInterface
    {
        if (self::$http instanceof ClientInterface) {
            return self::$http;
        }

        $client = Kernel::resolve(Kernel::SERVICE_HTTP_CLIENT, false, self::$config);

        if ($client instanceof ClientInterface) {
            return self::$http = $client;
        }

        throw new RuntimeException(sprintf(
            'Invalid HTTP client: %s returned by %s; expected %s implementation.',
            get_class($client),
            'App\Kernel::getHttpClient()',
            ClientInterface::class
        ));
    }

    /**
     * Send request from request object.
     * 
     * @param RequestInterface<T> $request
     * @param NetworkConfig $options Request options for the active client.
     * @param bool $async
     * @param bool $promise
     * 
     * @return PromiseInterface|ResponseInterface Return guzzle promise or response object for Novio client.
    */
    private static function doSend(
        RequestInterface $request, 
        array $options = [],
        bool $async = false,
        bool $promise = false
    ): PromiseInterface|ResponseInterface
    {
        try{
            return $async 
                ? self::create()->sendAsync($request, $options)
                : self::create()->send($request, $options);
        } catch (Throwable $e) {
            return self::handleRequestException($e, $promise);
        }
    }

    /**
     * Handles a GuzzleRequestException by returning the response if available.
     *
     * This method processes a Guzzle request exception, checking if a valid response is present.
     * If a response is available, it returns the ResponseInterface; otherwise, it returns null.
     *
     * @param Throwable $e The exception thrown during request.
     * @param bool $promise
     *
     * @return PromiseInterface|ResponseInterface|never Returns the response if present, or null if no response is available.
     * @throws RequestException $e Throw the exception encountered during a request.
     */
    private static function handleRequestException(
        Throwable $e, 
        bool $promise = false
    ): PromiseInterface|ResponseInterface
    {
        if($e instanceof GuzzleRequestException) {
            if($promise){
                return new Promise(function($resolve, $reject) use($e){
                    ($e->getResponse() instanceof ResponseInterface)
                        ? $resolve($e->getResponse())
                        : $reject($e);
                });
            }

            if ($e->getResponse() instanceof ResponseInterface) {
                return $e->getResponse();
            }
        }
        
        if($promise){
            return new Rejected(
                ($e instanceof ExceptionInterface) 
                    ? $e 
                    : new RequestException(
                        $e->getMessage(), 
                        $e->getCode(), 
                        $e->getPrevious()
                    )
            );
        }

        self::handleLuminovaException($e);
    }

    /**
     * Handles an App Exception by throwing a RequestException or re-throwing the original exception.
     *
     * This method processes an App Exception. If the exception is an instance of App Exception,
     * it rethrows it; otherwise, it wraps the exception in a RequestException and throws it.
     *
     * @param Throwable $e The application-specific or guzzle exception.
     *
     * @return never
     * @throws \Exception
     */
    private static function handleLuminovaException(Throwable $e): never
    {
        if ($e instanceof ExceptionInterface) {
            throw $e;
        }

        $err = $e->getPrevious();

        if (
            ($err instanceof ExceptionInterface)
            || ($err instanceof GuzzleException)
        ) {
            throw new RequestException(
                $err->getMessage(), 
                $err->getCode(), 
                $err->getPrevious()
            );
        }

        throw new RequestException(
            $e->getMessage(), 
            $e->getCode(), 
            $err
        );
    }

    /**
     * Resolves the dynamic method name and performs the corresponding HTTP request.
     *
     * @param string $method The HTTP method (e.g., 'get', 'post', 'put', etc.)
     * @param array{0?: UriInterface|string, 1?: NetworkConfig} $arguments URL and optional request options.
     * @param bool $isStatic Flag to indicate static method context.
     *
     * @return mixed Response object or a Promise.
     *
     * @throws BadMethodCallException for invalid static calls with no arguments.
     */
    private static function resolve(string $method, array $arguments, bool $isStatic = false): mixed
    {
        $options = $arguments[1] ?? [];
        $url = $arguments[0] ?? '';
        $isAsync = str_ends_with($method, 'Async');

        if ($isStatic) {
            $base = $options['base_uri'] 
                ?? self::$config['base_uri'] 
                ?? null;

            if ($url === '' && empty($base)) {
                $error = new BadMethodCallException(sprintf(
                    'Bad static method call: Network::%s(...) requires at least a URL, 
                    or set base_uri via Network::config().',
                    $method
                ));

                if($isAsync){
                    return new Rejected($error);
                }

                throw $error;
            }
        }

        try{
            if ($isAsync) {
                return self::create()->requestAsync(substr($method, 0, -5), $url, $options);
            }

            return self::create()->request($method, $url, $options);
        } catch (Throwable $e) {
            return self::handleRequestException($e, $isAsync);
        }
    }
}