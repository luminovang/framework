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
use \DateTime;
use \DateTimeZone;
use \DateInterval;
use \ReflectionClass;
use Luminova\Time\Time;
use Luminova\Config\Env;
use Luminova\Logger\Logger;
use \App\Tasks\TaskScheduler;
use Luminova\Command\Terminal;
use Luminova\Http\Client\Novio;
use Luminova\Command\Utils\Text;
use Luminova\Storage\Filesystem;
use \Psr\Http\Client\ClientInterface;
use function Luminova\Funcs\make_dir;
use \Psr\Http\Message\ResponseInterface;
use Luminova\Base\Cli\{AbstractConsole, AbstractController};

class SchedulerWorker extends AbstractConsole 
{
    /**
     * {@inheritdoc}
     */
    protected string $group = 'cron';

    /**
     * {@inheritdoc}
     */
    protected string $name = 'SchedulerWorker';

    /**
     * {@inheritdoc}
     */
    protected array|string $usages = [
        'php novakit cron:create --help',
        'php novakit cron:run --help'
    ];

    /**
     * Network instance.
     * 
     * @var ClientInterface|Novio<ClientInterface>|null $http
     */
    private static ?ClientInterface $http = null;

    /**
     * Application task instance.
     * 
     * @var TaskScheduler|null $task
     */
    private static ?TaskScheduler $task = null;

