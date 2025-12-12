<?php 
declare(strict_types=1);
/**
 * Luminova Framework Database connection configuration.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Base\Database;

use Luminova\Interface\LazyObjectInterface;

/**
 * @phpstan-type ArrayConfig array{
 *     host: string,
 *     port: int,
 *     database: string,
 *     connection: 'pdo'|'mysqli',
 *     pdo_driver: 'mysql'|'sqlite'|'oci'|'dblib'|'cubrid'|'sqlsrv'|'pgsql',
 *     username: string,
 *     password: string,
 *     charset: string,
 *     version: string,
 *     persistent: bool,
 *     emulate_prepares: bool,
 *     socket: bool,
 *     socket_path: string,
 *     sqlite_path: string,
 *     commands: list<string>
 * }
 *
 * @phpstan-type ArrayConfigs array<string|int, ArrayConfig>
 *
 * @see https://luminova.ng/docs/0.0.0/abstract-classes/base-database-config
 */
abstract class AbstractConfig implements LazyObjectInterface
{
    /**
     * Database connection properties.
     * 
     * @var array<string,mixed> $immutables
     * @internal
     */
    private array $immutables = [
        'port'              => 3306,
        'host'              => 'localhost',
        'connection'        => 'pdo',
        'pdo_driver'        => 'mysql',
        'charset'           => 'utf8mb4',
        'sqlite_path'       => null,
        'production'        => false,
        'username'          => 'root',
        'password'          => '',
        'database'          => '',
        'socket'            => false,
        'socket_path'       => '',
        'persistent'        => false,
        'timeout'           => 0,
        'emulate_prepares'  => true,
        'buffered_query'    => false,
        'commands'          => []
    ];

    /**
     * Whether to fallback to an available backup server if the selected shard is unreachable.
     * 
     * When enabled, the system will attempt to use a backup configuration from `$databaseServers`
     * if the main shard server fails or is offline.
     * 
     * This is useful in distributed environments where high availability is required.
     *
     * @var bool $shardFallbackOnError
     */
    public static bool $shardFallbackOnError = false;

    /**
     * Enable or disable connection-level database sharding.
     *
     * When set to true, the application will attempt to route database connections 
     * based on shard configurations defined by the shard location identifier `getShardServerIdentifier`. 
     * This allows for distributing database load across multiple shard servers 
     * for better scalability and isolation (e.g., multi-tenant or geo-based setups).
     *
     * If false, all connections will be made to the default primary database configuration.
     *
     * @var bool $connectionSharding
     */
    public static bool $connectionSharding = false;

    /**
     * List of database connection servers.
     * 
     * This serves two purposes:
     * - Provides alternative connections for **sharded environments** when a shard is unavailable.
     * - Acts as a **failover mechanism** for non-sharded environments when the main database fails.
     * 
     * Each server should follow the same structure as the primary configuration.
     *
     * @var ArrayConfigs|array<string|int,array<string,mixed>> $databaseServers
     *
     * @example - Example:
     * ```php
     * protected static array $databaseServers = [
     *     'NG' => [
     *         'host' => 'ng.db.example.com',
     *         'port' => 3306,
     *         'database' => 'my_db_ng',
     *         'connection' => 'pdo', 
     *         'pdo_driver' => 'mysql',
     *         'username' => 'user_ng',
     *         'password' => 'secret',
     *         'charset' => 'utf8mb4',
     *         'version' => 'mysql',
     *         'persistent' => true,
     *         'emulate_prepares' => true,
     *         'socket' => false,
     *         'socket_path' => '',
     *         'sqlite_path' => '', // Only used if version is sqlite
     *         'commands' => [
     *              'SET GLOBAL slow_query_log = ON', 
     *              'SET GLOBAL long_query_time = 1', 
     *              'SET GLOBAL log_queries_not_using_indexes = ON'
     *          ]
     *     ],
     *     'US' => [
     *         'host' => 'us.db.example.com',
     *         ...
     *     ]
     * ];
     * ```
     */
    protected static array $databaseServers = [];

    /**
     * Initialize database configuration with backup connection details.
     * 
     * @param ArrayConfig|array<string,mixed> $config The database configuration.
     */
    public function __construct(array $config = [])
    {
        if($config === []){
            return;
        }

        $this->immutables = array_replace(
            $this->immutables, 
            $config
        );
    }

    /**
     * Resolve database connection options from array.
     * 
     * @param ArrayConfig|array<string,mixed> $config Database configuration.
     * 
     * @return static<self> Return database instance with resolved configuration.
     */
    public static function fromArray(array $config): static
    {
        return new static($config);
    }

    /**
     * Retrieve database connection array options.
     * 
     * @return ArrayConfig|array<string,mixed> Return array configuration of database connection properties.
     */
    public final function toArray(): array 
    {
        return $this->immutables;
    }

    /**
     * Retrieve all database connection servers.
     *
     * @return ArrayConfigs|array<string|int,array<string,mixed>> Return database connection servers. 
     */
    public static final function getServers(): array
    {
        return static::$databaseServers;
    }

    /**
     * Get database configuration property value.
     * 
     * @param string $key The property configuration key.
     * @param mixed $default The default value.
     * 
     * @return mixed Return database connection property value.
     */
    public final function getValue(string $key, mixed $default = null): mixed 
    {
        return $this->immutables[$key] ?? $default;
    }

    /**
     * Get the target shard location identifier.
     * 
     * This method determines the shard key used to route the database connection.
     * It supports static values (e.g., a region code like 'NG') or can be overridden
     * to return the appropriate shard dynamically based on runtime conditions.
     *
     * Typical use cases include:
     * - Geo-based sharding
     * - Load-balanced regional databases
     * - Multi-tenant database separation
     *
     * @return string|int|null The shard identifier key (e.g., 'NG', 'EU').
     *
     * @example - Static shard mapping:
     * 
     * ```php
     * public static function getShardServerIdentifier(): string|int|null 
     * {
     *     return 'NG';
     * }
     * ```
     *
     * @example - Dynamic shard resolution:
     * 
     * ```php
     * public static function getShardServerIdentifier(): string|int|null 
     * {
     *     return resolveUserRegion();
     * }
     * ```
     */
    public static function getShardServerIdentifier(): string|int|null
    {
        return null;
    }
}