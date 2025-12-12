<?php
declare(strict_types=1);
/**
 * Luminova Framework Novakit console command handler.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Command;

use \Throwable;
use \ReflectionClass;
use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Config\Env;
use Luminova\Command\Utils\Text;
use Luminova\Command\Utils\Color;
use Luminova\Foundation\Error\Error;
use Luminova\Command\{Input, Terminal};
use Luminova\Base\Cli\AbstractConsole;
use Luminova\Exceptions\LuminovaException;
use Luminova\Command\Consoles\{
    Help, Logs, Lists, Server, System,
    Project, Context, Commands, Database, Sitemaps,
    SchedulerWorker, Generators, TaskWorker, Authenticate, ClearWritable
};

/**
 * @see https://luminova.ng/docs/0.0.0/cli-tools/novakit-cli-executions
 */
final class Novakit 
{
    /**
     * Static instance of called command.
     * 
     * @var AbstractConsole|null $newConsole 
     */
    private static ?AbstractConsole $newConsole = null;

    /**
     * Is novakit system commands.
     * 
     * @var bool $isSystem 
     */
    private static bool $isSystem = true;

    /**
     * Developers console commands.
     * 
     * @var array<string,class-string>|null $consoles 
     */
    private static ?array $consoles = null;

    /**
     * Developers console controller command information.
     * 
     * @var array<string,mixed> $properties 
     */
    private static array $properties = [];

    /**
     * Runs a Novakit CLI command.
     *
     * Initializes the terminal, handles asynchronous worker execution, normalizes
     * raw CLI arguments into an {@see Input} instance, and dispatches the command.
     *
     * The `async` command is handled directly by {@see Worker::run()} and exits
     * with the worker's status code. Version and system information requests are
     * handled before normal command execution.
     *
     * @param Input|array<int,mixed> $input The command input instance or raw arguments
     *                                      from `$argv` or `$_SERVER['argv']`.
     *
     * @return never This method always terminates the process.
     */
    public static function run(Input|array $input): never
    {
        Terminal::init();

        if (!$input instanceof Input) {
            if($input === []){
                Terminal::header();
                Terminal::error('No command input provided.');

                exit(STATUS_ERROR);
            }

            $input = new Input(Terminal::parseCommands($input));
        }

        $name = $input->getName();

        if ($name === null || trim($name) === '') {
            Terminal::header();
            Terminal::error('No command to execute.');

            exit(STATUS_ERROR);
        }

        // Run asynchronous worker task.
        if ($input->isAsyncCommand()) {
            Runtime::trySetIniValue('error_log', 'php://stderr');

            exit(Worker::run(
                $input->getArgv(),
                (int) getmypid()
            ));
        }

        if ($input->isVersion()) {
            Terminal::writeln(
                sprintf(
                    "PHP Luminova Framework (Novakit CLI Tool)\n\n" .
                    "Framework Version      : %s\n" .
                    "Novakit Version        : %s\n" .
                    "App Version            : %s\n" .
                    "Environment            : PHP %s on %s",
                    Luminova::VERSION,
                    Luminova::NOVAKIT_VERSION,
                    APP_VERSION,
                    PHP_VERSION,
                    PHP_OS_FAMILY
                ),
                'green'
            );

            exit(STATUS_SUCCESS);
        }

        if ($input->isSystemInfo()) {
            Terminal::writeln('System Information', 'green');
            Terminal::about();

            exit(STATUS_SUCCESS);
        }

        exit(self::execute($input));
    }

