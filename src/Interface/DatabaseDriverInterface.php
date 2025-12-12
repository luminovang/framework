<?php
declare(strict_types=1);
/**
 * Luminova Framework database driver interface implementation.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Interface;

use \mysqli_stmt;
use \PDOStatement;
use Luminova\Base\Database\AbstractConfig;
use Luminova\Exceptions\DatabaseException;
use Luminova\Interface\DriverConnectionInterface;

interface DatabaseDriverInterface
{
    /**
     * Initialize database driver constructor for configurations.
     *
     * @param AbstractConfig $config The core database connection configuration.
     * @link https://luminova.ng/docs/0.0.0/application-configurations/database
     * @link https://luminova.ng/docs/0.0.0/database-classes/establishing-connection
     */
    public function __construct(AbstractConfig $config);

    /**
     * Returns the singleton instance of the Database wrapper.
     *
     * Ensures that only one instance of the database class exists during
     * the application's lifecycle. If the instance does not exist yet,
     * it will be created using the provided configuration.
     *
     * @param AbstractConfig $config The configuration object used to initialize
     *                         the database instance on first creation.
     *
     * @return DatabaseDriverInterface Returns the singleton instance of the database wrapper.
     * @link https://luminova.ng/docs/0.0.0/application-configurations/database
     * @link https://luminova.ng/docs/0.0.0/database-classes/establishing-connection
     */
    public static function getInstance(AbstractConfig $config): DatabaseDriverInterface;

    /**
     * Get number of active open connections.
     * 
     * @return int Return the number of open connection.
     */
    public static function getOpenConnections(): int;

    /**
     * Establish a database connection.
     * 
     * @return bool Return true if database connection was established, otherwise false.
     * @throws DatabaseException If the database connection error.
     */
    public function connect(): bool;

    /**
     * Check if a database table exists.
     *
     * This method determines whether the specified table exists in the database.
     * 
     * @param string $table The table name to check.
     *
     * @return bool Returns `true` if the table exists, otherwise `false`.
     * @throws DatabaseException If an error occurs or the database driver is unsupported.
     *
     * @example - Check if the `users` table exists:
     * 
     * ```php
     * $exists = $db->exists('users');
     * ```
     */
    public function exists(string $table): bool;

    /**
     * Acquires a database-level lock for the given identifier.
     *
     * The lock behavior depends on the database driver:
     * - PostgreSQL uses advisory locks.
     * - MySQL uses named user locks.
     * - SQLite uses an internal lease-based lock table.
     * - SQL Server and Oracle use application/advisory locking mechanisms.
     *
     * @param string|int $identifier Lock identifier.
     * @param int $timeout Maximum time in seconds to wait for acquiring the lock.
     *
     * @return bool Returns true if the lock was acquired successfully, false otherwise.
     * @throws DatabaseException If the driver does not support locking or the lock operation fails.
     *
     * @see self::tryLock()
     * @see self::unlock()
     */
    public function lock(string|int $identifier, int $timeout = 300): bool;

    /**
     * Attempts to acquire a database-level lock without waiting.
     *
     * Unlike lock(), this operation returns immediately if the lock cannot
     * be acquired.
     *
     * The lock behavior depends on the database driver:
     * - Some drivers support immediate lock acquisition natively.
     * - SQLite uses a lease-based lock with a default lifetime of 300 seconds.
     *
     * @param string|int $identifier Lock identifier.
     *
     * @return bool Returns true if the lock was acquired, false if it is already held or acquisition failed.
     *
     * @see self::lock()
     * @see self::unlock()
     */
    public function tryLock(string|int $identifier): bool;

    /**
     * Releases the database-level lock associated with the given identifier.
     *
     * @param string|int $identifier Lock identifier.
     *
     * @return bool Returns true if the lock was released successfully, false otherwise.
     * @throws DatabaseException If the driver does not support unlocking or the operation fails.
     *
     * @see self::lock()
     * @see self::tryLock()
     */
    public function unlock(string|int $identifier): bool;

    /**
     * Checks whether a database-level lock is currently held.
     *
     * This method only checks the lock state and does not acquire or modify the lock.
     * The exact behavior depends on the database driver implementation.
     *
     * @param string|int $identifier Lock identifier.
     *
     * @return bool Returns true if the lock is currently held, false if it is available.
     *
     * @throws DatabaseException If the driver does not support lock inspection.
     *
     * @see self::lock()
     * @see self::unlock()
     */
    public function isLocked(string|int $identifier): bool;

    /**
     * Get the driver version name of the database connection driver.
     * 
     * @return string|null Returns the driver version name if the connection is open, otherwise null.
     */
    public function getDriver(): ?string;

    /**
     * Returns the database server version string for the current connection.
     *
     * The method uses a driver-specific approach to fetch the server version, depending
     * on the underlying database driver in use (e.g., MySQL, PostgreSQL, SQLite, etc.).
     *
     * @return string|null Return the server version string or null if the version cannot be determined.
     * 
     * > (e.g., "8.0.34", "PostgreSQL 15.2", "Microsoft SQL Server 2019"), 
     */
    public function getVersion(): ?string;

    /**
     * Retrieves a database configuration value or all configuration settings.
     *
     * Property names are case-insensitive. Returns null if the specified property
     * does not exist.
     *
     * Available properties:
     * - `port` (int|null): Database server port.
     * - `host` (string|null): Database server hostname or IP address.
     * - `connection` (string): Connection method, typically `pdo` or `mysqli` (default: `pdo`).
     * - `pdo_driver` (string): PDO driver name, such as `mysql` or `sqlite`.
     * - `charset` (string): Connection character encoding (default: `utf8mb4`).
     * - `sqlite_path` (string|null): Path to the SQLite database file.
     * - `production` (bool): Whether the application is running in production mode (default: `false`).
     * - `username` (string|null): Database username.
     * - `password` (string|null): Database password.
     * - `database` (string): Database name (default: `''`).
     * - `persistent` (bool): Whether to use persistent connections (default: `true`).
     * - `socket` (bool): Whether to connect through a Unix socket (default: `false`).
     * - `socket_path` (string): Unix socket path (default: `''`).
     * - `emulate_prepares` (bool): Whether to emulate prepared statements (default: `false`).
     *
     * @param string|null $property Configuration property name, case-insensitive.
     *                              Pass null to retrieve all configuration settings.
     *
     * @return mixed Returns the requested configuration value, null if the property
     *               does not exist, or an array containing all settings if $property
     *               is null.
     *
     * @link https://luminova.ng/docs/0.0.0/database-classes/establishing-connection
     */
    public function getConfig(?string $property): mixed;

    /**
     * Check if the database is connected.
     * 
     * @return bool Returns true if connected, false otherwise.
     */
    public function isConnected(): bool;

    /**
     * Returns a wrapper for the underlying database connection.
     *
     * The wrapper provides access to the native PDO or MySQLi connection
     * through a standardized interface.
     *
     * @return DriverConnectionInterface<\PDO>|DriverConnectionInterface<\mysqli>
     *         Returns the connection wrapper.
     *
     * @see DriverConnectionInterface::getConn()
     * @see DriverConnectionInterface::close()
     */
    public function getConn(): DriverConnectionInterface;

    /**
     * Set the debug mode.
     *
     * @param bool $debug Enable or disable debug mode.
     * 
     * @return self Returns the instance of database driver interface.
     */
    public function setDebug(bool $debug): self;

    /**
     * Get the error information for the last executed statement.
     *
     * @return string Returns the error information as a string.
     */
    public function error(): string;

    /**
     * Get all error information.
     *
     * @return array{
     *      statement: array{errno:int,error:?string},
     *      connection: array{errno:int,error:?string}
     * } Returns an array of error information.
     */
    public function errors(): array;

    /**
     * Dump debug information for the last executed statement.
     *
     * @return bool Returns true if debug information is dumped, otherwise false.
     */
    public function dumpDebug(): bool;

    /**
     * Enables or disables named SQL placeholders.
     *
     * When enabled, named placeholders (e.g., `:id`) are converted to positional
     * placeholders (`?`) for MySQLi execution, with metadata preserved for parameter
     * binding. PDO supports named placeholders natively.
     *
     * @param bool $enabled Whether to enable named placeholder support (default: true).
     *
     * @return static Returns the instance of database driver interface.
     * 
     * @see self::isNamedPlaceholderEnabled()
     */
    public function enableNamedPlaceholder(bool $enabled = true): static;

    /**
     * Checks whether named SQL placeholders are enabled.
     *
     * PDO supports named placeholders natively, while MySQLi requires them
     * to be converted to positional placeholders when enabled.
     *
     * @return bool Returns true if named placeholders are enabled or the driver uses PDO.
     * 
     * @see self::enableNamedPlaceholder()
     */
    public function isNamedPlaceholderEnabled(): bool;

    /**
     * Start or stop recording database query execution time.
     *
     * When enabled, the query duration is recorded in shared memory under
     * `Runtime::QUERY_PROFILING` and can be retrieved from anywhere in the application.
     *
     * Query profiling must be enabled through the `debug.show.performance.profiling`
     * environment configuration before this method can record query timings.
     *
     * @param bool $start Whether to start profiling; `false` stops profiling.
     * @param bool $finishedTransaction Whether profiling is being stopped after
     *        a transaction has been committed or rolled back.
     *
     * @return void
     *
     * @internal The `$finishedTransaction` parameter is used internally to finalize
     *           profiling after a transaction commit or rollback.
     *
     * @example Retrieve recorded query profiling data:
     * ```php
     * $profiling = luminova\Funcs\shared(Runtime::QUERY_PROFILING, default: []);
     *
     * // Or:
     * $profiling = Luminova\Runtime::get(Runtime::QUERY_PROFILING);
     * ```
     */
    public function profiling(
        bool $start = true,
        bool $finishedTransaction = false
    ): void;

    /**
     * Get information about the last executed statement.
     * 
     * Status:
     * - idle
     * - disconnected
     *
     * @return array{status:string} Returns an array of statement execution information.
     */
    public function info(): array;

    /**
     * Frees up the statement cursor and sets the statement object to null.
     * 
     * @return void
     */
    public function free(): void;

    /**
     * Frees up the statement cursor and closes the database connection.
     * 
     * @return void
     */
    public function close(): void;

    /**
     * Prepares an SQL statement for execution.
     *
     * This method initializes a prepared statement for both PDO and MySQLi drivers.
     * The query should contain placeholders (`:columnName`) to be bound later using `bind()` or `param()`.
     *
     * @param string $query The SQL query string to prepare.
     * 
     * @return self Returns the instance of database driver interface.
     * @throws DatabaseException If no database connection is established.
     * 
     * @see self::execute()
     * @see self::bind()
     * @see self::value()
     * @see self::param()
     *
     * @example - Preparing SQL Statement:
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
     * $stmt->bind(':foo', 'bar');
     * $stmt->execute();
     * 
     * $result = $stmt->fetch();
     * ```
     */
    public function prepare(string $query): self;

    /**
     * Executes an SQL query without binding or placeholders.
     *
     * This method is used for executing raw SQL statements that do not require 
     * parameter binding, such as DDL operations (CREATE, ALTER, DROP) or 
     * direct SELECT queries.
     *
     * @param string $query The SQL query string to execute.
     * 
     * @return self Returns the instance of database driver interface.
     * @throws DatabaseException If no database connection is established.
     *
     * @example - Query Examples:
     * 
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->query("SELECT * FROM users");
     * $result = $stmt->fetchAll();
     * 
     * // Create a new table
     * $result = $db->query("CREATE TABLE logs (id INT AUTO_INCREMENT PRIMARY KEY, message TEXT)")
     *       ->rowCount();
     * ```
     */
    public function query(string $query): self;

    /**
     * Executes an SQL statement without placeholders and returns the number of affected rows.
     *
     * This method is useful for operations like `ALTER`, `CREATE`, `DELETE`, where 
     * you need to know how many rows were modified.
     *
     * @param string $query The SQL query string to execute.
     * 
     * @return int Returns the number of rows affected by the query.
     * @throws DatabaseException If no database connection is established.
     *
     * @example - Execute Example:
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $affected = $db->exec("
     *      UPDATE users SET status = 'active' WHERE last_login > NOW() - INTERVAL 30 DAY
     * ");
     * echo "Updated {$affected} rows.";
     * ```
     */
    public function exec(string $query): int;

    /**
     * Set the transaction isolation level or access mode for the current connection.
     *
     * This determines how the current transaction interacts with concurrent
     * transactions in terms of visibility, locking, and consistency.
     *
     * Isolation levels:
     * - {@see self::TRANSACTION_READ_UNCOMMITTED}
     * - {@see self::TRANSACTION_READ_COMMITTED}
     * - {@see self::TRANSACTION_REPEATABLE_READ}
     * - {@see self::TRANSACTION_SERIALIZABLE}
     *
     * Transaction access modes:
     * - {@see self::TRANSACTION_READ_WRITE}
     * - {@see self::TRANSACTION_READ_ONLY}
     *
     * Passing {@see self::TRANSACTION_MODE_NONE} skips changing the current transaction mode.
     *
     * @param int $level The transaction level or access mode. Use one of the
     *                   `self::TRANSACTION_*` constants defined by the database driver.
     *
     * @return bool Returns `true` on success, or `false` otherwise.
     * @throws DatabaseException If the level is invalid, the operation is
     *                           performed within an active transaction, or the
     *                           database fails to apply the setting.
     */
    public function setTransactionIsolation(int $level = 2): bool;

    /**
     * Begin a database transaction with optional transaction flags.
     *
     * Transaction flags are bitmask values and can be combined using the bitwise
     * OR (`|`) operator.
     *
     * Available flags:
     *
     * - {@see self::TRANSACTION_MODE_NONE} (`0`) No additional transaction mode.
     * - {@see self::TRANSACTION_WITH_CONSISTENT_SNAPSHOT} (`1`) Use a consistent snapshot.
     * - {@see self::TRANSACTION_READ_WRITE} (`2`) Start in read/write mode.
     * - {@see self::TRANSACTION_READ_ONLY} (`4`) Start in read-only mode.
     *
     * @param int $flags Transaction flags. Defaults to {@see self::TRANSACTION_MODE_NONE}.
     * @param string|null $name Optional savepoint name when supported.
     *
     * @return bool Returns `true` when the transaction starts successfully.
     *
     * @throws DatabaseException If the transaction cannot be started or the
     *                           savepoint name is invalid.
     *
     * @see self::tryBeginTransaction() Non-throwing transaction start.
     * @see self::beginNestedTransaction() Begin a transaction or create a savepoint.
     *
     * @note This method only starts a transaction. It does not commit or rollback.
     * 
     * @example - Example:
     *
     * ```php
     * $db->beginTransaction(
     *     DatabaseDriverInterface::TRANSACTION_WITH_CONSISTENT_SNAPSHOT
     *     | DatabaseDriverInterface::TRANSACTION_READ_ONLY
     * );
     * ```
     */
    public function beginTransaction(int $flags = 0, ?string $name = null): bool;

    /**
     * Attempt to begin a database transaction with optional transaction flags.
     *
     * Transaction flags are bitmask values and can be combined using the bitwise
     * OR (`|`) operator.
     *
     * Available flags:
     *
     * - {@see self::TRANSACTION_MODE_NONE} (`0`) No additional transaction mode.
     * - {@see self::TRANSACTION_WITH_CONSISTENT_SNAPSHOT} (`1`) Use a consistent snapshot.
     * - {@see self::TRANSACTION_READ_WRITE} (`2`) Start in read/write mode.
     * - {@see self::TRANSACTION_READ_ONLY} (`4`) Start in read-only mode.
     *
     * @param int $flags Transaction flags. Defaults to {@see self::TRANSACTION_MODE_NONE}.
     * @param string|null $name Optional savepoint name when supported.
     *
     * @return bool Returns `true` on success, or `false` if the transaction cannot start.
     *
     * @see self::beginTransaction() Transaction start that throws on failure.
     */
    public function tryBeginTransaction(int $flags = 0, ?string $name = null): bool;

    /**
     * Begins a nested transaction using savepoints when a transaction is already active.
     *
     * If no transaction exists, a new transaction is started.
     * If a transaction is active, a unique savepoint is created and its name is returned.
     *
     * @param int $flags Transaction flags. Defaults to {@see self::TRANSACTION_MODE_NONE}.
     * @param bool $closeCursor Whether to free the active statement cursor before starting.
     *
     * @return string|bool|null Returns:
     *   - string: The savepoint name when a nested transaction is created.
     *   - null: A new transaction was started successfully.
     *   - false: Failed to start a transaction or create a savepoint.
     *
     * @throws DatabaseException If an unexpected database error occurs.
     * @see self::tryBeginNestedTransaction() Non-throwing nested transaction start.
     *
     * @example - Nested transaction handling:
     *
     * ```php
     * $savepoint = $db->beginNestedTransaction();
     *
     * if ($savepoint === false) {
     *     echo 'Failed to start transaction';
     *     return;
     * }
     *
     * try {
     *     // Execute queries...
     *
     *     if ($savepoint !== null) {
     *         $db->release($savepoint);
     *     }
     *
     *     $db->commit();
     * } catch (Throwable $e) {
     *     $db->rollback();
     * }
     * ```
     */
    public function beginNestedTransaction(int $flags = 0, bool $closeCursor = false): string|bool|null;

    /**
     * Attempts to begin a nested transaction without throwing on failure.
     *
     * If no transaction exists, starts a new transaction.
     * If a transaction is active, creates a unique savepoint and returns its name.
     *
     * @param int $flags Transaction flags. Defaults to {@see self::TRANSACTION_MODE_NONE}.
     * @param bool $closeCursor Whether to free the active statement cursor before starting.
     *
     * @return string|bool|null Returns:
     *   - string: The savepoint name when a nested transaction is created.
     *   - null: A new transaction was started successfully.
     *   - false: Failed to start a transaction or create a savepoint.
     *
     * @see self::beginNestedTransaction() Throwing nested transaction start.
     * 
     * @example - Nested transaction example:
     * ```php
     * $name = $db->tryBeginNestedTransaction();
     * 
     * if($name === false){
     *      echo 'Failed';
     * }
     * ```
     */
    public function tryBeginNestedTransaction(int $flags = 0, bool $closeCursor = false): string|bool|null;

    /**
     * Set a named transaction savepoint.
     * 
     * @param string $name The name for a savepoint.
     * 
     * @return bool Returns true on success or false on failure.
     * @throws DatabaseException If an invalid savepoint name or database error.
     */
    public function savepoint(string $name): bool;

    /**
     * Commit a transaction.
     *
     * @param int $flags Optional flags for custom handling.
     * @param string|null $name Optional name for a savepoint.
     * 
     * @return bool Returns true if the transaction was successfully committed.
     * @throws DatabaseException If an invalid savepoint name or database error during commit.
     */
    public function commit(int $flags = 0, ?string $name = null): bool;

    /**
     * Roll back the current transaction or to a specific savepoint.
     *
     * @param int $flags Optional flags for custom handling (MySQLi only).
     * @param string|null $name Optional name of the savepoint to roll back to.
     *                          If provided, rolls back to the savepoint in PDO.
     * 
     * @return bool Returns true if the rollback was successful, otherwise false.
     * @throws DatabaseException If an invalid savepoint name or database error during rollback.
     */
    public function rollback(int $flags = 0, ?string $name = null): bool;

    /** 
     * Removes the named savepoint from the set of savepoints of the current transaction.
     * 
     * @param string $name The savepoint name to release.
     * 
     * @return bool Returns true on success or false on failure.
     * @throws DatabaseException If an invalid savepoint name or database error.
     */
    public function release(string $name): bool;

    /**
     * Check if there is an active transaction.
     * 
     * @return bool Returns true if there is an active transaction, otherwise false.
     * @throws DatabaseException If an called when no connection is established.
     */
    public function inTransaction(): bool;

    /**
     * Determines the appropriate database parameter type for a given value.
     *
     * This is used to bind parameters correctly when preparing SQL statements.
     * 
     * Supported types (by integer code):
     * 
     * - `0` => `PARAM_NULL` (null values)
     * - `1` => `PARAM_INT`  (integers)
     * - `2` => `PARAM_STR`  (strings)
     * - `3` => `PARAM_LOB`  (binary data or strings with non-printable characters)
     * - `5` => `PARAM_BOOL` (boolean values, treated as integers in MySQLi)
     * - `6`, `192` => `PARAM_FLOAT` (floating-point numbers, treated as doubles in PDO)
     *
     * @param mixed $value The value to evaluate.
     *
     * @return int Return an integer value representing the parameter typ.
     */
    public static function getType(mixed $value): int;

    /**
     * Binds a value to a named parameter for use in a prepared statement.
     *
     * This method works for both PDO and MySQLi drivers. For PDO, the binding 
     * is done via `bindValue()`, while for MySQLi, the value is stored in 
     * an internal array for later binding.
     *
     * @param string $param The placeholder named parameter (e.g., ':columnName').
     * @param mixed $value The value to bind.
     * @param int|null $type (Optional) The data type for the value (default: null).
     *                          - `PARAM_*`, `PARAM_*` - For MySQLi and PDO driver.
     *                          - `PDO::PARAM_*` - For PDO driver only supports custom type.
     *                          - `NULL` - Resolve internally.
     *
     * @return self Returns the instance of database driver interface.
     * @throws DatabaseException If called without a prepared statement.
     *
     * @example - Supported in both PDO and MySQLi:
     * 
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
     * $stmt->bind(':id', 123)->execute();
     * ```
     */
    public function bind(string $param, mixed $value, ?int $type = null): self;

    /**
     * Binds a value to a named parameter for use in a prepared statement.
     *
     * This method is an alias of `bind`.
     *
     * @param string $param The placeholder named parameter (e.g., ':columnName').
     * @param mixed $value The value to bind.
     * @param int|null $type (Optional) The data type for the value (default: null).
     *                          - `PARAM_*`, `PARAM_*` - For MySQLi and PDO driver.
     *                          - `PDO::PARAM_*` - For PDO driver only supports custom type.
     *                          - `NULL` - Resolve by value internally.
     *
     * @return self Returns the instance of database driver interface.
     * @throws DatabaseException If called without a prepared statement.
     * 
     * @alias bind()
     *
     * @example - For both PDO and MySQLi:
     * 
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
     * $stmt->value(':id', 123)->execute();
     * ```
     */
    public function value(string $param, mixed $value, ?int $type = null): self;

    /**
     * Binds a variable to a named parameter by reference use in a prepared statement.
     *
     * Unlike `bind()`, this method binds the parameter by reference, which 
     * means changes to the variable will be reflected in the query execution.
     * This is useful for scenarios where values might change before execution.
     *
     * For PDO, the method binds using `bindParam()`, while for MySQLi, it 
     * stores a reference in an internal array.
     *
     * @param string $param The placeholder named parameter (e.g., ':columnName').
     * @param mixed &$value The variable to bind by reference.
     * @param int|null $type (Optional) The data type for the value (default: null).
     *                          - `PARAM_*`, `PARAM_*` - For MySQLi and PDO driver.
     *                          - `PDO::PARAM_*` - For PDO driver only supports custom type.
     *                          - `NULL` - Resolve by value internally.
     *
     * @return self Returns the instance of database driver interface.
     * @throws DatabaseException If called without a prepared statement.
     *
     * @example - For both PDO and MySQLi:
     * 
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->prepare("UPDATE users SET status = :status WHERE id = :id");
     * 
     * $status = 'active';
     * $stmt->param(':status', $status)
     *      ->bind(':id', 100);
     * 
     * // Changing the variable before execution affects the query
     * $status = 'inactive';
     * $stmt->execute();
     * ```
     */
    public function param(string $param, mixed &$value, ?int $type = null): self;

    /**
     * Executes the prepared statement.
     * 
     * If parameters are provided, they will be bound to the statement during execution.
     * This method works for both PDO and MySQLi drivers.
     *
     * @param array<string,mixed>|null $params (Optional) An associative or indexed array of values 
     *                           to bind to placeholders before execution.
     * 
     * @return bool Returns `true` on success or `false` on failure.
     * @throws DatabaseException If execution fails due to a database error.
     *
     * @example - Executing Using Prepared Statement:
     * 
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->prepare("INSERT INTO users (name, email) VALUES (:name, :email)");
     * $stmt->execute([':name' => 'John Doe', ':email' => 'john@example.com']);
     * 
     * var_dump($stmt->rowCount());
     * ```
     */
    public function execute(?array $params = null): bool;

    /**
     * Check if the last query execution was successful.
     * 
     * @return bool Returns true on success, false on failure.
     * 
     * @example - Checking Execution status:
     * 
     * ```php
     * use Luminova\Database\Connection;
     * 
     * $db = (new Connection())->database();
     * 
     * $stmt = $db->prepare("SELECT * users WHERE id = :id");
     * $stmt->bind('id', 100);
     * $stmt->execute();
     * 
     * $result = null;
     * if($stmt->ok()){
     *      $result = $stmt->fetchAll();
     * }
     * ```
     */
    public function ok(): bool;

    /**
     * Retrieves a result item based on the specified mode and return type.
     *
     * This method allows flexible result retrieval using a single interface, 
     * depending on the mode and return type provided.
     *
     * @param int $returnMode The mode of the result to return (e.g., `RETURN_*`).
     *                  Available Modes:
     *                  - RETURN_NEXT: Fetch the next row (same as `$db->fetchNext(...)`).
     *                  - RETURN_2D_NUM: Fetch a 2D numeric array (same as `$db->getInt()`).
     *                  - RETURN_INT: Fetch a single integer value (same as `$db->getCount()`).
     *                  - RETURN_ID: Fetch the last insert ID (same as `$db->getLastInsertId()`).
     *                  - RETURN_COUNT: Fetch the count of affected rows (same as `$db->rowCount()`).
     *                  - RETURN_COLUMN: Fetch specific columns (same as `$db->getColumns()`).
     *                  - RETURN_ALL: Fetch all rows (same as `$db->fetchAll(...)`).
     *                  - RETURN_STMT: Return the statement object itself (same as `$db->getStatement()`).
     *                  - RETURN_RESULT: Return the query result in MySQLi or statement in PDO.
     * 
     * @param int $fetchAS The result fetch mode (e.g, `FETCH_*`).
     *                       Used only with `RETURN_NEXT` and `RETURN_ALL` modes.
     *
     * @return mixed|false Return the result based on the specified mode and return type.
     * @throws DatabaseException Throw if an error occurs.
     * 
     * @link https://luminova.ng/docs/0.0.0/global-helpers/global-defined-constants#lmv-docs-database-result-return-modes - See documentation for database return modes.
     */
    public function getResult(int $returnMode = RETURN_ALL, int $fetchAS = FETCH_OBJ): mixed;

    /**
     * Fetch the next row from the result set as an object or array.
     *
     * @param int $mode The result fetch mode (e.g, `FETCH_*` default: `FETCH_OBJ`).
     *
     * @return array|object|false Returns the next row as an object or array, 
     *                            or false if no more rows are available.
     * 
     * @see self::getNext() - Alias
     */
    public function fetchNext(int $mode = FETCH_OBJ): array|object|bool;

    /**
     * Fetch the next row from the result set as an object or array.
     * 
     * Alias of `fetchNext()`.
     * 
     * @param int $mode The result fetch mode (e.g, `FETCH_*` default: `FETCH_OBJ`).
     * 
     * @return array|object|false Returns the next row as an object or array, or false if no more rows are available.
     */
    public function getNext(int $mode = FETCH_OBJ): array|object|bool;

    /**
     * Fetch all rows from the result set as an array of objects or arrays.
     *
     * @param int $mode The result fetch mode (e.g, `FETCH_*` default: `FETCH_OBJ`).
     *
     * @return array Returns an array of result objects or arrays, an empty array if no rows are found or false.
     * 
     * @see self::getAll() - Alias
     */
    public function fetchAll(int $mode = FETCH_OBJ): array|object|bool;

    /**
     * Fetch all rows from the result set as an array of objects or arrays.
     * 
     * Alias of `fetchAll()`.
     *
     * @param int $mode The result fetch mode (e.g, `FETCH_*` default: `FETCH_OBJ`).
     *
     * @return array Returns an array of result objects or arrays, an empty array if no rows are found or false.  
     */
    public function getAll(int $mode = FETCH_OBJ): array|object|bool;

    /**
     * Get the number of rows affected by the last executed statement.
     *
     * @return int Returns the number of affected rows.
     */
    public function rowCount(): int;

    /**
     * Fetch the result set as a 2D array of integers.
     *
     * @return array Returns a 2D array of integers, or an empty array if no results are found.
     */
    public function getInt(): array;

    /**
     * Get the total count of selected rows as an integer.
     *
     * @return int Returns the total row count, or `0` if no results are found.
     */
    public function getCount(): int;

    /**
     * Retrieve a specific column or multiple columns from the result set.
     *
     * @param int $mode The fetch mode (default: `FETCH_COLUMN`).
     *
     * @return array Return and associative array or indexed array of columns depending on mode.
     */
    public function getColumns(int $mode = FETCH_COLUMN): array;

    /**
     * Get the most recently executed prepared statement.
     *
     * Returns the underlying prepared statement object created by the database
     * driver, or `null` if no prepared statement has been executed.
     *
     * @return PDOStatement|mysqli_stmt|null The last prepared statement, or `null` if unavailable.
     */
    public function getStatement(): PDOStatement|mysqli_stmt|null;

    /**
     * Fetch data from the result set using a specified fetch mode.
     *
     * @param int $returnMode The mode of the result to return (e.g., `RETURN_*`).
     *   - `RETURN_ALL` to retrieve all rows at once,  
     *   - `RETURN_NEXT` to fetch a single row,  
     *   - `RETURN_STREAM` to fetch rows one at a time (use in loops).
     * @param int $fetchAS The fetch mode (e.g., `FETCH_ASSOC`, `FETCH_OBJ`, `FETCH_*`).
     *
     * @return mixed Return the fetched result(s) based on the specified type and mode.
     * @throws DatabaseException Throws an exception if an error occurs.
     */
    public function fetch(int $returnMode = RETURN_ALL, int $fetchAS = FETCH_OBJ): mixed;

    /**
     * Fetch the next result row as an instance of the specified class.
     *
     * When no class is provided, the result is returned as a `stdClass` object.
     * Constructor arguments can be provided and will be passed to the class
     * constructor when creating the instance.
     *
     * @template T of object
     *
     * @param class-string<T>|null $class Fully qualified class name to instantiate.
     *                                    Defaults to `stdClass`.
     * @param mixed ...$arguments Constructor arguments passed when creating the class instance.
     *
     * @return T|null Returns an instance of the specified class, or null when no result exists.
     * @throws DatabaseException If fetching fails.
     *
     * @see self::fetchAllObject()
     * @link https://luminova.ng/docs/0.0.0/database-classes/establishing-connection
     */
    public function fetchObject(?string $class = null, mixed ...$arguments): ?object;

    /**
     * Fetch all result rows as instances of the specified class.
     *
     * When no class is provided, results are returned as `stdClass` objects.
     * Constructor arguments can be provided and will be passed to the class
     * constructor when creating each instance.
     *
     * @template T of object
     *
     * @param class-string<T>|null $class Fully qualified class name to instantiate.
     *                                    Defaults to `stdClass`.
     * @param mixed ...$arguments Constructor arguments passed when creating class instances.
     *
     * @return array<int,T> Returns a list of hydrated class instances.
     * @throws DatabaseException If fetching fails.
     *
     * @link https://luminova.ng/docs/0.0.0/database-classes/establishing-connection
     */
    public function fetchAllObject(?string $class = null, mixed ...$arguments): array;

    /**
     * Get the ID of the last inserted row or sequence value.
     *
     * Returns the identifier generated by the most recent `INSERT` operation.
     * For databases that support sequences (such as PostgreSQL), an optional
     * sequence name may be provided.
     *
     * @param string|null $name Optional sequence name. Ignored by drivers that
     *                          do not support named sequences.
     *
     * @return string|int|null|false The last inserted ID, or `null`/`false` if
     *                               no ID is available or the operation fails.
     */
    public function getLastInsertId(?string $name = null): mixed;

    /**
     * Returns the total accumulated execution time for all queries executed so far.
     *
     * @return float|int Return the total query execution time in seconds.
     */
    public function getQueryTime(): float|int;

    /**
     * Returns the execution time of the most recently executed query.
     *
     * @return float|int Return the last query execution time in seconds.
     */
    public function getLastQueryTime(): float|int;

    /**
     * Determine Whether the executed query prepared statement is ready.
     * 
     * @return bool Return true if is a prepared statement, false otherwise.
     */
    public function isStatement(): bool;

    /**
     * Determine Whether the executed query result is ready.
     * 
     * @return bool Return true if query result, false otherwise.
     */
    public function isResult(): bool;
}