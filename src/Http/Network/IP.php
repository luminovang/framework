<?php
declare(strict_types=1);
/**
 * Luminova Framework IP Address helper.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Http\Network;

use \Throwable;
use \App\Kernel;
use Luminova\Runtime;
use Luminova\Luminova;
use App\Config\Security;
use \App\Config\IPConfig;
use \GeoIp2\Database\Reader;
use Luminova\Components\Async;
use Luminova\Storage\Filesystem;
use function Luminova\Funcs\make_dir;
use Luminova\Exceptions\FileException;
use Luminova\Exceptions\RuntimeException;

/**
 * @example Usages:
 * 
 * ```php
 * IP::toBinary('127.0.0.1');      // binary packed IPv6
 * IP::toHex('127.0.0.1');         // "0x00000000000000000000ffff7f000001"
 * IP::toAddress('000000000000...'); // "0000:0000:0000:0000:0000:ffff:7f00:0001"
 * IP::expand('::1');    // "0000:0000:0000:0000:0000:0000:0000:0001"
 * ```
 *
 * @see https://luminova.ng/docs/0.0.0/http-request-handling/client-ip-address
 */
final class IP
{
    /**
     * Tor exit node list. 
     * 
     * @var string $torExitNodeListUrl
     */
    private static string $torExitNodeListUrl = 'https://check.torproject.org/torbulkexitlist';

    /**
     * Save path. 
     * 
     * @var ?string $path
     */
    private static ?string $torExitPath = null;