    /**
     * Execute system or developer-defined console command outside of NovaKit CLI handler.
     * 
     * This method resolves and runs the specified command based on the provided terminal input,
     * handling help output, validation, and execution within the defined mode.
     * 
     * @param Input $input The terminal instance containing parsed command and arguments.
     * @param array<string,mixed>|null $options The parsed command arguments and options 
     *                      or null to read from terminal object.
     * @param string $mode The command execution mode (`system` for core commands, `global` for user-defined).
     * 
     * @return int Returns the command's exit status code. 
     *             `STATUS_SUCCESS` on successful execution, otherwise `STATUS_ERROR`.
     * 
     * @internal
     * @example - Usages:
     * 
     * ```php
     * $input = new Input(Terminal::extract(array_slice($_SERVER['argv'], 2)));
     * 
     * Novakit::execute($input, [...]);
     * ```
     */
    public static function execute(
        Input $input, 
        ?array $options = null,
        string $mode = 'global'
    ): int
    {
        self::$isSystem = true;
            
        $name = trim($input->getName() ?? '');
        $className = self::find($name, $mode);

        if ($className === null) {
            return self::failed($name);
        }
       
        if(!self::newObject($className)){
            return STATUS_ERROR;
        }

        $info = self::getCommand($name, $mode);

        if($input->isHelp()){
            if($info === []){
                return self::tryGroupHelps($name, $input);
            }

            Terminal::header();

            if(self::$newConsole->help($info) === STATUS_ERROR){
                Terminal::helper($info);
            }

            return STATUS_SUCCESS;
        }

        if(!self::$isSystem){
            $users = $info['users'] ?? [];

            if($users !== []){
                $user = Terminal::whoami();

                if(!in_array($user, $users, true)){
                    Terminal::error("User '{$user}' is not allowed to run this command.");
                    return STATUS_ERROR;
                }
            }
        }

        try{
            if($options){
                $options = array_merge($input->getArray(), $options);
            }

            $options ??= $input->getArray();
            $input->setKnownOptions(array_keys($info['options'] ?? []));

            return (int) self::$newConsole->parse($input)
                ->run($options);
        }catch(Throwable $e){
            if (Env::get('throw.cli.exceptions', false)) {
                throw $e;
            }

            if($e instanceof LuminovaException){
                $e->handle();
                return STATUS_ERROR;
            }

            Error::display($e);
        }

        return STATUS_ERROR;
    }

    /**
     * Find the fully qualified controller class for a given command.
     *
     * This method attempts to resolve the command to a known controller class.
     * It first checks predefined system commands, then searches registered console commands
     * based on the provided mode (`system` or `global`).
     *
     * @param string $group The command group string (e.g., `create:controller`, `db:migrate`, `foo`).
     * @param string $mode The lookup mode: `system` for internal commands, 
     *          or `global` for custom/console commands.
     *
     * @return class-string<AbstractConsole>|null Returns the fully qualified class name if found, or `null` if not.
     */
    public static function find(string $group, string $mode = 'global'): ?string 
    {
        $novakit = strstr($group, ':', true) ?: $group;
        $controller = match($novakit){
            '-h', '--help'  => Help::class,
            'auth',         => Authenticate::class,
            'create',       => Generators::class,
            'list'          => Lists::class,
            'db',           => Database::class,
            'sitemap'       => Sitemaps::class,
            'project'       => Project::class,
            'context'       => Context::class,
            'log'           => Logs::class,
            'clear'         => ClearWritable::class,
            'cron'          => SchedulerWorker::class,
            'task'          => TaskWorker::class,
            'generate', 'env' => System::class,
            'server', 'serve', 'http' => Server::class,
            default         => null
        };

        if($controller !== null){
            return $controller;
        }

        if($mode === 'system'){
            return null;
        }

        self::autoload();

        if(!self::$consoles || self::$consoles === []){
            return null;
        }

        return self::$consoles[$group] 
            ?? self::$consoles[$novakit]
            ?? null;
    }

