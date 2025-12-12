<?php
declare(strict_types=1);
/**
 * Luminova Framework Redis-backed cache driver.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Cache;

use \Redis;
use \Throwable;
use \App\Kernel;
use \DateInterval;
use \DateTimeInterface;
use Luminova\Config\Env;
use Luminova\Base\AbstractCache;
use Luminova\Exceptions\CacheException;
use Luminova\Exceptions\RuntimeException;

/**
 * @see https://luminova.ng/docs/0.0.0/caching/redis-cache
 */
final class RedisCache extends AbstractCache
{
    /**
     * Singleton instance returned by `getInstance()`.
     *
     * @var self|null $instance
     */
    private static ?self $instance = null;

    /**
     * Active Redis connection instances keyed by persistent ID.
     *
     * @var array<string,Redis> $instances
     */
    private static array $instances = [];

    /**
     * Default connection parameters resolved from environment variables.
     *
     * @var array<string,mixed>|null $default
     */
    private static ?array $default = null;

    /**
     * Ordered list of cache keys queued for deferred iteration.
     *
     * @var string[] $iterator
     */
    private array $iterator = [];

    /**
     * Current cursor position within `$iterator`.
     *
     * @var int $position
     */
    private int $position = 0;

    /**
     * Initialize the Redis cache driver.
     *
     * Reads connection parameters from environment variables. If `$storage` is provided,
     * `setStorage()` is called immediately.
     *
     * Environment variables consumed:
     * - `redis.host`          (default: `127.0.0.1`)
     * - `redis.port`          (default: `6379`)
     * - `redis.database`      (default: `0`)
     * - `redis.password`      (default: none)
     * - `redis.timeout`       (default: `0.0` — blocking)
     * - `redis.key.prefix`    (default: none)
     * - `redis.persistent.id` (default: `'default'`)
     *
     * @param string|null $storage      Cache storage name. When null, call `setStorage()` before
     *                                  any cache operation (default: null).
     * @param string|null $persistentId Persistent connection identifier for connection pooling.
     *                                  Falls back to the `redis.persistent.id` env variable,
     *                                  then `'default'` (default: null).
     *
     * @throws CacheException If the PHP Redis extension (`ext-redis`) is not loaded.
     */
    public function __construct(?string $storage = null, ?string $persistentId = null)
    {
        if (!extension_loaded('redis')) {
            throw new CacheException(
                'The PHP Redis extension is not loaded. Install or enable ext-redis.'
            );
        }

        parent::__construct();

        self::$default ??= [
            'host'       => (string)  Env::get('redis.host',     '127.0.0.1'),
            'port'       => (int)     Env::get('redis.port',     6379),
            'database'   => (int)     Env::get('redis.database', 0),
            'password'   => Env::get('redis.password',  null),
            'timeout'    => (float)   Env::get('redis.timeout',  0.0),
            'prefix'     => Env::get('redis.key.prefix', null),
        ];

        $persistentId = $persistentId 
            ?? Env::get('redis.persistent.id')
            ?? Env::get('system.cache.persistent.id');

        if($persistentId){
            $this->setPersistentId($persistentId);
        }

        if ($storage) {
            $this->setStorage($storage);
        }
    }

    /**
     * Get the singleton instance of this driver.
     *
     * @param string|null $storage Cache storage name (default: null).
     * @param string|null $persistentId Persistent connection identifier (default: null).
     *
     * @return self Returns the singleton instance.
     *
     * @throws CacheException If initialization fails.
     */
    public static function getInstance(
        ?string $storage = null,
        ?string $persistentId = null
    ): self 
    {
        if (self::$instance === null) {
            self::$instance = new self($storage, $persistentId);
        }

        return self::$instance;
    }

    /**
     * {@inheritdoc}
     */
    public function getConn(): ?Redis
    {
        return self::$instances[$this->persistentId] ?? null;
    }