    /**
     * Ordered list of headers to inspect when resolving the client IP.
     *
     * These include common proxy, CDN, and forwarding headers.
     * The first valid public IP found will be used.
     *
     * @var array $headers
     */
    private static array $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_X_REAL_IP',
        'HTTP_CLIENT_IP',
        'HTTP_X_CLUSTER_CLIENT_IP',
        'HTTP_X_FORWARDED',
        'HTTP_FORWARDED_FOR',
        'HTTP_FORWARDED',
        'REMOTE_ADDR',
    ];

    /**
     * Ip configuration.
     *
     * @var IPConfig|null $config
     */
    private static ?IPConfig $config = null;

    /**
     * Last Client ip addresses.
     *
     * @var array|null $addresses
     */
    private static ?array $addresses = null;

    /**
     * IP api rete limit error message.
     * 
     * @var array $errors
     */
    private static array $errors = [
        'RateLimited' => 'You have reached your subscription request rate limit allowance.'
    ];

    /**
     * Initializes IP
     */
    public function __construct(){}

    /**
     * Get the client's IP address.
     *
     * Resolves the client IP from the request headers and returns the first
     * valid public IP address found.
     *
     * @return string Returns the client's IP address, or a fallback address
     *                if no valid IP address is found.
     * 
     * @see self::all() - Returns all detected client and proxy IP addresses.
     * @see self::getHeaders() - Returns the available IP-related request headers.
     */
    public static function get(): string
    {
        return self::collect()[0] ?? (
            Runtime::isProduction() ? '0.0.0.0' : '127.0.0.1'
        );
    }

    /**
     * Get all detected client and proxy IP addresses.
     *
     * Resolves and returns all unique public IP addresses found in the request
     * headers, including addresses provided by trusted CDN or proxy headers.
     *
     * @return array<int, string> Returns all detected client and proxy IP addresses,
     *                            or a fallback address if none are found.
     * 
     * @see self::get() - Returns the first detected client IP address.
     * @see self::getHeaders() - Returns the available IP-related request headers.
     */
    public static function all(): array
    {
        return self::collect() ?: [
            Runtime::isProduction() ? '0.0.0.0' : '127.0.0.1'
        ];
    }

    /**
     * Get the IP-related request headers.
     *
     * @return array<string,string> Returns the available IP-related request headers
     *                               and their values.
     */
    public static function getHeaders(): array
    {
        $headers = [];

        foreach (self::$headers as $header) {
            $value = $_SERVER[$header] ?? getenv($header);

            if ($value !== false && $value !== null && $value !== '') {
                $headers[$header] = $value;
            }
        }

        return $headers;
    }

    /**
     * Retrieve the machine’s primary local IP address (IPv4 or IPv6).
     *
     * This method first attempts to resolve the IP from the system 
     * hostname using {@see IP::getPrimaryAddress()}.
     * If that fails, it falls back to platform-specific commands:
     * - On Windows: executes `ipconfig`
     * - On Unix-like systems: executes `ifconfig`
     *
     * The first detected IP address (IPv4 or IPv6) is returned.
     *
     * @return string|false Returns the detected local IP address, or false if it cannot be determined.
     */
    public static function getLocalAddress(): string|bool
    {
        if (($ip = self::getPrimaryAddress()) !== false) {
            return $ip;
        }

        $isWindows = Runtime::isPlatform('windows');
        $cmd = $isWindows ? 'ipconfig' : 'ifconfig';

        $output = @shell_exec($cmd);

        if (!$output) {
            return false;
        }

        $ipv4Pattern = $isWindows
            ? '/IPv4 Address[.\s]*:\s*([0-9]+\.[0-9]+\.[0-9]+\.[0-9]+)/'
            : '/inet\s([0-9]+\.[0-9]+\.[0-9]+\.[0-9]+)/';

        $ipv6Pattern = $isWindows
            ? '/IPv6 Address[.\s]*:\s*([a-f0-9:]+)/i'
            : '/inet6\s([a-f0-9:]+)/i';

        if (preg_match($ipv4Pattern, $output, $matches)) {
            $ip = $matches[1];

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return $ip;
            }
        }

        if (preg_match($ipv6Pattern, $output, $matches)) {
            $ip = $matches[1];

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                return $ip;
            }
        }

        return false;
    }

    /**
     * Retrieve the machine’s active local network IP address (non-loopback).
     * 
     * This method detects and returns the first non-loopback IP address (IPv4 or IPv6)
     * from the system network interfaces using platform-specific commands:
     * - On Windows: uses `ipconfig`
     * - On Unix-like systems: uses `ifconfig`
     *
     * It first tries to detect an IPv4 address, then falls back to IPv6 if none is found.
     * If no valid address is detected, it falls back to {@see IP::getPrimaryAddress()}.
     *
     * @return string|false Returns the local network IP address, or false if none can be determined.
     */
    public static function getLocalNetworkAddress(): string|bool
    {
        $isWindows = Runtime::isPlatform('windows');
        $cmd = $isWindows ? 'ipconfig' : 'ifconfig';
        $output = @shell_exec($cmd);

        if ($output) {
            $ipv4Pattern = $isWindows
                ? '/IPv4 Address[.\s]*:\s*(?!127\.0\.0\.1)([0-9]+\.[0-9]+\.[0-9]+\.[0-9]+)/'
                : '/inet\s(?!127\.0\.0\.1)([0-9]+\.[0-9]+\.[0-9]+\.[0-9]+)/';

            if (preg_match($ipv4Pattern, $output, $matches)) {
                $ip = $matches[1];

                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return $ip;
                }
            }

            $ipv6Pattern = $isWindows
                ? '/IPv6 Address[.\s]*:\s*(?!fe80)([a-f0-9:]+)/i'
                : '/inet6\s(?!fe80)([a-f0-9:]+)/i';

            if (preg_match($ipv6Pattern, $output, $matches)) {
                $ip = $matches[1];

                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                    return $ip;
                }
            }
        }

        return self::getPrimaryAddress();
    }

    /**
     * Get the machine’s primary local hostname IP address (non-loopback).
     *
     * Attempts to resolve the system hostname to an IP address.
     * Returns false if it cannot determine a valid, non-loopback IP.
     *
     * @return string|false Returns the local IP address, or false if not resolvable.
     */
    public static function getPrimaryAddress(): string|bool
    {
        $host = @getHostName();

        if (!$host) {
            return false;
        }

        $ip = @getHostByName($host);

        if (!$ip || $ip === '127.0.0.1' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        return $ip;
    }

    /**
     * Get the MAC (Media Access Control) address of the system.
     * 
     * This method attempts to retrieves the MAC address of the current system's network interface, 
     * it matches the first non-virtual, non-loopback MAC.
     *
     * Uses system commands depending on the platform:
     * - Windows: `getmac`
     * - Unix/Linux/macOS: `ip link` or `ifconfig -a`
     *
     * @return string|false Returns the first detected MAC address, or false if not found.
     */
    public static function getMacAddress(): string|bool
    {
        $cmd = Runtime::isPlatform('windows') 
            ? 'getmac' 
            : 'ip link 2>/dev/null || ifconfig -a 2>/dev/null';
        
        $output = @shell_exec($cmd);

        if (!$output) {
            return false;
        }

        //'/([a-f0-9]{2}[:-]){5}[a-f0-9]{2}/i'
        if (preg_match('/(?:ether|HWaddr)\s+([a-f0-9]{2}(?:[:-][a-f0-9]{2}){5})/i', $output, $matches)) {
            $mac = strtolower($matches[1]);

            if ($mac !== '00:00:00:00:00:00') {
                return $mac;
            }
        }

        return false;
    }

    /**
     * Retrieves detailed IP address information from a configured API provider.
     *
     * Uses the client's IP address when `$ip` is null. Optionally caches
     * successful lookup results according to the IP cache configuration
     * and associates additional metadata with the result.
     *
     * @param string|null $ip The IP address to look up, or null to use the client's IP.
     * @param array $metadata Optional metadata to associate with the lookup result.
     *
     * @return array{
     *     success: bool,
     *     provider?: string,
     *     datetime?: string,
     *     details?: array,
     *     metadata?: array,
     *     error?: array{
     *          status: int,
     *          message: string
     *     }
     * } The IP information result on success, or error details on failure.
     * 
     * @see self::clearInfoCache() To delete cached IP details.
     * @see IPConfig For API configuration.
     * 
     * > IP details are stored in `/writeable/caches/ip/` as `ip_info_{client-ip}.json`
     */
    public static function info(?string $ip = null, array $metadata = []): array
    {
        self::newIpConfig();

        $ip ??= self::get();
        $path = Luminova::root('/writeable/caches/ip/');
        $filename = "{$path}ip_info_{$ip}.json";

        $cacheEnabled = self::$config->cacheIpDetail;
        $expiration = max(0, self::$config->cacheExpiration);

        if ($cacheEnabled && is_file($filename)) {
            $modified = filemtime($filename);

            if (
                $modified !== false
                && ($expiration === 0 || ($modified + $expiration) > time())
                && ($response = Filesystem::contents($filename)) !== false
            ) {
                $cached = json_decode($response, true);

                if ($cached !== null) {
                    return $cached;
                }
            }
        }

        [$url, $settings] = self::getProvider($ip);

        if ($url === null) {
            return self::error(sprintf(
                'Invalid IP address API provider: "%s".',
                self::$config->apiProvider
            ), 700);
        }

        try {
            /**
             * @var \Psr\Http\Message\ResponseInterface|\Luminova\Interface\ResponseInterface  $response
             */
            $response = Async::await(fn() => Kernel::resolve(
                Kernel::SERVICE_HTTP_CLIENT,
                false
            )->request('GET', $url, $settings));

            $contents = ($response instanceof \Luminova\Interface\ResponseInterface) 
                ? $response->getContents()
                : $response->getBody()->getContents();

            if ($contents === null) {
                return self::error(
                    'No IP information available.', 
                    $response->getStatusCode()
                );
            }

            $result = json_decode(
                $contents,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (isset($result['error'])) {
                return self::error(
                    $result['info'] ?? $result['reason'],
                    $result['code'] ?? $response->getStatusCode()
                );
            }

            $options = [
                'success'  => true,
                'provider' => self::$config->apiProvider,
                'datetime' => date('Y-m-d H:i:s'),
                'details'  => $result,
                'metadata' => $metadata,
            ];

            if ($cacheEnabled && make_dir($path)) {
                try{
                    Filesystem::write(
                        $filename,
                        json_encode($options, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)
                    );
                } catch(Throwable){}
            }

            return $options;
        } catch (Throwable $e) {
            return self::error($e->getMessage(), $e->getCode());
        }
    }

    /**
     * Deletes cached IP address information.
     *
     * Deletes the cache for the specified IP address, or clears all cached
     * IP information when `$ip` is null.
     *
     * @param string|null $ip The IP address whose cache should be deleted, 
     *                    or null to clear all IP caches.
     *
     * @return bool True if the cache was successfully deleted or cleared, false otherwise.
     */
    public static function clearInfoCache(?string $ip = null): bool
    {
        $path = Luminova::root('/writeable/caches/ip/');

        try{
            if ($ip !== null) {
                $filename = "{$path}ip_info_{$ip}.json";

                return !is_file($filename) 
                    || Filesystem::delete($filename) > 0;
            }

            return !is_dir($path) 
                || Filesystem::delete($path, true) > 0;
        } catch(throwable){
            return false;
        }
    }
  
    /**
     * Determines whether an IP address belongs to a trusted proxy or subnet.
     *
     * Uses the current client's IP address when `$ip` is null.
     * Checks against the application's trusted proxy configuration
     * (`Security::$trustedProxies`) and supports both IPv4 and IPv6 addresses,
     * including CIDR subnet notation.
     *
     * Returns true when no trusted proxies are configured.
     *
     * @param string|null $ip The IP address to check, or null to use the client's IP.
     *
     * @return bool True if the IP address is trusted, false otherwise.
     *
     * @see Security::$trustedProxies
     */
    public static function isTrustedProxy(?string $ip = null): bool
    {
        if(Security::$trustedProxies === []){
            return true;
        }
        
        $ip ??= self::get();

        if (!$ip || !self::isValid($ip)) {
            return false;
        }

        foreach (Security::$trustedProxies as $proxy) {
            if ($ip === $proxy) {
                return true;
            }

            if (str_contains($proxy, '/')) {
                [$subnet, $mask] = explode('/', $proxy, 2);
                $subnet = trim($subnet);
                $mask = (int) $mask;

                if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $ipLong = ip2long($ip);
                    $subnetLong = ip2long($subnet);
                    $maskBits = ~((1 << (32 - $mask)) - 1);

                    if (($ipLong & $maskBits) === ($subnetLong & $maskBits)) {
                        return true;
                    }
                }elseif (
                    filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && 
                    self::matchIpv6Subnet($ip, $subnet, $mask)
                ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Determine whether an IP address is private, loopback, or reserved.
     *
     * Checks whether the given IP (or current client IP if null) falls within a
     * non-routable or special-use range:
     *   - Private networks: 10.0.0.0/8, 172.16.0.0–172.31.255.255, 192.168.0.0/16
     *   - Loopback: 127.0.0.0/8
     *   - Link-local: 169.254.0.0/16
     *   - Reserved/special IPv4 and IPv6 ranges
     *
     * @param string|null $ip Optional IP address. If null, uses `self::get()`.
     *
     * @return bool Returns true if the IP is private, reserved, loopback, 
     *              or non-routable; false if it's public.
     *
     * @example - Examples:
     * ```php
     * IP::isPrivate('127.0.0.1');       // true
     * IP::isPrivate('192.168.1.100');   // true
     * IP::isPrivate('8.8.8.8');         // false
     * IP::isPrivate('::1');             // true
     * IP::isPrivate();                  // uses current client IP
     * ```
     */
    public static function isPrivate(?string $ip = null): bool
    {
        $ip ??= self::get();

        if (!$ip) {
            return false;
        }

        if ($ip === '0.0.0.0' || $ip === '::') {
            return true;
        }

        if (!self::isValid($ip)) {
            return false;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    /**
     * Detect if an IP is a VPN, Tor exit node, hosting provider, or anonymized proxy.
     *
     * Uses the GeoIP2 Anonymous IP database from MaxMind. Requires the `geoip2/geoip2` package.
     *
     * @param string|null $ip IP address to check. Defaults to the current visitor IP.
     * @param string|null $mmdb Path to the GeoIP2 Anonymous IP database (default: `/writeable/caches/geoip2/anonymous-ip.mmdb`).
     *
     * @return bool Returns true if the IP is considered a VPN/proxy/anonymous, false otherwise.
     * @throws RuntimeException If the GeoIP2 Reader class is not installed.
     * 
     * > **Note:** 
     * > You must download the free GeoLite2 Anonymous IP database from:
     * > https://dev.maxmind.com/geoip/geoip2/geolite2/, 
     * > https://github.com/maxmind/MaxMind-DB/tree/main/test-data
     * > and provide its path to the `$mmdb` parameter or place it in the default cache folder.
     */
    public static function isVpn(?string $ip = null, ?string $mmdb = null): bool
    {
        if (!class_exists(Reader::class)) {
            throw new RuntimeException(
                'GeoIp2\Database\Reader is not installed. Run `composer require geoip2/geoip2`.'
            );
        }

        $ip ??= self::get(); 
        $mmdb ??= Luminova::root('/writeable/caches/geoip2/', 'anonymous-ip.mmdb');

        if (!is_file($mmdb)) {
            throw new RuntimeException(
                "GeoIP2 database file not found at: {$mmdb}. " .
                "Download it from https://dev.maxmind.com/geoip/geoip2/geolite2/"
            );
        }

        try {
            $data = (new Reader($mmdb))->anonymousIp($ip);

            return $data->isAnonymous
                || $data->isVpn
                || $data->isHostingProvider
                || $data->isTorExitNode;

        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Check if the given IP address is a known Tor exit node.
     *
     * The method checks the cached Tor exit node list (updated every `$expiration`
     * seconds). If the list is expired or missing, it fetches a new copy.
     *
     * @param string|null $ip Optional The IP address to check, if null default to client IP.
     * @param int $expiration Cache expiration time in seconds (default: 2,592,000 = 30 days).
     *
     * @return bool Returns true if the IP is a known Tor exit node, otherwise false.
     * @throws FileException If unable to read or write to the cache directory.
     *
     * @example - Examples:
     * ```php
     * IP::isTor('185.220.101.1'); // true or false
     * IP::isTor();                 // check current client IP
     * ```
     */
    public static function isTor(?string $ip = null, int $expiration = 2_592_000): bool 
    {
        $ip ??= self::get();

        if (!self::isValid($ip)) {
            return false;
        }

        $list = self::fetchTorNodeList($expiration);
        return $list !== false && str_contains($list, $ip);
    }

    /**
     * Validate whether an IP address is a valid IPv4.
     *
     * Automatically falls back to the current client IP if none is provided.
     *
     * @param string|null $ip Optional IP address to check.
     * 
     * @return bool Returns true if valid IPv4, false otherwise.
     *
     * @example - Examples:
     * ```php
     * IP::isIpv4('192.168.0.1'); // true
     * IP::isIpv4('::1');         // false
     * IP::isIpv4();              // check current client IP
     * ```
     */
    public static function isIpv4(?string $ip = null): bool 
    {
        return self::isValid($ip, 4);
    }

    /**
     * Validate whether an IP address is a valid IPv6.
     *
     * Automatically falls back to the current client IP if none is provided.
     *
     * @param string|null $ip Optional IP address to check.
     * 
     * @return bool Returns true if valid IPv6, false otherwise.
     *
     * @example - Examples:
     * ```php
     * IP::isIpv6('2001:db8::1');   // true
     * IP::isIpv6('192.168.1.1');   // false
     * IP::isIpv6();                // check current client IP
     * ```
     */
    public static function isIpv6(?string $ip = null): bool 
    {
        return self::isValid($ip, 6);
    }

    /**
     * Validate an IP address (IPv4 or IPv6).
     * 
     * This method ensures the IP is valid for the given version. It supports:
     * - IPv4 (e.g. `192.168.1.1`)
     * - IPv6 (e.g. `2001:db8::1`)
     * - IPv4-mapped IPv6 (e.g. `::ffff:192.168.1.1`)
     * 
     * If `$ip` is `null`, it automatically checks the current client IP (`self::get()`).
     *
     * @param string|null $ip The IP address to validate. If null, the current IP is used.
     * @param int $version The IP version: `4` (IPv4), `6` (IPv6), or `0` (any). Default is `0`.
     *
     * @return bool Returns `true` if the IP is valid for the given version, otherwise `false`.
     * 
     * @see isIpv6()
     * @see isIpv4()
     *
     * @example - Examples:
     * ```php
     * IP::isValid('192.168.1.1');            // true
     * IP::isValid('2001:db8::1', 6);         // true
     * IP::isValid('::ffff:192.168.0.1', 4);  // true
     * IP::isValid('::1');                    // true
     * IP::isValid('256.256.256.256');        // false
     * IP::isValid(null);                     // checks current client IP
     * ```
     */
    public static function isValid(?string $ip = null, int $version = 0): bool
    {
        $ip ??= self::get();

        if ($ip === '') {
            return false;
        }

        if ($ip === '0.0.0.0' || $ip === '::') {
            return true;
        }

        if (preg_match('/^::\d+\.\d+\.\d+\.\d+$/', $ip)) {
            $ip = '::ffff:' . substr($ip, 2);
        }

        $flags = match ($version) {
            4 => FILTER_FLAG_IPV4,
            6 => FILTER_FLAG_IPV6,
            default => 0
        };

        if (filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false) {
            return true;
        }

        $bin = @inet_pton($ip);
        
        if ($bin === false) {
            return false;
        }

        return match ($version) {
            4 => strlen($bin) === 4,
            6 => strlen($bin) === 16,
            default => true,
        };
    }

    /**
     * Compare two IP addresses for equality.
     *
     * This method normalizes both IPv4 and IPv6 addresses to a consistent
     * binary representation before comparing. It ensures accurate results
     * even when the same address is written in different formats
     * (e.g. `::1` and `0:0:0:0:0:0:0:1` are equal).
     *
     * IPv4-mapped IPv6 addresses (e.g. `::ffff:192.168.0.1`) are automatically
     * normalized to their native IPv4 form before comparison.
     *
     * @param string $ip1 The first IP address.
     * @param string|null $ip2 The second IP address to compare.  
     *                         If null, the current client IP is used.
     *
     * @return bool Returns true if both IP addresses are equivalent, false otherwise.
     *
     * @example - Examples:
     * ```php
     * IP::equals('127.0.0.1', '127.0.0.1');         // true
     * IP::equals('::1', '0:0:0:0:0:0:0:1');         // true
     * IP::equals('::ffff:192.168.0.1', '192.168.0.1'); // true
     * IP::equals('192.168.1.1', '192.168.1.2');     // false
     * IP::equals('invalid', '127.0.0.1');           // false
     * ```
     */
    public static function equals(string $ip1, ?string $ip2 = null): bool 
    {
        if(!$ip1 || !self::isValid($ip1)){
            return false;
        }

        $ip2 ??= self::get();

        if ($ip1 === $ip2) {
            return true;
        }

        $bin1 = self::toBinary($ip1);
        $bin2 = self::toBinary($ip2);

        if ($bin1 === false || $bin2 === false) {
            return false;
        }

        return hash_equals($bin1, $bin2);
    }

    /**
     * Convert an IPv6 (or IPv4-mapped IPv6) to its IPv4 dotted form when possible.
     *
     * - If the input is already a valid IPv4 string, it is returned as-is.
     * - If the input is a valid IPv6 that embeds an IPv4 address (mapped or compatible),
     *   the embedded IPv4 is returned (e.g. "::ffff:127.0.0.1" => "127.0.0.1", "::127.0.0.1" => "127.0.0.1").
     * - Otherwise returns false.
     *
     * @param string|null $ip IPv4/IPv6 string. If null, uses self::get().
     * 
     * @return string|false Returns IPv4 dotted string or false when conversion not possible.
     *
     * @example - Examples:
     * ```php
     * IP::toIpv4('127.0.0.1')           // "127.0.0.1"
     * IP::toIpv4('::ffff:192.168.0.1') // "192.168.0.1"
     * IP::toIpv4('::127.0.0.1')        // "127.0.0.1"
     * IP::toIpv4('2001:db8::1')        // false
     * ```
     */
    public static function toIpv4(?string $ip = null): string|bool
    {
        $ip ??= self::get();

        if (self::isValid($ip, 4)) {
            return $ip;
        }

        if (str_starts_with($ip, '::ffff:')) {
            $ipv4 = substr($ip, 7);
            return self::isValid($ipv4, 4) ? $ipv4 : false;
        }

        $bin = @inet_pton($ip);

        if ($bin === false || strlen($bin) !== 16) {
            return false;
        }

        $zeros = str_repeat("\x00", 10);
        $isMapped = false;

        if (
            strncmp($bin, $zeros . "\xFF\xFF", 12) === 0 || 
            strncmp($bin, $zeros . "\x00\x00", 12) === 0
        ) {
            $isMapped = true;
            $bin = substr($bin, 12);
        }

        $ipv4 = @inet_ntop($bin);

        if ($ipv4 === false && ($data = unpack('N', $isMapped ? $bin : substr($bin, 12, 4))) !== false) {
            $ipv4 = long2ip($data[1]);
        }

        return ($ipv4 !== false && self::isValid($ipv4, 4)) ? $ipv4 : false;
    }

    /**
     * Convert an IPv4 address to its IPv6-mapped (or compatible) representation.
     *
     * - If the input is already a valid IPv6 address, it is returned as-is.
     * - If the input is a valid IPv4 address, it will be mapped to IPv6 as "::ffff:a.b.c.d".
     * - Returns false for invalid input.
     *
     * @param string|null $ip The IPv4 address to convert. If null, uses self::get().
     * @param bool $compatible Whether to return an IPv4-compatible (::a.b.c.d) 
     *                         instead of mapped (::ffff:a.b.c.d).
     *
     * @return string|false Returns the IPv6 string (or binary if $binary = true), or false if invalid.
     *
     * @example - Examples:
     * ```php
     * IP::toIpv6('127.0.0.1')          // "::ffff:127.0.0.1"
     * IP::toIpv6('192.168.0.1')        // "::ffff:192.168.0.1"
     * IP::toIpv6('::1')                // "::1"
     * IP::toIpv6('127.0.0.1', true) // "::127.0.0.1"
     * ```
     */
    public static function toIpv6(?string $ip = null, bool $compatible = false): string|bool
    {
        $ip ??= self::get();

        if (self::isValid($ip, 6)) {
            return $ip;
        }

        if (!self::isValid($ip, 4)) {
            return false;
        }

        return $compatible ? '::' . $ip : '::ffff:' . $ip;
    }

    /**
     * Convert an IP address to a specific IP version or automatically flip to the other version.
     * 
     * Converts the given IP address to either IPv4 or IPv6 format, 
     * depending on the specified version. If an IP is provided and no version was provided, 
     * it flips the original IP to other version.
     * 
     * @param string|null $ip The IP address to convert. If null, uses the server's IP.
     * @param int|null $version The target IP version: 4 for IPv4, 6 for IPv6. If `null`, flip IPv(6<>4).
     * 
     * @return string|bool Returns the converted IP address on success, or false if conversion fails.
     * 
     * @example - Examples:
     * ```php
     * IP::toVersion('2001:db8::1', 4); // Returns '::ffff:192.0.2.33' (if mappable)
     * IP::toVersion('192.0.2.33', 6);  // Returns '::ffff:192.0.2.33'
     * IP::toVersion('192.0.2.33');     // Returns '::ffff:192.0.2.33' (v6)
     * ```
     * > **Note:**
     * > This method will always return a mapped IPV4, when converting IPV4 to IPV6.
     * > To get IPv4-compatible use `IP::toIpv6()` instead.
     */
    public static function toVersion(?string $ip = null, ?int $version = null): string|bool
    {
        if ($ip !== null && $version === null) {
            if (self::isValid($ip, 4)) {
                $version = 6;
            }elseif (self::isValid($ip, 6)) {
                $version = 4;
            }else{
                return false;
            }
        }

        $ip ??= self::get();
        return match ($version) {
            4 => self::toIpv4($ip),
            6 => self::toIpv6($ip),
            default => $ip,
        };
    }

    /**
     * Expand an IP address (IPv4 or IPv6) into its full IPv6-style representation.
     * 
     * Converts:
     * - Compressed IPv6 (e.g. `2001:db8::1`) into full 8-block form  
     *   → `2001:0db8:0000:0000:0000:0000:0000:0001`
     * - IPv4 (e.g. `127.0.0.1`) into its IPv4-mapped IPv6 equivalent  
     *   → `0000:0000:0000:0000:0000:ffff:7f00:0001`
     * - IPv4-mapped IPv6 (e.g. `::ffff:127.0.0.1`) expands correctly as well.
     * 
     * @param string $ip The IPv4 or IPv6 address to expand.
     * 
     * @return string|false Return the fully expanded IPv6-style address, 
     *                      or false if invalid or malformed addresses.
     * 
     * @example - Examples:
     * ```php
     * IP::expand('2001:db8::ff00:42:8329');
     * // '2001:0db8:0000:0000:0000:ff00:0042:8329'
     * 
     * IP::expand('127.0.0.1');
     * // '0000:0000:0000:0000:0000:ffff:7f00:0001'
     * 
     * IP::expand('::1');
     * // '0000:0000:0000:0000:0000:0000:0000:0001'
     * ```
     */
    public static function expand(string $ip): string|false
    {
        if (!self::isValid($ip)) {
            return false;
        }

        if (str_starts_with($ip, '::ffff:')) {
            $ipv4 = substr($ip, 7);

            if (!self::isValid($ipv4, 4)) {
                return false;
            }

            $bin = str_repeat("\0", 10) 
                . "\xff\xff" 
                . pack('N', ip2long($ipv4));
        }elseif (self::isValid($ip, 4)) {
            $bin = str_repeat("\x00", 10) 
                . "\xff\xff" 
                . pack('N', ip2long($ip));
        } else {
            $bin = @inet_pton($ip);
            if ($bin === false) {
                return false;
            }

            if (strlen($bin) === 4) {
                $bin = str_repeat("\x00", 10) 
                    . "\xff\xff" 
                    . $bin;
            }elseif (strlen($bin) === 16 && substr($bin, 0, 12) === str_repeat("\x00", 12)) {
                $bin = str_repeat("\x00", 10) 
                    . "\xff\xff" 
                    . substr($bin, 12);
            }
        }

        return implode(':', array_map(
            fn($p) => sprintf('%04x', $p), 
            unpack('n*', $bin)
        ));
    }

    /**
     * Convert an IP address (IPv4 or IPv6) to its numeric (decimal) representation.
     *
     * For IPv4, this returns a standard unsigned 32-bit decimal number.
     * For IPv6, this returns a large decimal number using BCMath precision.
     *
     * @param string|null $ip The IP address to convert. If null, the current IP is used.
     *
     * @return string|false Returns the numeric string representation, or false on invalid input or failure.
     * @throws RuntimeException If BCMath extension is not available.
     *
     * @example - Examples:
     * ```php
     * IP::toNumeric('127.0.0.1'); // "2130706433"
     * IP::toNumeric('::1'); // "1"
     * IP::toNumeric('2001:db8::1'); // "42540766411282592856903984951653826561"
     * IP::toNumeric('invalid-ip'); // false
     * ```
     * 
     * @see IP::toBinary() - For a binary string representation.
     * @see IP::toHex() - For a hexadecimal string representation.
     * @see IP::toAddress() - To convert back to a human-readable IP string.
     */
    public static function toNumeric(?string $ip = null): string|bool
    {
        $ip ??= self::get();

        if (!self::isValid($ip)) {
            return false;
        }

        if (str_starts_with($ip, '::ffff:')) {
            $ip = substr($ip, 7);
        }

        if (self::isValid($ip, 4)) {
            return sprintf('%u', ip2long($ip));
        }

        $packed = @inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        if (function_exists('gmp_init')) {
            return gmp_strval(gmp_init(bin2hex($packed), 16));
        }

        if (function_exists('bcadd')) {
            $hex = bin2hex($packed);
            $decimal = '0';

            for ($i = 0, $len = strlen($hex); $i < $len; $i++) {
                $decimal = bcadd(
                    bcmul($decimal, '16'),
                    (string) hexdec($hex[$i])
                );
            }

            return $decimal;
        }

        return self::hexToDecimal(bin2hex($packed));
    }

    /**
     * Convert an IPv4 or IPv6 address to its hexadecimal representation.
     *
     * Produces a consistent, reversible hex format using `inet_pton()`.
     * IPv4 returns 8 hex chars, IPv6 returns 32 hex chars, both prefixed with `0x`.
     *
     * This method is intended for readable or storable representations of IPs
     * (e.g., in databases or configuration files).
     *
     * @param string|null $ip The IP address to convert. If null, the current client IP is used.
     * @param bool $prefix Whether to include prefix `0x`, (default: true).
     *
     * @return string|false Returns the IP address in hexadecimal format (prefixed with `0x`),
     *                      or false if the input is invalid.
     *
     * @example - Examples:
     * ```php
     * IP::toHex('192.168.1.1');        // "0xc0a80101"
     * IP::toHex('2001:db8::1');        // "0x20010db8000000000000000000000001"
     * IP::toHex('::ffff:192.168.1.1'); // "0xc0a80101"
     * IP::toHex('2001:db8::1', false); // "20010db8000000000000000000000001" (no-prefix)
     * ```
     * 
     * @see IP::toBinary() - For a binary string representation.
     * @see IP::toNumeric() - For a numeric string representation.
     * @see IP::toAddress() - To convert back to a human-readable IP string.
     */
    public static function toHex(?string $ip = null, bool $prefix = true): string|bool
    {
        return self::toBinOrHex($ip, $prefix, false);
    }

    /**
     * Convert an IP address to its binary representation.
     *
     * IPv4 addresses are converted to IPv4-mapped IPv6 (::ffff:IPv4) and padded
     * to 16 bytes to provide a consistent binary format for storage or comparison.
     * IPv6 addresses are returned in standard network order as produced by `inet_pton()`.
     *
     * This is useful for storing IPs in binary fields, hashing, or converting to
     * a hexadecimal string for human-readable or database-safe formats.
     *
     * @param string|null $ip The IP address to convert. If null, uses the current IP.
     *
     * @return string|false Returns the (4/16) byte binary string, or false if the IP is invalid.
     *
     * @example - Examples:
     * ```php
     * IP::toBinary('127.0.0.1');
     * // Returns: "\0\0\0\0\0\0\0\0\0\0\xff\xff\x7f\x00\x00\x01"
     *
     * IP::toBinary('::1');
     * // Returns: "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\x01"
     *
     * IP::toBinary('::ffff:192.168.1.1');
     * // Returns: "\0\0\0\0\0\0\0\0\0\0\xff\xff\xc0\xa8\x01\x01"
     * ```
     *
     * @see IP::toHex() - For a hexadecimal string representation.
     * @see IP::toNumeric() - For a numeric string representation.
     * @see IP::toAddress() - To convert back to a human-readable IP string.
     */
    public static function toBinary(?string $ip = null): string|false
    {
        return self::toBinOrHex($ip, false, true);
    }

    /**
     * Convert a numeric, hexadecimal, or binary IP back to a readable IPv4 or IPv6 address.
     *
     * Supports:
     *  - Decimal IPv4 (e.g. "2130706433")
     *  - Hexadecimal with optional "0x" prefix (e.g. "0x20010db8...")
     *  - Binary input (e.g. output from inet_pton())
     *
     * @param string|int|null $data The IPv4 numeric or IPv6 hex/binary representation to convert.
     * @param int|null $version The IP version to enforce: `4` for IPv4, `6` for IPv6, or null to auto-detect.
     *
     * @return string|false Returns the converted IP address, or false on invalid input.
     *
     * @example - Examples:
     * ```php
     * IP::toAddress(2130706433); // "127.0.0.1"
     * IP::toAddress('0x20010db8000000000000000000000001'); // "2001:db8::1"
     * IP::toAddress('42540766411282592856903984951653826561'); // "2001:db8::1"
     * IP::toAddress(inet_pton('2001:db8::ff00:42:8329')); // "2001:db8::ff00:42:8329"
     * ```
     */
    public static function toAddress(string|int|null $data = null, ?int $version = null): string|bool
    {
        if ($data === '') {
            return false;
        }

        if($data === null){
            return self::toVersion(version: $version);
        }

        if (is_numeric($data) && (int) $data >= 0 && (int) $data <= 0xFFFFFFFF) {
            return self::toVersion(long2ip((int) $data), $version);
        }

        $bin = false;

        if(self::isHex($data, 32)){
            $hex = preg_replace('/^0x/i', '', (string) $data);
            $bin = @hex2bin(str_pad($hex, 32, '0', STR_PAD_LEFT));
        }else{
            $data = (string) $data;
            $length = strlen($data);

            if (ctype_digit($data) && $length > 10) {
                $decimal = $data;
                $hex = '';
                while (bccomp($decimal, '0') > 0) {
                    $remainder = bcmod($decimal, '16');
                    $decimal = bcdiv($decimal, '16', 0);
                    $hex = dechex((int)$remainder) . $hex;
                }
                $hex = str_pad($hex, 32, '0', STR_PAD_LEFT);
                $bin = hex2bin($hex);
            }elseif ($length === 4 || $length === 16) {
                $bin = $data;
            }
        }

        if ($bin === false) {
            return false;
        }

        $ip = @inet_ntop($bin) ?: self::fromBinary($data);

        if ($ip === false || $version === null) {
            return $ip;
        }

        return self::toVersion($ip, $version);
    }

    /**
     * Check if a value is a valid hexadecimal representation.
     *
     * Supports optional "0x" prefix and an optional maximum length limit.
     *
     * @param mixed $value The value to check.
     * @param int|null $maxLength Optional maximum length (number of hex digits, excluding "0x").
     *
     * @return bool Returns true if the value is a valid hexadecimal string, false otherwise.
     * @internal
     * 
     * @example - Examples:
     * ```php
     * IP::isHex('0xFF');       // true
     * IP::isHex('1a2b');       // true
     * IP::isHex('1a2b', 2);    // false (too long)
     * IP::isHex('xyz');        // false
     * ```
     */
    public static function isHex(mixed $value, ?int $maxLength = null): bool
    {
        if ($value === '' || !is_scalar($value)) {
            return false;
        }

        $value = (string) $value;
        $pattern = ($maxLength !== null && $maxLength > 0)
            ? sprintf('/^(?:0x)?[0-9a-fA-F]{1,%d}$/', $maxLength)
            : '/^(?:0x)?[0-9a-fA-F]+$/';

        return (bool) preg_match($pattern, $value);
    }

    /**
     * Initializes API configuration.
     *
     * @return void
     */
    private static function newIpConfig(): void
    {
        if(!self::$config instanceof IPConfig){
            self::$config = new IPConfig();
        }
    }

    /**
     * Collect all valid public IP addresses from the request.
     *
     * Checks the configured IP headers, validates each address, and removes
     * duplicate addresses.
     *
     * @return array<int,string> Returns all unique valid public IP addresses.
     */
    private static function collect(): array
    {
        if (self::$addresses !== null) {
            return self::$addresses;
        }

        if (Runtime::isCommand()) {
            return self::$addresses = ['0.0.0.0'];
        }

        self::$addresses = [];

        foreach (self::$headers as $header) {
            $value = $_SERVER[$header] ?? (getenv($header) ?: false);

            if (!$value) {
                continue;
            }

            foreach (explode(',', $value) as $ip) {
                $ip = trim($ip);

                if (
                    $ip !== ''
                    && filter_var(
                        $ip,
                        FILTER_VALIDATE_IP,
                        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
                    )
                    && !in_array($ip, self::$addresses, true)
                ) {
                    self::$addresses[] = $ip;
                }
            }
        }

        return self::$addresses;
    }

    /**
     * Convert a binary representation of an IP address to its original IP address.
     *
     * @param string $data The binary representation of the IP address.
     *
     * @return string|false Returns the original IP address as a string, or false if the conversion fails.
     */
    private static function fromBinary(string $data): string|bool
    {
        $length = strlen($data);
        $bin = false;

        if ($length === 4 || $length === 16) {
            // Handle IPv4 case (when padding makes it longer)
            // Extract last 4 bytes for IPv4
            $bin = unpack('N', ($length === 16) ? substr($data, -4) : $data);
        }

        return ($bin === false) 
            ? @inet_ntop($data)
            : (@long2ip((int) $bin[1]) ?: @inet_ntop($data));
    }

    /**
     * Return error information.
     *
     * @param string $message error message.
     * @param int $status Error status code.
     *
     * @return array{
     *      success: bool,
     *      error: array{
     *          status: int,
     *          message: string
     *      }
     * } Return error information.
     */
    private static function error(string $message, int $status = 404): array
    {
        return [
            'success' => false,
            'error' => [
                'status' => $status,
                'message' => self::$errors[$message] ?? $message
            ],
        ];
    }

    /**
     * Convert an IP address to a 16-byte binary or hexadecimal representation.
     * 
     * IPv4 addresses are converted to IPv4-mapped IPv6 (::ffff:IPv4) to maintain a
     * consistent 16-byte representation.
     * 
     * @param string|null $ip The IP to convert. Uses current IP if null.
     * @param bool $prefix If false and returning hex, no "0x" prefix is added.
     * @param bool $binary If true, return raw 16-byte binary; otherwise return hex string.
     * 
     * @return string|false Binary or hex string, or false if invalid IP.
     */
    private static function toBinOrHex(
        ?string $ip = null, 
        bool $prefix = true,
        bool $binary = false
    ): string|bool
    {
        $ip ??= self::get();

        if (!self::isValid($ip)) {
            return false;
        }

        if (self::isValid($ip, 4)) {
            $long = @ip2long($ip);

            if ($long === false) {
                return false;
            }

            $bin = str_repeat("\x00", 10) . "\xff\xff" . pack('N', $long);
        }else{
            $bin = @inet_pton($ip);

            if ($bin === false) {
                return false;
            }

            if (strlen($bin) === 4) {
                $bin = str_repeat("\0", 10) . "\xff\xff" . $bin;
            }
        }

        if (strlen($bin) > 16) {
           return false;
        }

        return $binary ? $bin : ($prefix ? '0x' . bin2hex($bin) : bin2hex($bin));
    }

    /**
     * Convert a hexadecimal number to its decimal representation.
     *
     * Uses string arithmetic to support values larger than PHP's integer range.
     *
     * @param string $hex The hexadecimal number to convert.
     *
     * @return string Returns the decimal representation of the hexadecimal number.
     */
    private static function hexToDecimal(string $hex): string
    {
        $decimal = '0';

        for ($i = 0, $length = strlen($hex); $i < $length; $i++) {
            $digit = hexdec($hex[$i]);

            $carry = $digit;
            $result = '';

            for ($j = strlen($decimal) - 1; $j >= 0; $j--) {
                $value = ((int) $decimal[$j] * 16) + $carry;

                $result = ($value % 10) . $result;
                $carry = intdiv($value, 10);
            }

            while ($carry > 0) {
                $result = ($carry % 10) . $result;
                $carry = intdiv($carry, 10);
            }

            $decimal = ltrim($result, '0') ?: '0';
        }

        return $decimal;
    }

    /**
     * Compare two IPv6 addresses within a subnet.
     *
     * @param string $ip The IP address to check.
     * @param string $subnet The subnet base address.
     * @param int $mask The prefix length.
     *
     * @return bool True if $ip falls within $subnet/$mask, false otherwise.
     */
    private static function matchIpv6Subnet(string $ip, string $subnet, int $mask): bool
    {
        $ipBin = inet_pton($ip);
        $subnetBin = inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false) {
            return false;
        }

        $bytes = intdiv($mask, 8);
        $bits = $mask % 8;

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }

        if ($bits === 0) {
            return true;
        }

        $maskByte = ~((1 << (8 - $bits)) - 1) & 0xFF;
        return (ord($ipBin[$bytes]) & $maskByte) === (ord($subnetBin[$bytes]) & $maskByte);
    }

    /**
     * Function to fetch and cache the Tor exit node list.
     * 
     * @param int $expiration Cache expiration time in seconds.
     * 
     * @return string|bool Return fetched exit node list, otherwise false.
     * @throws FileException Throws if error occurs or unable to read or write to directory.
     */
    private static function fetchTorNodeList(int $expiration): string|bool
    {
        self::$torExitPath ??= self::getTorNodesFileCache();

        if(!self::$torExitPath){
            throw new FileException(sprintf(
                'Unable to read or write to tor exit directory: %s.', 
                self::$torExitPath
            ));
        }

        if (is_file(self::$torExitPath) && (time() - filemtime(self::$torExitPath) < $expiration)) {
            return Filesystem::contents(self::$torExitPath);
        }

        $result = Filesystem::contents(self::$torExitNodeListUrl);

        if($result === false){
           return false;
        }

        return Filesystem::write(self::$torExitPath, $result);
    }

    /**
     * Get file cache.
     * 
     * @return string Return storage path.
     */
    private static function getTorNodesFileCache(): ?string 
    {
        $path = Luminova::root('/writeable/caches/tor/');
        
        if(!make_dir($path)){
            return null;
        }

        return "{$path}torbulkexitlist.txt";
    }

    /**
     * Get the IP address api provider request endpoint and options.
     *
     * @param string $ip The client IP address making the request.
     *
     * @return array<int,mixed> Return request endpoint and options.
     */
    private static function getProvider(string $ip): array 
    {
        $url = 'https://';

        if (self::$config->apiProvider === 'ipapi') {
            $url .= "ipapi.co/{$ip}/json/";
            $url .= (self::$config->apiKey === '') ? '' : '?key=' . self::$config->apiKey;
            return [$url, []];
        }
    
        if (self::$config->apiProvider === 'iphub') {
            $url .= self::$config->ipHubVersion . ".api.iphub.info/ip/{$ip}";
            $options = (self::$config->apiKey === '')
                ? [] 
                : ['headers' => ['X-Key' => self::$config->apiKey]];
            return [$url, $options];
        }

        return [null, []];
    }
}