    /**
     * Registers a new console command with an optional metadata definition.
     * 
     * This method maps a command name to its controller class and optionally stores
     * command metadata such as group, description, usage examples, options, and more.
     * 
     * @param string $group The command group name (e.g., 'foo').
     * @param class-string<AbstractConsole> $class The fully qualified class name that handles the command.
     * @param array $properties (optional) Additional metadata for the command based on protected properties.
     * 
     * @return bool Returns true if the command was successfully registered; false if it already exists.
     * 
     * @example - Registering a basic command:
     * ```php
     * Novakit::command('foo', Foo::class);
     * ```
     * 
     * @example - Registering a command with metadata:
     * ```php
     * Novakit::command('foo', Foo::class, [
     *     'group' => 'Bar',
     *     'description' => 'Foo command',
     *     'usages' => [
     *         'php novakit foo'
     *     ],
     *     'options' => [
     *         '-b, --bar' => 'To run bar'
     *     ],
     *     'examples' => [
     *         'php novakit foo -b="Bra"' => 'Execute bra'
     *     ]
     * ]);
     * ```
     */
    public static function command(string $group, string $class, array $properties = []): bool 
    {
        self::$isSystem = false;

        if (self::hasCommand($group, 'staging') || !class_exists($class)) {
            return false;
        }

        self::$consoles[$group] = $class;

        if ($properties !== []) {
            $properties['group'] = $group;
            $properties['class'] = $class;
            self::$properties[$group] = $properties;
        }

        return true;
    }

    /**
     * Get a specific property from a registered command's metadata.
     *
     * @param string $group The command group name.
     * @param string $property The property name to retrieve (e.g., 'group', 'description').
     *
     * @return mixed Returns the value of the specified property if it exists, or `null` otherwise.
     */
    public static function get(string $group, string $property): mixed
    {
        return self::getCommand($group)[$property] ?? null;
    }

    /**
     * Retrieve full metadata for a command based on its protected controller properties.
     * 
     * The returned array may include the following keys:
     * `name`, `group`, `description`, `usages`, `options`, `examples`, etc.
     *
     * @param string $group The command group name.
     * @param string $mode The command mode to check within (supported: `system` or `global`).
     *
     * @return array<string,mixed> Returns an associative array of command metadata.
     */
    public static function getCommand(string $group, string $mode = 'global'): array
    {
        self::$isSystem = true;
        $commands = Commands::get($group);

        return ($commands === [] && $mode !== 'system') 
            ? self::build($group) 
            : $commands;
    }

    /**
     * Check if a command exists globally (i.e., user-defined console command).
     *
     * @param string $group The command group to check.
     *
     * @return bool Returns true if the command exists globally, otherwise, false.
     */
    public static function has(string $group): bool
    {
        return self::hasCommand($group, 'global');
    }

    /**
     * Check if a command exists in NovaKit or among custom console commands,
     * based on the given execution mode.
     *
     * @param string $group The command group to check.
     * @param string $mode The command mode to check within. Can be one of:
     *                     `system`, `admin`, `global`, or `staging`.
     *
     * @return bool Returns true if the command exists in the specified mode, otherwise false.
     * @internal
     */
    public static function hasCommand(string $group, string $mode = 'system'): bool
    {
        if(!$mode){
            return false;
        }
        
        if(($mode !== 'admin' && Commands::has($group)) || Terminal::isHelp($group)){
            return true;
        }

        if($mode === 'system'){
            return false;
        }

        if($mode !== 'staging'){
            self::autoload();
        }

        if(!self::$consoles || self::$consoles === []){
            return false;
        }

        return isset(self::$consoles[$group]);
    }

    /**
     * Builds and caches console command metadata based on command name.
     * 
     * This method loads and caches information such as group, description,
     * usage examples, and options from the specified command controller.
     * 
     * @param string $group The command group to build metadata for.
     * 
     * @return array<string,mixed> Returns an associative array of command metadata.
     */
    private static function build(string $group): array
    {
        self::$isSystem = false;

        if(isset(self::$properties[$group])){
            return self::$properties[$group];
        }

        self::autoload();

        if(!self::$consoles || self::$consoles === []){
            return [];
        }

        $className = self::$consoles[$group] ?? null;

        if($className === null || !class_exists($className)){
            return [];
        }

        if(!self::newObject($className)){
            exit(STATUS_ERROR);
        }

        try{
            $instance = self::getProperty(self::$newConsole);
            $pos = strpos($group, ':');

            return self::$properties[$group] = [
                'name' => $instance->get('name', ''),
                'class' => $className,
                'group' => ($pos === false) ? $group : substr($group, 0, $pos),
                'description' => $instance->get('description', ''),
                'usages' => $instance->get('usages', []),
                'aliases' => $instance->get('aliases', []),
                'options' => $instance->get('options', []),
                'examples' => $instance->get('examples', []),
                'users' => $instance->get('users', []),
                'authentication' => $instance->get('authentication', null),
            ];
        }catch(Throwable $e){
            Terminal::error($e->getMessage());
            exit(STATUS_ERROR);
        }
    }

