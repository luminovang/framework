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
namespace Luminova\Command\Consoles;

use \Throwable;
use \App\Kernel;
use \SplFileObject;
use Luminova\Luminova;
use Luminova\Config\Env;
use Luminova\Command\Terminal;
use Luminova\Command\Utils\Text;
use Luminova\Storage\Filesystem;
use Luminova\Command\Utils\Color;
use Luminova\Security\Encryption\Key;
use Luminova\Base\Cli\AbstractConsole;

class System extends AbstractConsole 
{
    /**
     * {@inheritdoc}
     */
    protected string $group = 'generator';

    /**
     * {@inheritdoc}
     */
    protected string $name = 'System';

    /**
     * {@inheritdoc}
     */
    protected string|array $usages  = [
        'php novakit generate:key --help',
        'php novakit env:add --help',
        'php novakit env:setup --help',
        'php novakit env:cache --help',
        'php novakit env:remove --help'
    ];

    /**
     * {@inheritdoc}
     */
    public function run(?array $options = []): int
    {
        $name = trim($this->input->getName());
        $key = $this->input->getAnyOption('key', 'k');
        $value = $this->input->getAnyOption('value', 'v');

        $runCommand = match($name){
            'generate:key' => $this->generateKey(),
            'generate:sitemap' => $this->deprecatedSitemap(),
            'env:add' => $this->addEnv($key, $value),
            'env:cache' => $this->cacheEnv(),
            'env:setup' => $this->setupEnv($this->input->getAnyOption('target', 't')),
            'env:remove' => $this->removeEnv($key),
            default => null
        };

        if ($runCommand === null) {
            return Terminal::oops($name);
        } 

        return (int) $runCommand;
    }

    /**
     * {@inheritdoc}
     */
    public function help(array $helps): int
    {
        return STATUS_ERROR;
    }

    /**
     * Add environment variable.
     * 
     * @param string $key Environment variable name. 
     * @param string $value Environment variable value.
     * 
     * @return int Status code.
     */
    private function addEnv(string $key, string $value = ''): int 
    {
        if($key === ''){
            Terminal::beeps();
            Terminal::error('Environment variable key cannot be an empty string');

            return STATUS_ERROR;
        }

        Env::set($key, $value, true);
        Terminal::header();
        Terminal::success('Variable "' . $key . '" added successfully');
        Terminal::writeln('Optionally run "php novakit env:cache" to create updated cache version of environment variables.');

        return STATUS_SUCCESS;
    }

    /**
     * Generate a cache version of environment variables.
     * 
     * @return int Status code.
     */
    private function cacheEnv(): int 
    {
        $path = Env::file();

        if (!is_file($path)) {
            Terminal::beeps();
            Terminal::error('Environment variable file not found at the application root.');

            return STATUS_ERROR;
        }

        $ignoreKeys = [];
        $ignore = $this->input->getAnyOption('ignore', 'i');

        if($ignore){
           $ignoreKeys = explode(',', $ignore);
        }

        try {
            $entry = [];
            $file = new SplFileObject($path, 'r');

            while (!$file->eof()) {
                $line = trim($file->fgets());

                if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                    continue;
                }

                [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
                $key = trim($key);

                if(!$key || in_array($key, $ignoreKeys)){
                    continue;
                }

                if(Env::set($key, $value)){
                    $entry[$key] = Env::get($key);
                }
            }

            if($entry !== [] && Env::cache($entry)){
                Terminal::header();
                Terminal::success('Environment variable cache was successfully created.');

                return STATUS_SUCCESS;
            }
        } catch (Throwable $e) {
            Terminal::beeps();
            Terminal::error('Failed to create cache for environment variables: ' . $e->getMessage());
            return STATUS_ERROR;
        }

        Terminal::beeps();
        Terminal::error('Failed to create cache for environment variables.');
        return STATUS_SUCCESS;
    }