    /**
     * {@inheritdoc}
     * 
     * Establish a connection to the configured Redis server. 
     * Uses pconnect() when a non-empty persistent-ID is supplied 
     * so that the underlying 
     * 
     * TCP socket survives across PHP-FPM request boundaries, 
     * mirroring Memcached's persistent-connection semantics.
     */
    public function connect(): bool
    {
        $this->conn = $this->getConn();

        if ($this->conn instanceof Redis) {
            return true;
        }

        try {
            $this->conn = Kernel::create(true)
                ->getRedis($this->persistentId);

            if(!$this->conn instanceof Redis){
                throw new RuntimeException(
                    'Redis not found or extension is not available.'
                );
            }

            if($this->serializer !== self::SERIALIZER_NONE){
                $this->conn->setOption(Redis::OPT_SERIALIZER, Redis::SERIALIZER_NONE);
            }

            self::$instances[$this->persistentId] = $this->conn;
            $this->isConnected = true;

            return true;
        } catch (Throwable $e) {
            $this->errorHandler($e, 'connect');
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function ping(): ?string
    {
        if (!$this->isConn()) {
            return null;
        }

        try {
            $result = $this->conn->ping();
            return ($result === true || in_array($result, ['PONG', '+PONG'], true))
                ? 'PONG'
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * {@inheritdoc}
     * 
     * pconnect() connections cannot truly be closed from userland in
     * php-fpm (the socket is managed by the SAPI), but we remove the
     * reference from the pool so the next connect() call will re-initialize
     * options and authentication on the reused socket.
     */
    public function disconnect(): bool
    {
        if ($this->isConn()) {
            try {
                $this->conn->close();
            } catch (Throwable) {}
        }

        unset(self::$instances[$this->persistentId]);
        $this->conn = null;
        $this->isConnected = false;

        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function scan(string $pattern, callable $onEachKey): int 
    {
        return $this->forEach(
            pattern: $pattern, 
            onEachKey: $onEachKey
        );
    }

    /**
     * {@inheritDoc}
     */
    public function getKeys(?string $pattern = null): array
    {
        $pattern ??= '*';
        $pattern = trim($pattern);

        if ($pattern === '' || !$this->isConn()) {
            return [];
        }

        $keys = $this->conn->keys($this->toKey($pattern));

        if($keys === false || $keys === []){
            return [];
        }

        $normalized = [];

        foreach ($keys as $key) {
            if($key === '' || $key === null){
                continue;
            }

            $normalized[] = $this->toUserKey($key);
        }

        return $normalized;
    }

    /**
     * {@inheritdoc}
     *
     * > **Note:** 
     * > `$withCas` is accepted for API compatibility but ignored
     * > Redis does not expose CAS tokens through its native GET family of commands.
     */
    public function getDelayed(
        array $keys,
        bool $withCas = false,
        ?callable $onItem = null
    ): bool
    {
        $this->reset();

        if ($keys === [] || !$this->isConn()) {
            return false;
        }

        $this->assertStorageAndKey($keys);

        $keys = $this->toKeys($keys);

        if ($onItem === null) {
            $exists = $this->conn->exists($keys);

            if ($exists <= 0) {
                return false;
            }

            $this->iterator = $keys;
            $this->isResult = true;
            return true;
        }

        $ratePerSecond = 100;
        $start = microtime(true);
        $results = 0;

        foreach ($keys as $i => $key) {
            try {
                $value = $this->conn->get($key);

                if ($value === false || $value === null) {
                    continue;
                }

                $this->onItem([
                    'key'   => $key,
                    'value' => $value,
                ], $onItem);

            } catch (Throwable) {
                continue;
            }

            $results++;

            $expected = ($i + 1) / $ratePerSecond;
            $remaining = $expected - (microtime(true) - $start);

            uwait($remaining, 3);
        }

        $this->isResult = $results > 0;
        return $this->isResult;
    }

    /**
     * {@inheritdoc}
     */
    public function fetchNext(): ?array
    {
        if (!$this->isResult || !$this->isConn()) {
            return null;
        }

        if (!isset($this->iterator[$this->position])) {
            $this->reset();
            return null;
        }

        $key = $this->iterator[$this->position];
        $this->position++;

        $result = $this->conn->get($key);

        if ($result === false || $result === null) {
            return null;
        }

        return $this->onItem([
            'key'   => $key,
            'value' => $result,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function fetchResult(): array
    {
        if ($this->iterator === [] || !$this->isResult || !$this->isConn()) {
            $this->reset();
            return [];
        }

        $items = $this->conn->mGet($this->iterator);

        if ($items === false || $items === null) {
            $this->reset();
            return [];
        }

        $results = [];

        foreach ($this->iterator as $i => $key) {
            $value = $items[$i] ?? null;

            if ($value === null) {
                continue;
            }

            $results[] = $this->onItem([
                'key'   => $key,
                'value' => $value,
            ]);
        }

        $this->reset();

        return $results;
    }

    /**
     * {@inheritdoc}
     */
    public function getItem(string $key, bool $withMetadata = false): mixed
    {
        $this->assertStorageAndKey($key);
        $key = $this->toKey($key);

        $this->load($key, false);

        $item = $this->items[$key] ?? [];

        if (!$item || $this->hasExpired($key)) {
            return $withMetadata 
                ? $this->createEmptyCacheItem($item)
                : null;
        }

        if (($item[self::DECODED] ?? false) === false) {
            try{
                $this->items[$key][self::DATA] = $this->decode(
                    $item[self::DATA],
                    (int)  ($item[self::SERIALIZER] ?? self::SERIALIZER_NONE),
                    (bool) ($item[self::IGBINARY] ?? false),
                    (bool) ($item[self::BASE64] ?? false)
                );
                $this->items[$key][self::DECODED] = true;
            } catch(Throwable $e){
                $this->deleteItem($key, true);
                $this->errorHandler($e, 'getItem');

                return $withMetadata 
                    ? $this->createEmptyCacheItem([])
                    : null;
            }
        }

        return $withMetadata
            ? $this->toMetadata($this->items[$key] ?? [])
            : ($this->items[$key][self::DATA] ?? null);
    }

    /**
     * {@inheritdoc}
     */
    public function getItems(array $keys, bool $withMetadata = false): array 
    {
        $this->assertStorageAndKey($keys);
        $keys = $this->toKeys($keys);

        return $this->decodes(
            array_combine($keys, $this->conn->mGet($keys)),
            function(string $key): void {
                if($this->conn->del($key) > 0){
                    unset($this->items[$key]);
                }
            },
            $withMetadata
        );
    }

    /**
     * {@inheritdoc}
     */
    public function setItem(
        string $key,
        mixed $content,
        DateTimeInterface|int|null $expiration = 0,
        DateInterval|int|null $expireAfter = null,
        bool $lock = false
    ): bool 
    {
        $expiration ??= $this->expiration; 
        $expireAfter ??= $this->expireAfter;

        return $this->write(
            $key,
            $content,
            $expiration,
            $expireAfter,
            $lock,
            false
        );
    }

    /**
     * {@inheritdoc}
     */
    public function setItems(
        array $items,
        DateTimeInterface|int|null $expiration = 0, 
        DateInterval|int|null $expireAfter = null, 
        bool $lock = false
    ): int 
    {
        if($items === []){
            return 0;
        }

        if ($this->isConnectionError()) {
            return 0;
        }

        $expiration ??= $this->expiration; 
        $expireAfter ??= $this->expireAfter;
        
        $committed = 0;
        $ttl = null;

        foreach($items as $key => $item){

            if(!$key || !$item){
                continue;
            }

            try{
                $this->assertStorageAndKey($key);

                $payload = $this->onSetItem(
                    $item,
                    $expiration,
                    $expireAfter,
                    $lock,
                    false
                );

                if ($payload === null) {
                    continue;
                }

                $data = $this->toJsonString($payload);

                if($data === null){
                    continue;
                }

                $key = $this->toKey($key);
                $ttl = (int) ($payload[self::TTL] ?? 0);

                $result = ($ttl > 0) 
                    ? $this->conn->setex($key, $ttl, $data) 
                    : $this->conn->set($key, $data);

                if($result !== false){
                    $this->items[$key] = $payload;
                    $committed++;
                }
            } catch(Throwable){
                continue;
            }
        }

        return $committed;
    }

    /**
     * {@inheritdoc}
     */
    public function exists(string|array $keys): int 
    {
        if ($keys === '' || $keys === [] || !$this->storage || !$this->isConn()) {
            return 0;
        }

        if(is_string($keys)){
            $keys = [trim($keys)];
        }

        return (int) $this->conn->exists($this->toKeys($keys));
    }

    /**
     * {@inheritdoc}
     */
    public function hasItem(string $key): bool
    {
        if (!$key || !$this->storage || !$this->isConn()) {
            return false;
        }

        $key = $this->toKey($key);

        if (isset($this->items[$key])) {
            return true;
        }

        try {
            return (bool) $this->conn->exists($key);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function isLocked(string $key): bool
    {
        $key = $this->toKey($key);

        if (!$this->hasItem($key)) {
            return false;
        }

        if (!$this->reload($key, false)) {
            return false;
        }

        return (bool) ($this->items[$key][self::LOCK] ?? false);
    }

    /**
     * {@inheritdoc}
     */
    public function hasExpired(string $key): bool
    {
        $key = $this->toKey($key);

        if (!$this->hasItem($key)) {
            return true;
        }

        if (!$this->reload($key, false)) {
            return true;
        }
        
        return $this->isExpired($this->items[$key] ?? null);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteItem(string $key, bool $gcExpiredLocks = false): bool
    {
        $key = $this->toKey($key);

        if (!$this->hasItem($key)) {
            return true;
        }

        if (!$gcExpiredLocks && $this->isLocked($key)) {
            return false;
        }

        try {
            $deleted = (int) $this->conn->del($key);

            if ($deleted > 0) {
                unset($this->items[$key]);
                return true;
            }
        } catch (Throwable $e) {
            $this->errorHandler($e, 'deleteItem');
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function deleteItems(iterable $keys, bool $gcExpiredLocks = false): bool
    {
        $deletedCount = 0;

        foreach ($keys as $key) {
            if ($key === '') {
                continue;
            }

            if ($this->deleteItem($key, $gcExpiredLocks)) {
                $deletedCount++;
            }
        }

        return $deletedCount > 0;
    }

    /**
     * {@inheritdoc}
     *
     * Flushes the entire Redis database selected for this connection.
     * Use a dedicated Redis database index (env: redis.database) to
     * prevent accidental deletion of unrelated keys.
     */
    public function flush(): bool
    {
        if (!$this->isConn()) {
            return false;
        }

        try {
            $result = $this->conn->flushDb();

            if ($result) {
                $this->clearPreloadItems();
                return true;
            }
        } catch (Throwable $e) {
            $this->errorHandler($e, 'flush');
        }

        return false;
    }

    /**
     * {@inheritdoc}
     *
     * Removes all keys belonging to the current storage context by scanning
     * for the storage-prefixed pattern and deleting them in batches.
     * Uses SCAN (cursor-based, O(1) per iteration) to avoid blocking Redis.
     */
    public function clear(): bool
    {
        if (!$this->storage || !$this->isConn()) {
            return false;
        }

        try {
            $pattern = $this->toKey('*');
            $deleted = $this->scanAndDelete($pattern);

            if ($deleted >= 0) {
                $this->clearPreloadItems();
                return true;
            }
        } catch (Throwable $e) {
            $this->errorHandler($e, 'clear');
        }

        return false;
    }

    /**
     * {@inheritdoc}
     *
     * Deletes specific keys from an arbitrary storage namespace without
     * altering the current instance's storage context.
     */
    public function delete(array $keys, ?string $storage = null): bool
    {
        if($keys === [] || !$this->isConn()){
            return false;
        }

        $isCurrentStorage = true;

        if($storage === null){
            $storage = $this->storage;
        }else{
            if(!$storage){
                return false;
            }

            $isCurrentStorage = false;
            $storage = self::hashStorage($storage);
        }

        $keys = $this->toKeys($keys, $storage);

        try {
            $deleted = (int) $this->conn->del(...$keys);

            if($deleted === 0){
                return false;
            }

            if($isCurrentStorage){
                if($deleted === count($keys)){
                    $this->items = [];
                    return true;
                }

                foreach($keys as $key){
                    if(!$this->conn->exists($key)){
                        unset($this->items[$key]);
                    }
                }
            }

            return true;
        } catch (Throwable $e) {
            $this->errorHandler($e, 'delete');
        }

        return false;
    }

    /**
     * {@inheritdoc}
     *
     * Iterates over locally cached items (loaded during the current request)
     * and deletes those that have expired, optionally honouring the lock flag.
     * Redis's native TTL handles expiration for keys not held in the local
     * pool, so this primarily serves to keep in-process state in sync.
     */
    protected function deleteIfExpired(): int
    {
        if (!$this->storage || !$this->isConn()) {
            return 0;
        }

        $counter = 0;

        foreach ($this->items as $key => $value) {
            $key = $this->toKey($key);

            try {
                if(!$this->hasItem($key) || !$this->isExpired($value)){
                    continue;
                }

                if (!$this->garbageCollectExpiredLocks && (bool) ($value[self::LOCK] ?? false) === true) {
                    continue;
                }

                if ((int) $this->conn->del($key) > 0) {
                    unset($this->items[$key]);
                    $counter++;
                }
            } catch (Throwable) {}
        }

        return $counter;
    }

    /**
     * {@inheritdoc}
     *
     * Reads a single cache entry from Redis into the local item pool.
     * The payload is stored as a JSON string in Redis; we decode it and
     * perform a hash-sum check (same guard used by MemoryCache) to ensure
     * the key belongs to the current storage context.
     *
     * @param string|null $key Cache key to fetch.
     *
     * @return bool True if the key was found and loaded successfully.
     * @throws CacheException On connection error or corrupt payload.
     */
    protected function read(?string $key = null): bool
    {
        if (!$this->storage || $key === null) {
            return false;
        }

        $key = $this->toKey($key);

        if (isset($this->items[$key])) {
            return true;
        }

        if (!$this->isConn()) {
            return false;
        }

        try {
            $raw = $this->conn->get($key);
        } catch (Throwable $e) {
            throw new CacheException(
                sprintf('Redis GET failed for key "%s": %s', $key, $e->getMessage()),
                $e->getCode(),
                $e
            );
        }

        if ($raw === false || $raw === null) {
            return false;
        }

        $payload = json_decode($raw);
        $hash = is_array($payload) ? ($payload[self::HASH] ?? null) : null;

        if ($hash !== $this->storage) {
            $this->conn->del($key);
            return false;
        }

        $payload[self::DECODED] = false;
        $this->items[$key]  = $payload;

        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function commit(int &$commits = 0): bool
    {
        $commits = 0;

        if (!$this->storage || $this->items === []) {
            return false;
        }

        if (!$this->isConn()) {
            return false;
        }

        try {
            foreach ($this->items as $key => $payload) {
        
                $hash = $payload[self::HASH] ?? null;

                if($hash !== $this->storage){
                    continue;
                }

                if(($payload[self::DECODED] ?? false) === true){
                    $payload[self::DECODED] = false;

                    $raw =  $this->encode($payload[self::DATA]);
                    
                    if($raw === false){
                        continue;
                    }

                    $payload[self::DATA] = $raw;
                }

                $raw = $this->toJsonString($payload);

                if($raw === null){
                    continue;
                }

                $key = $this->toKey($key);
                $ttl = (int) ($payload[self::TTL] ?? 0);

                $result = ($ttl > 0) 
                    ? $this->conn->setex($key, $ttl, $raw) 
                    : $this->conn->set($key, $raw);

                if ($result === false) {
                    continue;
                }

                $commits++;
            }

            return $commits > 0;
        } catch (Throwable $e) {
            $this->errorHandler(
                new CacheException(
                    sprintf(
                        'Unable to commit item: %s', 
                        $e->getMessage()
                    ), 
                    $e->getCode(), 
                    $e->getPrevious()
                ), 
                'commit'
            );
        }

        return false;
    }

    /**
     * Use SCAN to iterate all keys matching $pattern and delete them in batches.
     *
     * SCAN is preferred over KEYS because it is non-blocking: each iteration
     * processes a small cursor slice, allowing Redis to serve other clients
     * between slices.
     *
     * @param string $pattern Glob-style Redis key pattern.
     *
     * @return int Total number of keys deleted, or -1 on error.
     */
    private function scanAndDelete(string $pattern): int
    {
        $keys = [];
        $this->forEach(
            $pattern,
            function (string $key) use (&$keys): void {
                $keys[] = $key;
            },
            forUserKey: false
        );

        if($keys === []){
            return 0;
        }

        try {
            return (int) $this->conn->del(...$keys);
        } catch (Throwable) {
            return -1;
        }
    }

    /**
     * Iterate items and execute callback.
     *
     * @param string $pattern
     * @param callable $onEachKey
     * @param float|int $delay
     * @param bool $forUserKey
     * 
     * @return int
     */
    private function forEach(
        string $pattern, 
        callable $onEachKey, 
        float|int $delay = 0,
        bool $forUserKey = true
    ): int 
    {
        $pattern = trim($pattern);

        if ($pattern === '' || !$this->isConn()) {
            return 0;
        }

        $this->assertStorageAndKey($pattern);

        $scanner = $this->conn->getOption(Redis::OPT_SCAN);
        $pattern = $this->toKey($pattern);
        $iterator = null;
        $found = 0;

        if(
            $scanner === Redis::SCAN_RETRY 
            || !$this->conn->setOption(Redis::OPT_SCAN, Redis::SCAN_RETRY)
        ){
            $scanner = null;
        }

        try{
            do {
                $keys = $this->conn->scan($iterator, $pattern);

                if ($keys === false || $keys === []) {
                    continue;
                }

                foreach ($keys as $key) {
                    if ($key === '' || $key === null) {
                        continue;
                    }

                    $onEachKey($forUserKey ? $this->toUserKey($key) : $key);
                    $found++;
                }

                uwait($delay);
            } while ($iterator > 0);
        } finally {
            if($scanner !== null){
                $this->conn->setOption(Redis::OPT_SCAN, $scanner);
            }
        }

        return $found;
    }

    /**
     * Reset iterator
     *
     * @return void
     */
    private function reset(): void
    {
        $this->iterator = [];
        $this->position = 0;
        $this->isResult = false;
    }
}