    /**
     * Instantiate a new console command class and validate it.
     * 
     * @param class-string<AbstractConsole> $className The fully qualified class name of the console command.
     * 
     * @return bool Returns `true` if the class was successfully instantiated and is valid, `false` otherwise.
     */
    private static function newObject(string $className): bool 
    {
        if(self::$newConsole instanceof AbstractConsole){
            return true;
        }

        $object = new $className();

        if($object instanceof AbstractConsole){
            self::$newConsole = $object;
            return true;
        }

        Terminal::error(sprintf(
            'Class %s does not extend : %s', 
            $className, 
            AbstractConsole::class
        ));
        return false;
    }

    /**
     * Wraps a console instance to allow access to protected properties via reflection.
     *
     * @param AbstractConsole|null $console
     * 
     * @return object Returns a reflection wrapper with a get() accessor method.
     */
    private static function getProperty(?AbstractConsole $console = null): object
    {
        return new class($console) {
            private ?ReflectionClass $ref  = null;

            public function __construct(private AbstractConsole $instance) 
            {
                $this->ref = new ReflectionClass($this->instance);
            }
        
            /**
             * Retrieves a protected property value from the wrapped instance.
             * 
             * @param string $name The property name.
             * @param mixed $default Optional default value if the property is not found.
             * 
             * @return mixed Returns the property value or the default.
             */
            public function get(string $name, mixed $default = null): mixed
            {
                if ($this->ref->hasProperty($name)) {
                    return $this->ref->getProperty($name)
                        ->getValue($this->instance);
                }

                return $default;
            }
        };
    }

    /**
     * Autoload console commands from the `/bin/.novakit-console.php` file.
     * Ensures the global state is not polluted and command structure is valid.
     * 
     * @return void
     */
    private static function autoload(): void 
    {
        if(self::$consoles !== null){
            return;
        }

        $bin = Luminova::root('/bin/', '.novakit-console.php');

        if(!is_file($bin)){
            return;
        }

        $commands = (static function (string $_): mixed {
            return include_once $_;
        })($bin);

        if(is_array($commands)){
            self::$consoles = $commands;
        }

        $commands = null;
    }

    /**
     * Show group helps command.
     * 
     * @param string $command The executed command.
     * @param Input $input Command input
     * 
     * @return int Return status error.
     */
    private static function tryGroupHelps(string $command, Input $input): int 
    {
        $max = 0;
        $info = Commands::getGlobalHelps(strstr($command, ':', true) ?: $command, $max);

        if($info === []){
            if($input->isHelp()){
                Terminal::helper(Commands::get('help'));
                return STATUS_SUCCESS;
            }

            return self::failed($command);
        }

        Terminal::writeln(Text::style("Available {$command} Commands", Text::FONT_BOLD));
        Terminal::writeln("Run a specific command with '--help' to view its options and examples.");
        Terminal::newLine();

        foreach ($info as $key => $value) {
            $label = Color::style($key, 'lightYellow');
            $spacing = Text::padding('', ($max + 6) - strlen($key), Text::RIGHT);
            
            Terminal::writeln("  {$label}{$spacing}{$value}");
        }

        return STATUS_SUCCESS;
    }

    /**
     * Oops and suggest command.
     * 
     * @param string $command The executed command.
     * 
     * @return int Return status error.
     */
    private static function failed(string $command): int 
    {
        Terminal::oops($command);
        $suggested = Commands::suggest($command);

        if($suggested){
            Terminal::writeln($suggested, stream: Terminal::STD_ERR);
        }

        return STATUS_ERROR;
    } 
}