    /**
     * Set up the environment based on the specified target.
     *
     * This function initializes the environment configuration for a specific target,
     * such as 'telegram'. It validates the target, executes the appropriate setup
     * method, and handles errors for unsupported targets.
     *
     * @param string|null $target The target environment to set up (e.g., 'telegram').
     *                            If null, an error will be triggered.
     *
     * @return int Returns STATUS_SUCCESS on successful setup, STATUS_ERROR otherwise.
     *             STATUS_ERROR is returned if the target is missing or unsupported.
     */
    private function setupEnv(?string $target): int 
    {
        if (!$target) {
            Terminal::beeps();
            Terminal::error('Missing target environment context. Usage: `-t=telegram`.');
            return STATUS_ERROR;
        }

        $contextStatus = match ($target) {
            'telegram' => $this->setupTelegram($target),
            'database' => $this->setupDatabaseConfig($target),
            default => null
        };

        if($contextStatus === null){
            Terminal::beeps();
            Terminal::error("Unsupported setup target: '{$target}'.");
            return STATUS_ERROR;
        }

        return $contextStatus;
    }

    /**
     * Sets up the header for environment configuration.
     *
     * This function creates a formatted text block to display as a header
     * when configuring environment variables for a specific target.
     *
     * @param string $target The name of the target environment being configured.
     *                       This will be displayed in the header text.
     *
     * @return void
     */
    private function setupHeader(string $target): void 
    {
        $block = Text::block(
            sprintf(
                '⚙️  Configuring %s Environment Variables',
                ucwords($target)
            ), 
            Text::CENTER, 
            1, 
            'brightYellow',
            'blue',
            Text::FONT_BOLD,
            Text::BORDER_THICKER | Text::BORDER_RADIUS,
            'white'
        );

        Terminal::writeln($block);
    }