    /**
     * {@inheritdoc}
     */
    public function run(?array $params = null): int
    {
        Env::set('throw.cli.exceptions', 'true');

        $name = trim($this->input->getName());
        $force = $this->input->hasOption('force', 'f');
        $sleep = (float) $this->input->getAnyOption('sleep', 's', 0.1);

        $runCommand = match($name){
            'cron:create'   => $this->createCommands($force),
            'cron:run'      => $this->runCommands($sleep, $force),
            default         => 'unknown'
        };

        if ($runCommand === 'unknown') {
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
     * Executed cron jobs.
     *
     * @param float|int $sleep Delay.
     * @param bool $force Force update cron lock file.
     * 
     * @return int Return status code.
     */
    private function runCommands(float|int $sleep, bool $force = false): int 
    {
        ob_start();

        self::$task ??= new TaskScheduler();
        
        if(!self::$task->create($force)){
            return STATUS_ERROR;
        }

        $definitions = self::$task->getDefinitions();

        // if($definitions === []){
        //     return STATUS_SUCCESS;
        // }

        $tasks = self::$task->getTasks();
        $executed = 0;
        $newTasks = [];
        $logger = [];

        while (ob_get_level() > 0 && @ob_end_clean()) {}

        foreach($tasks as $controller => $task) {
            $error = '';
            $output = '';
            $newTasks[$controller] = $task;

            try{
                $lastExecution = $task['lastExecution'] ?? false;
        
                if (!$lastExecution) {
                    continue;
                }

                $retry = !($task['lastRunCompleted'] ?? true);
                $format = $task['interval']['format'] ?? '';
                $timezone = $task['interval']['timezone'] ?? 'UTC';
                $shouldRun = false;

                $timezone = new DateTimeZone($timezone);
                $now = new DateTime('now', $timezone);

                if(!$retry){
                    $lastRun = (new DateTime('now', $timezone))
                        ->setTimestamp((int) $lastExecution);

                    if (str_contains($format, 'T') && str_contains($format, '-')) {
                        $target = new DateTime($format, $timezone);

                        $shouldRun = $now >= $target
                            && $lastRun < $target;
                    } else {
                        $shouldRun = $now >= (clone $lastRun)
                            ->add(new DateInterval($format));
                    }
                }

                if (!$retry && !$shouldRun) {
                    continue;
                }

                ob_start();

                $output = self::setCronOutputHead(
                    $controller, 
                    $task['description'] ?? ''
                );

                $isExecuted = $this->callTask($controller, $output);

                $task['lastExecution'] = $now->getTimestamp();
                $executed++;

                if($retry){
                    $task['retries'] += 1;
                    $output .= "Retrying execution...\n";
                }

                if($isExecuted){
                    $output .= ($retry) 
                        ? "Retry attempt succeeded\n" 
                        : "Task executed successfully\n";
                    $task['lastRunCompleted'] = true;
                    $task['completed'] += 1;
                } else {
                    $output .= ($retry) 
                        ? "Retry attempt failed\n" 
                        : "Task execution failed, will retry again\n";
                    $task['lastRunCompleted'] = false;
                    $task['failures'] += 1;
                }

                if(self::$task->taskExists($task['id'])){
                    $this->callTaskCallbacks(
                        $task, 
                        $definitions[$task['id']], 
                        $isExecuted, 
                        $output
                    );
                }
        
                $newTasks[$controller] = $task;
            } catch(Throwable $e){
                $error .= sprintf(
                    "Task Error: %s. File: %s, Line: %d, Caused: %s\n",
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine(),
                    get_class($e)
                ); 
            }

            $output .= ob_get_clean() ?: '';

            if(
                $task['output'] !== null 
                && $task['output'] !== ''
            ){
                $logger['outputs'][$task['output']][] = $output . PHP_EOL;
            }

            if($task['log'] === null || $task['log'] === ''){
                uwait($sleep);
                continue;
            }

            if(trim($error) !== ''){
                $logger['logs'][$task['log']][] = self::setCronOutputHead(
                    $controller, 
                    $task['description'] ?? 'Task Execution',
                    $error
                );
            }

            uwait($sleep);
        }
    
        try{
            if($executed > 0 && $newTasks !== []){
                self::$task->update($newTasks);
            }
        } finally{
            self::logOutputs($logger);
        }

        return STATUS_SUCCESS;
    }

    /**
     * Executed cronjob task callbacks.
     * 
     * @param array $task Cron task array information.
     * @param array $definitions Tasks array definitions from class.
     * @param bool $isComplete Whether task is completed or not.
     * @param string &$output Log line passed by reference.
     * 
     * @return void
     */
    private function callTaskCallbacks(
        array $task, 
        array $definitions, 
        bool $isComplete = true, 
        string &$output = ''
    ): void
    {
        $event = $isComplete ? 'Complete' : 'Failure';

        if(
            isset($task['on' . $event], $definitions['on' . $event]) 
            && is_callable($definitions['on' . $event])
        ){
            $definitions['on' . $event]($task);
        }

        if(isset($task['pingOn' . $event], $definitions['pingOn' . $event])){
            self::$http ??= Kernel::resolve(Kernel::SERVICE_HTTP_CLIENT, false);

            $output .= (($event === 'Failure') ? "Failure ping " : "Completed ping ");
            
            self::$http->requestAsync('POST', $definitions['pingOn' . $event], [
                'body' => $task
            ])->then(function(ResponseInterface $res) use(&$output){
                $output .= "succeeded: ";
                $output .=  $res->getStatusCode() . "\n";
            })->catch(function(Throwable $e) use(&$output){
                $output .= "failed: ";
                $output .= $e->getMessage() . "\n";
            })->error(function(Throwable $e) use(&$output){
                $output .= "error: ";
                $output .= $e->getMessage() . "\n";
            });
        }
    }

    /**
     * Executed cron jobs class method.
     * 
     * @param string $controller task controller handler.
     * @param string &$output Log line passed by reference.
     * 
     * @return bool Return true on success, false on failure.
     */
    private function callTask(string $controller, string &$output = ''): bool
    {
        [$namespace, $method] = explode('::', $controller);

        $reflector = new ReflectionClass($namespace);
        $isConsole = $reflector->isSubclassOf(AbstractConsole::class);

        if (!$reflector->isSubclassOf(AbstractController::class) && !$isConsole) {
            $output .= "Class {$namespace} is not a subclass of " 
                . AbstractController::class . " or " 
                . AbstractConsole::class . ".\n";

            return false;
        }

        if (!$reflector->hasMethod($method)) {
            $output .= "Method {$method} does not exist in class {$namespace}.\n";
            return false;
        }

        $caller = $reflector->getMethod($method);

        if(!$caller->isPublic() || $caller->isAbstract()){
            $output .= "Unable to call method {$method}.\n";
            return false;
        }

        $response = match(true){
            $caller->isStatic() 
                => $caller->invoke(null),
            $isConsole && $method === 'run'
                => $caller->invoke($reflector->newInstance(), $this->input->getArray()),
            default 
                => $caller->invoke($reflector->newInstance())
        };

        $output .= "Job was executed with response: " 
            . var_export($response, true) . "\n";

        return true;
    }

    /**
     * Create or update cron task commands.
     * 
     * @param bool $force Force update cron lock file.
     * 
     * @return int Return status code.
     */
    private function createCommands(bool $force = false): int 
    {
        $created = (new TaskScheduler())->create($force);

        if($force){
            if($created){
                Terminal::writeln('Task services has been created successfully.', 'green');
                return STATUS_SUCCESS;
            }
            
            Terminal::writeln('Failed to create task services.', 'red');
        }

        return $created ? STATUS_SUCCESS : STATUS_ERROR;
    }

    /**
     * Log the execution outputs and error logs.
     *
     * @param array $logger The execution outputs to log.
     * 
     * @return void
     */
    private static function logOutputs(array $logger): void 
    {
        foreach ($logger as $context => $list) {
            foreach ($list as $destination => $contents) {
                $content = trim(implode(PHP_EOL, $contents));

                if (empty($content)) {
                    continue;
                }

                if ($context === 'outputs') {
                    $dirname = dirname($destination);

                    if(!make_dir($dirname) && !is_dir($dirname)){
                        continue;
                    }

                    Filesystem::write($destination, $content, LOCK_EX);
                } elseif ($context === 'logs') {
                    Logger::tryDispatch($destination, $content);
                }

                uwait(0.001);
            }
        }
    }

    /**
     * Set the output message header.
     * 
     * @param class-string $controller The execution controller class name. 
     * @param string $description The output description.
     * 
     * @return string Return the output message header.
     */
    private static function setCronOutputHead(
        string $controller, 
        string $description, 
        ?string $body = null
    ): string 
    {
        if($body !== null){
            return sprintf(
                "Task Execution Output:\nController: %s\nDescription: %s\nContent Body: %s\n",
                $controller,
                $description,
                $body
            );
        }

        $description = ($description === '') ? 'Task Execution' : $description;
        
        return Text::card(sprintf("%s\n%s\n%s",
            $controller,
            $description,
            "Current Time: " . Time::now()->format('Y-m-d H:i:s'),
        ), 2) . PHP_EOL;  
    }
}