    /**
     * Sets up the database configuration by prompting the user for various settings.
     *
     * This function guides the user through a series of prompts to configure
     * database settings for both production and development environments.
     * It covers settings such as hostname, port, charset, connection pooling,
     * max connections, connection retries, persistent connections, query pre-parsing,
     * caching driver, connection driver, and database engine-specific options.
     *
     * @param string $target The target environment being set up (e.g., 'database').
     *                       Used for display purposes in the setup header.
     *
     * @return int Returns STATUS_SUCCESS upon successful completion of the database configuration.
     */
    private function setupDatabaseConfig(string $target): int
    {
        $this->setupHeader($target);
        
        $hostname = Terminal::input('Enter database hostname (default: localhost): ', 'localhost');
        Env::set('database.hostname', $hostname, true);

        $port = Terminal::input('Enter database port (default: 3306): ', '3306');
        Env::set('database.port', $port, true);

        $charset = Terminal::input('Enter database charset (default: utf8mb4): ', 'utf8mb4');
        Env::set('database.charset', $charset, true);

        $connectionPool = Terminal::prompt(
            'Enable connection pooling?', 
            ['yes', 'no'], 'required|in_array(yes,no)'
        ) === 'yes';
        Env::set('database.connection.pool', $connectionPool ? 'true' : 'false', true);

        $maxConnections = Terminal::input('Enter max database connections (default: 3): ', '3');
        Env::set('database.max.connections', $maxConnections, true);

        $connectionRetry = Terminal::input('Enter number of connection retries (default: 1): ', '1');
        Env::set('database.connection.retry', $connectionRetry, true);

        $persistentConnection = Terminal::prompt(
            'Enable persistent connections?', 
            ['yes', 'no'], 'required|in_array(yes,no)'
        ) === 'yes';
        Env::set('database.persistent.connection', $persistentConnection ? 'true' : 'false', true);

        $emulatePrepares = Terminal::prompt(
            'Enable query pre-parsing emulation?', 
            ['yes', 'no'], 'required|in_array(yes,no)'
        ) === 'yes';
        Env::set('database.emulate.prepares', $emulatePrepares ? 'true' : 'false', true);

        $prodUsername = Terminal::input('Enter production database username: ');
        Env::set('database.username', $prodUsername, true);

        $prodDatabase = Terminal::input('Enter production database name: ');
        Env::set('database.name', $prodDatabase, true);

        $prodPassword = Terminal::input('Enter production database password: ');
        Env::set('database.password', $prodPassword, true);

        $cachingDriver = array_key_first(Terminal::chooser(
            'Choose the cache driver for database builder class:',
            ['filecache' => 'Filecache', 'memcached' => 'Memcached', 'redis' => 'Redis cache'],
            false,
            false
        ));

        Env::set(($cachingDriver ? '' : '; ') . 'database.orm.cache.driver', $cachingDriver, true);

        $connectionDriver = array_key_first(Terminal::chooser(
            'Choose the database connection driver:',
            ['PDO' => 'PDO Driver', 'MYSQLI' => 'MySQLi Driver'],
            true,
            false
        ));
        Env::set('database.connection', $connectionDriver, true);
        $pdoEngine = 'sqlite';

        if ($connectionDriver === 'PDO') {
            $map = [
                'MySQL' => 'mysql',
                'SQLite' => 'sqlite',
                'Oracle' => 'oci',
                'DBLib' => 'dblib',
                'CUBRID' => 'cubrid',
                'SQL Server' => 'sqlsrv',
                'PostgreSQL' => 'pgsql'
            ];
            $pdoEngine = Terminal::tablist(
                ['MySQL', 'SQLite', 'Oracle', 'DBLib', 'CUBRID', 'SQL Server','PostgreSQL'],
                0,
                'Specify your PDO database engine:'
            );
            Env::set('database.pdo.driver', $map[$pdoEngine] ?? 'mysql', true);
        }

        $mysqlSocket = Terminal::prompt(
            'Force MySQL/PGSQL connection via socket?', 
            ['yes', 'no'],'required|in_array(yes,no)'
        ) === 'yes';
        Env::set('database.socket.connection', $mysqlSocket ? 'true' : 'false', true);

        $isSqlite = ($connectionDriver === 'PDO' && $pdoEngine === 'sqlite');

        if ($mysqlSocket) {
            $socketPath = Terminal::input('Enter MySQL/PGSQL socket path (e.g, /var/mysql/mysql.sock): ');
            Env::set(($socketPath ? '' : '; ') . 'database.socket.path', $socketPath, true);
        }

        if ($isSqlite) {
            $sqlitePath = Terminal::input('Enter SQLite database path for production: ');
            if ($sqlitePath) {
                Env::set('database.sqlite.path', $sqlitePath, true);
            }
        }

        Terminal::success('Database configuration completed successfully.');
        return STATUS_SUCCESS;
    }

    /**
     * Sets up Telegram bot configuration by obtaining and setting the bot token and chat ID.
     *
     * This function attempts to retrieve the Telegram bot token and chat ID from various sources:
     * - Command line options
     * - Environment variables
     * - User input
     * - Telegram API (for chat ID)
     *
     * If successful, it sets the bot token and chat ID as environment variables.
     *
     * @return int Returns STATUS_SUCCESS if the setup is successful, STATUS_ERROR otherwise.
     */
    private function setupTelegram(string $target): int 
    {
        $this->setupHeader($target);
        $token = $this->input->getOption('token', Env::get('logger.telegram.bot.token'));
        $chatId = $this->input->getOption('chat-id');

        if (!$token) {
            $token = Terminal::input('Enter your Telegram bot token: ');
        }

        if (!$token) {
            Terminal::error('Telegram setup failed: No bot token provided.');
            return STATUS_ERROR;
        }

        if (!$chatId) {
            try {
                $response = Kernel::resolve(Kernel::SERVICE_HTTP_CLIENT, false)
                    ->request('GET', "https://api.telegram.org/bot{$token}/getUpdates");

                if ($response->getStatusCode() === 200) {
                    $data = json_decode($response->getBody()->getContents(), true);
                    $ok = $data['ok'] ?? false;

                    if ($ok && !empty($data['result'])) {
                        foreach ($data['result'] as $update) {
                            if (isset($update['message']['chat']['id'])) {
                                $chatId = $update['message']['chat']['id'];
                                break;
                            }
                        }
                    }
                }

                if (!$chatId) {
                    Terminal::writeln("Unable to retrieve the Telegram chat ID.");
                    Terminal::writeln("If your bot is new, try sending it a message (e.g., 'Hi!').");
                    Terminal::writeln("Ensure your bot token is valid.");
                }

            } catch (Throwable $fe) {
                Terminal::error("Telegram API request failed: {$fe->getMessage()}");
            }
        }

        if (!$chatId) {
            $manually = Terminal::prompt(
                'Would you like to enter the chat ID manually?', 
                ['yes', 'no'], 
                'required|in_array(yes,no)'
            );

            if ($manually === 'yes') {
                $chatId = Terminal::input('Enter your Telegram chat ID: ');
            }
        }

        if ($chatId) {
            Env::set('logger.telegram.bot.token', $token, true);
            Env::set('logger.telegram.bot.chat.id', $chatId, true);
            Terminal::success('Telegram environment variables have been successfully updated.');
            return STATUS_SUCCESS;
        }

        Terminal::error('Failed to configure Telegram environment variables.');
        return STATUS_ERROR;
    }


    /**
     * Remove environment variable.
     * 
     * @param string $key Environment variable name. 
     * 
     * @return int Status code.
     */
    private function removeEnv(string $key): int 
    {
        if($key === ''){
            Terminal::beeps();
            Terminal::error('Environment variable key cannot be an empty string');

            return STATUS_ERROR;
        }

        $envFile = Env::file();
        $envCache = Luminova::root('/writeable/', '.env.php');
        $envContents = Filesystem::contents($envFile);
        
        if($envContents === false){
            Terminal::beeps();
            Terminal::error('Failed to read environment file');
            return STATUS_ERROR;
        }
        
        if (str_contains($envContents, "{$key}=") && str_contains($envContents, "{$key} =")) {
            $newContents = preg_replace("/\b$key\b.*\n?/", '', $envContents);
            
            if (Filesystem::write($envFile, $newContents) !== false) {
                $isCached = is_file($envCache);
                $entries = $isCached ? include $envCache : [];

                unset($_ENV[$key], $_SERVER[$key], $entries[$key]);

                if($isCached){
                    Env::cache($entries);
                }

                Terminal::header();
                Terminal::success('Variable "' . $key . '" was deleted successfully');

                return STATUS_SUCCESS;
            }
        }

        Terminal::beeps();
        Terminal::error('Variable "' . $key . '" not found or may have been deleted');

        return STATUS_ERROR;
    }

    /**
     * Generates sitemap 
     * 
     * @return int Status code 
     */
    private function deprecatedSitemap(): int 
    {
        Terminal::error(
            'This command is deprecated. Use "php novakit sitemap" instead.'
        );
        
        return STATUS_ERROR;
    }

    /**
     * Generates encryption sitekey.
     * 
     * @return int Status code 
     */
    private function generateKey(): int
    {
        $noSave = $this->input->hasOption('no-save', 'n');
        $prefix = $this->input->getAnyOption('prefix', 'p', '');
        $length = (int) $this->input->getAnyOption('length', 'l', 0);
        $length = ($length > 1) ? $length : null;

        $key = Key::newRandom(length: $length);

        if (!$key) {
            Terminal::beeps();
            Terminal::error('Failed to generate application encryption key.');
            return STATUS_ERROR;
        }

        $fullKey = $prefix . $key;

        Terminal::newLine();

        if ($noSave) {
            Terminal::success('Application key generated successfully.');
            Terminal::print("Key: {$fullKey}" . PHP_EOL);
            return STATUS_SUCCESS;
        }

        if (Env::write('app.key', $fullKey, false)) {
            Terminal::success('Generated key saved to environment successfully.');

            Terminal::writeln(
                Text::padding('Output File:', 15, Text::LEFT)
                . Color::style(Env::file(), 'cyan')
            );

            return STATUS_SUCCESS;
        }

        Terminal::beeps();
        Terminal::error(
            "Failed to write application key to env\n" .
            "Run: php novakit generate:key and manually set 'app.key'"
        );

        return STATUS_ERROR;
    }
}