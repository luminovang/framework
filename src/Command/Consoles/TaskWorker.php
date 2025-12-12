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
use Luminova\Luminova;
use Luminova\Config\Env;
use Luminova\Logger\Logger;
use Luminova\Logger\LogLevel;
use Luminova\Command\FileTail;
use Luminova\Command\Terminal;
use Luminova\Storage\Filesystem;
use Luminova\Command\Utils\Text;
use Luminova\Command\Utils\Color;
use Luminova\Base\AbstractTaskQueue;
use function Luminova\Funcs\make_dir;
use Luminova\Base\Cli\AbstractConsole;
use Luminova\Exceptions\RuntimeException;

class TaskWorker extends AbstractConsole 
{
    /**
     * {@inheritdoc}
     */
    protected string $group = 'task';

    /**
     * {@inheritdoc}
     */
    protected string $name = 'TaskWorker';

    /**
     * Task object.
     *
     * @var AbstractTaskQueue|null $task
     */
    private ?AbstractTaskQueue $task = null;

    /**
     * {@inheritdoc}
     */
    protected array|string $usages = [
        'php novakit task:init --help',
        'php novakit task:deinit --help',
        'php novakit task:run --help',
        'php novakit task:listen --help',
        'php novakit task:tail --help',
        'php novakit task:list --help',
        'php novakit task:info --help',
        'php novakit task:queue --help',
        'php novakit task:delete --help',
        'php novakit task:purge --help',
        'php novakit task:pause --help',
        'php novakit task:status --help',
        'php novakit task:resume --help',
        'php novakit task:retry --help',
        'php novakit task:sig --help',
        'php novakit task:export --help'
    ];

    /**
     * {@inheritdoc}
     */
    public function run(?array $params = null): int
    {
        Env::set('throw.cli.exceptions', 'true');

        $failed = false;
        $name = trim($this->input->getName() ?: '');
        ob_start();

        try {
            $runCommand = match($name){
                'task:init'       => $this->taskTable(),
                'task:deinit'     => $this->taskTable(true),
                'task:queue'      => $this->taskEnqueue(),
                'task:list'       => $this->taskList(),
                'task:info'       => $this->taskInfo(),
                'task:delete'     => $this->taskDelete(),
                'task:purge'      => $this->taskPurge(),
                'task:pause'      => $this->taskPause(),
                'task:resume'     => $this->taskResume(),
                'task:retry'      => $this->taskRetry(),
                'task:status'     => $this->taskStatus(),
                'task:run'        => $this->taskRun(),
                'task:tail', 'task:listen'     => $this->taskTail(),
                'task:sig'        => $this->taskSignal(),
                'task:export'     => $this->taskExport(),
                default           => 'unknown'
            };
        }catch(Throwable $e){
            $runCommand = STATUS_ERROR;
            $failed = true;
            echo "Error [{$e->getCode()}]: {$e->getMessage()}\n";

            $this->task ??= $this->getTaskInstance();

            if($this->task instanceof AbstractTaskQueue){
                try{
                    if(!$this->task->isInitialized()){
                        echo sprintf(
                            "Task queue \"%s\" does not appear to be initialized.\n" .
                            "To initialize, run:\n" .
                            "  \"php novakit task:init\"\n" .
                            "If the issue persists, try resetting:\n" .
                            "  \"php novakit task:deinit && php novakit task:init\"\n",
                            $this->task::class
                        );
                    }
                }catch(Throwable $err){
                    echo sprintf(
                        "Task database check failed [%d]: %s\n" . 
                        "Ensure the database connection is correctly configured and accessible.\n",
                        $err->getCode(),
                        $err->getMessage()
                    );
                }

                $this->task->close();
            }
        }

       $this->logOutput(trim(ob_get_clean() ?: ''), $failed);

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
     * Create and return the task queue instance.
     *
     * @param bool $isRunner Whether the caller is the background runner.
     *
     * @return AbstractTaskQueue|null The task queue instance, or null if it cannot be created.
     */
    private function getTaskInstance(bool $isRunner = false): ?AbstractTaskQueue
    {
        $error = static function (string $message) use ($isRunner): null {
            if ($isRunner) {
                echo $message . PHP_EOL;
            } else {
                Terminal::error($message);
            }

            return null;
        };

        $class = '\\' . ltrim(
            $this->input->getAnyOption('class', 'c', 'App\\Tasks\\TaskQueue'),
            '\\'
        );

        if (!class_exists($class)) {
            $normalized = '\\App\\Tasks\\' . ltrim($class, '\\');

            if (!class_exists($normalized)) {
                return $error(sprintf(
                    'Invalid or missing task class: [%s]. Cannot proceed.',
                    $class
                ));
            }

            $class = $normalized;
        }

        /**
         * @var object $task
         */
        $task = new $class();

        if (!$task instanceof AbstractTaskQueue) {
            return $error(sprintf(
                'Class [%s] must extend %s to manage tasks.',
                $class,
                AbstractTaskQueue::class
            ));
        }

        $task->mode = 'cli';
        $task->returnAsTaskModel = false;
        $task->setCommandInput($this->input);

        return $task;
    }

    /**
     * Command: 
     *  - Create: php novakit task:init -c=App\\Tasks\\Test
     *  - Drop:   php novakit task:deinit -c=App\\Tasks\\Test
     */
    private function taskTable(bool $isDrop = false): int 
    {
        $this->task = $this->getTaskInstance();

        if(!$this->task instanceof AbstractTaskQueue){
            return STATUS_ERROR;
        }

        if ($isDrop) {
            if ($this->task->deinit()) {
                $this->task->close();
                Terminal::writeln('Task table was dropped successfully.', 'green');
                return STATUS_SUCCESS;
            }

            $this->task->close();
            Terminal::writeln('Nothing was dropped. Task table may not exist.', 'yellow');
            return STATUS_ERROR;
        }

        if ($this->task->init()) {
            $this->task->close();
            Terminal::writeln('Task table was created successfully.', 'green');
            return STATUS_SUCCESS;
        }

        $this->task->close();
        Terminal::writeln('No changes made. Task table may already exist.', 'yellow');
        return STATUS_ERROR;
    }

    /**
     * Command: 
     *  - Queue: php novakit task:queue \
     *      -t=App\\Utils\\Test@method \
     *      -a='[true, 1, "foo"]'
     *      -p=1
     *      -s=now + 5
     * 
     * php novakit task:queue -t=App\Controllers\Http\HomeController::testRun -a=[30]
     */
    private function taskEnqueue(): int 
    {
        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $result = 0;
        $handler = $this->input->getAnyOption('task', 't', null);
        $isBatch = false;

        if (!$handler) {
            $tasks = $this->task->getStagedTasks();

            if(!$tasks || $tasks === []){
                $this->task->close();
                Terminal::error('Missing task handler. Use -h=<Class@method>, static method -h=<Class::method> or -h=functionName.');
                return STATUS_ERROR;
            }

            $isBatch = true;
            $result = $this->task->batchEnqueue($tasks);
        }else{
            $priority = (int) $this->input->getAnyOption('priority', 'p', 0);
            $retries = (int) $this->input->getAnyOption('retries', 'r', 0);
            $schedule = $this->input->getAnyOption('schedule', 's', null);
            $forever = $this->input->getAnyOption('forever', 'f', null);
            $forever = ($forever === null) ? null : (int) $forever;
            $rawArgs = $this->input->getAnyOption('args', 'a', '[]');

            if($forever !== null && $forever < 5){
                Terminal::error("The --forever interval must be at least 5 minutes. Given: {$forever}");
                return STATUS_ERROR;
            }

            $arguments = [];

            if ($rawArgs !== '[]') {
                if (is_string($rawArgs)) {
                    $arguments = json_validate($rawArgs) 
                        ? json_decode($rawArgs, true, flags: JSON_BIGINT_AS_STRING) 
                        : [];
                } elseif (is_array($rawArgs)) {
                    $arguments = $rawArgs;
                }
            }

            if($arguments !== [] && !is_array($arguments)){
                Terminal::error(
                    "Invalid JSON argument --args. Expected a valid json task structure"
                );
                return STATUS_ERROR;
            }

            $result = $this->task->enqueue(
                $handler, 
                $arguments, 
                $schedule, 
                $priority, 
                $forever,
                $retries
            );
        }

        $this->task->close();

        if ($result === -0) {
            Terminal::writeln("Handler [$handler] is not allowed or invalid.", 'red');
            return STATUS_ERROR;
        }

        if ($result) {
            Terminal::writeln($isBatch 
                    ? "[$result] task(s) was queued successfully."
                    : "Task was queued successfully with ID: #{$result} Handler: [$handler].", 
                'green'
            );
            return STATUS_SUCCESS;
        }

        Terminal::writeln("Task could not be queued. Check handler and arguments.", 'yellow');
        return STATUS_ERROR;
    }

    /**
     * Command:
     *  - php novakit task:list \
     *      -c=App\\Tasks\\Test \
     *      -o=0 \
     *      -l=25 \
     *      -s=pending
     */
    private function taskList(): int 
    {
        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $offset = (int) $this->input->getAnyOption('offset', 'o', 0);
        $limit  = $this->input->getAnyOption('limit', 'l', null);
        $status = $this->input->getAnyOption('status', 's', AbstractTaskQueue::ALL);

        $result = $this->task->list(
            $status, 
            ($limit !== null) ? (int) $limit : null, 
            $offset,
            true
        );

        if (!$result) {
            $this->task->close();
            Terminal::writeln('No tasks found for the given status or range.', 'yellow');
            return STATUS_ERROR;
        }

        $rows = [];

        foreach ($result['tasks'] as $item) {
            $class = $this->task->getClosure($item['handler'] ?? '');

            if($class){
                $handler = "{$class}@anonymous";
            }else{
                $handler = ($item['handler'] ?? '-');
            }

            $rows[] = [
                '#'         => $item['id'] ?? '-',
                'Handler'   => $handler,
                'Status'    => $item['status'] ?? '-',
                'Try'       => $item['attempts'] ?? '0',
                'Prio'      => $item['priority'] ?? '0',
                'Freq'      => $item['forever'] ?: 'ONCE',
                'Created'   => $item['created_at'] ?? '-',
                'Updated'   => $item['updated_at'] ?? '-',
            ];
        }

        $this->task->close();

        Terminal::writeln(Color::fgCyan('Group') . ': ' . $this->task->getGroup());
        Terminal::writeln(Color::fgCyan('Class') . ': ' . $this->task::class, 'green');
        Terminal::writeln("Total tasks: ({$result['count']} of {$result['total']})");
        Terminal::write(
            Terminal::table($rows, headerColor: 'yellow')
        );

        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:list \
     *      -c=App\\Tasks\\Test \
     *      -i=0 \
     *      -s=pending
     */
    private function taskStatus(): int 
    {

        $id = (int) $this->input->getAnyOption('id', 'i', null);
        $status = $this->input->getAnyOption('status', 's', null);

        if (!$id) {
            Terminal::error('Missing task ID. Use -i=<id> to specify the task.');
            return STATUS_ERROR;
        }

        if (!$status) {
            Terminal::error('Missing status. Use -s=<status> to provide a new status value.');
            return STATUS_ERROR;
        }

        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $updated = $this->task->status($id, $status);
        $this->task->close();

        if (!$updated) {
            Terminal::writeln("Failed to update task #$id to status [$status].", 'red');
            return STATUS_ERROR;
        }

        Terminal::writeln("Task #$id status updated to [$status].", 'green');
        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:info \
     *      -c=App\\Tasks\\Test \
     *      -i=34
     */
    private function taskInfo(): int
    {
        $id = (int) $this->input->getAnyOption('id', 'i', 0);

        if ($id < 1) {
            Terminal::error('Invalid or missing task ID. Use -i=<task_id>.');
            return STATUS_ERROR;
        }

        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $row = $this->task->get($id);
        $this->task->close();

        if (!$row) {
            Terminal::writeln("Task with ID [$id] not found.", 'yellow');
            return STATUS_ERROR;
        }

        $rows = [];
        foreach ($row as $key => $value) {
            if($key === 'outputs'){
                continue;
            }

            if($key === 'handler'){
                $class = $this->task->getClosure($value ?? '');

                if($class){
                    $value = "{$class}@anonymous";
                }
            }

            $rows[] = [
                'Field' => $this->getColumnName($key),
                'Value' => is_array($value) 
                    ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_BIGINT_AS_STRING) 
                    : $value ?? '-'
            ];
        }

        Terminal::write(Terminal::table(
            data: $rows,
            headerColor: 'green',
            shouldRetainNewlines: true
        ));

        $outputs = $row['outputs'] ?? null;

        if ($outputs) {
            $content = json_decode($outputs, true);
            $this->writeBlock('Task Execution Result', $content['response'] ?? null, 'green');
            $this->writeBlock('Task Execution Output', $content['output'] ?? null, 'yellow');
        }

        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:delete \
     *      -c=App\\Tasks\\Test \
     *      -i=42
     */
    private function taskDelete(): int
    {
        $id = (int) $this->input->getAnyOption('id', 'i', 0);

        if ($id < 1) {
            Terminal::error('Invalid or missing task ID. Use -i=<task_id>.');
            return STATUS_ERROR;
        }

        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        if (!$this->task->delete($id)) {
            $this->task->close();
            Terminal::writeln("Task with ID [$id] could not be deleted or does not exist.", 'yellow');
            return STATUS_ERROR;
        }

        $this->task->close();
        Terminal::writeln("Task with ID [$id] has been deleted.", 'green');
        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:purge \
     *      -c=App\\Tasks\\Test \
     *      -s=completed
     */
    private function taskPurge(): int
    {
        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $status = $this->input->getAnyOption('status', 's', AbstractTaskQueue::ALL);
        $count = $this->task->purge($status);

        if ($count === 0) {
            $this->task->close();
            Terminal::writeln("No tasks matched for purging with status [$status].", 'yellow');
            return STATUS_ERROR;
        }

        $this->task->close();
        Terminal::writeln("Purged $count task(s) with status [$status].", 'green');
        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:pause -c=App\\Tasks\\Test -i=42
     */
    private function taskPause(): int
    {
        $id = (int) $this->input->getAnyOption('id', 'i', 0);

        if ($id < 1) {
            Terminal::error('Missing or invalid task ID.');
            return STATUS_ERROR;
        }

        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        if (!$this->task->pause($id)) {
            $this->task->close();
            Terminal::writeln("Task ID [$id] could not be paused or doesn't exist.", 'yellow');
            return STATUS_ERROR;
        }

        $this->task->close();
        Terminal::writeln("Task ID [$id] has been paused.", 'green');
        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:resume -c=App\\Tasks\\Test -i=42
     */
    private function taskResume(): int
    {
        $id = (int) $this->input->getAnyOption('id', 'i', 0);

        if ($id < 1) {
            Terminal::error('Missing or invalid task ID.');
            return STATUS_ERROR;
        }

        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            Terminal::error('Invalid task class.');
            return STATUS_ERROR;
        }

        if (!$this->task->resume($id)) {
            $this->task->close();
            Terminal::writeln("Task ID [$id] could not be resumed or isn't paused.", 'yellow');
            return STATUS_ERROR;
        }

        $this->task->close();
        Terminal::writeln("Task ID [$id] has been resumed.", 'green');
        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  - php novakit task:retry -c=App\\Tasks\\Test -i=42
     */
    private function taskRetry(): int
    {
        $id = (int) $this->input->getAnyOption('id', 'i', 0);

        if ($id < 1) {
            Terminal::error('Missing or invalid task ID.');
            return STATUS_ERROR;
        }

        $this->task = $this->getTaskInstance();

        if (!$this->task instanceof AbstractTaskQueue) {
            Terminal::error('Invalid task class.');
            return STATUS_ERROR;
        }

        if (!$this->task->retry($id)) {
            $this->task->close();
            Terminal::writeln("Task ID [$id] could not be retried.", 'yellow');
            return STATUS_ERROR;
        }

        $this->task->close();
        Terminal::writeln("Task ID [$id] has been marked for retry.", 'green');
        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  php novakit task:run \
     *      -c=App\\Tasks\\Test \
     *      -o=debug or -o=path/to/log.txt \
     *      -s=1000  # sleep in microseconds
     *      -l=5     # task batch limit
     *      --idle=10    # max idle loops before exit
     */
    private function taskRun(): int
    {
        $this->task = $this->getTaskInstance(true);

        if ($this->task instanceof AbstractTaskQueue) {
            $flock = $this->input->getAnyOption('flock-worker', 'f');

            if($flock){
                if($this->task->isLocked()){
                    return STATUS_SUCCESS;
                }

                $this->task->lock();
            }

            $sleep  = (int) $this->input->getAnyOption('sleep', 's', 100000);
            $limit  = $this->input->getAnyOption('limit', 'l');
            $rid = (int) $this->input->getAnyOption('id', 'i', 0);
            $idle   = (int) $this->input->getOption('idle', 10);

            $this->task->onComplete = static function(int $id, string $handler, string $status){
                $label = Color::style($handler, 'lightYellow');
                $spacing = Text::padding('', 10, Text::RIGHT);

                Terminal::writeln("  Task #[{$id}] {$label}{$spacing}{$status}");
            };

            try{
                $this->task->run(
                    $sleep, 
                    ($limit !== null) ? (int) $limit : null, 
                    $idle,
                    ($rid === 0) ? null : $rid
                );
            }catch(Throwable $e){
                throw $e;
            } finally{
                if($flock){
                    $this->task->unlock();
                }

                $this->task->close();
            }
        }

        return STATUS_SUCCESS;
    }

    /**
     * Command:
     *  php novakit task:tail \
     *      -c=App\\Tasks\\Test \
     *      --inotify (optional, requires inotify extension) \
     *      -ts=5 (optional, timeout seconds for inotify) \
     *      -tm=0 (optional, timeout microseconds for inotify)
     */
    private function taskTail(): int
    {
        $this->task = $this->getTaskInstance(true);

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $info = $this->task->getPathInfo('event');
        $taskNamespace = $this->task::class;

        if (!$info) {
            Terminal::writeln(sprintf(
                'Missing logging flag. Set "%s::$taskEventTailing = true".',
                $taskNamespace
            ), 'red');
            return STATUS_ERROR;
        }

        $filename = $info[1];
        $isInotify = $this->input->hasOption('inotify');
        $this->task = null;
        $tail = null;
 
        try{
            $tail = new FileTail(
                $filename, 
                $isInotify,
                $this->input->hasOption('json', 'j'),
                grep: $this->input->getAnyOption('grep', 'g', null),
                since: $this->input->getAnyOption('since', 's', null),
                exclude: $this->input->getAnyOption('exclude', 'x', null)
            );
        } catch(RuntimeException $e){
            Terminal::error("{$e->getMessage()}  Run command without --inotify option.");
        } catch(Throwable $e){
            Terminal::error("Task events log error: {$e->getMessage()}");
            return STATUS_ERROR;
        }

        $tail->onError(function(string $message, string $status): void {
            Terminal::writeln("Task log error: {$message}", 'red');
        })->onRotate(function(string $filename): void {
            Terminal::writeln("Log file rotated. Reopening...", 'yellow');
        })->onOpen(function(string $filename, string $mode) use ($taskNamespace): void {
            Terminal::writeln(sprintf(
                "Listening (%s): %s",
                $mode,
                $taskNamespace
            ));
            Terminal::writeln("File: {$filename}");
            Terminal::writeln('Press Ctrl+C to stop.', 'green');
            Terminal::newLine();
            Terminal::spinner();
        })->onOutput(function(string $line){
            Terminal::writeln($line);
        });

        $result = $tail->run(
            (int) $this->input->getAnyOption('wait', 'w', 200_000),
            (int) $this->input->getAnyOption('retry', 'r', 0)
        );

        if(!$result || $tail->hasError()){
            Terminal::error($tail->getError() ?: 'Unknown error occurred while listening to task events.');
            return STATUS_ERROR;
        }

        return STATUS_SUCCESS;
    }

    /**
     * Stop Command:
     *  php novakit task:sig \
     *      -c=App\\Tasks\\Test \
     *      -s
     * 
     * Resume Command:
     *  php novakit task:sig \
     *      -c=App\\Tasks\\Test \
     */
    private function taskSignal(): int 
    {
        $this->task = $this->getTaskInstance(true);

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $stop = $this->input->getAnyOption('stop-worker', 's');
        $resume = $this->input->getAnyOption('resume-worker', 'r');

        if(!$stop && !$resume){
            Terminal::writeln("Please specify either --stop-worker (-s) or --resume-worker (-r).", 'yellow');
            return STATUS_ERROR;
        }

        if($stop && $resume){
            Terminal::writeln("Cannot use --stop-worker and --resume-worker at the same time.", 'yellow');
            return STATUS_ERROR;
        }

        [$path, $filename] = $this->getSignalPath($this->task);

        if ($stop) {
            if (make_dir($path) && file_put_contents($filename, '1')) {
                Terminal::writeln("Worker stop signal created: {$filename}", 'green');
                return STATUS_SUCCESS;
            }

            Terminal::writeln("Failed to create stop signal file.", 'red');
            return STATUS_ERROR;
        }

        if ($resume) {
            if (is_file($filename) && unlink($filename)) {
                Terminal::writeln("Worker resume signal processed. Signal file removed.", 'green');
                return STATUS_SUCCESS;
            }

            Terminal::writeln("No signal file found to remove, or failed to delete.");
            return STATUS_ERROR;
        }

        return STATUS_ERROR;
    }

    /**
     * Export task.
     *
     * @return int
     */
    private function taskExport(): int 
    {
        $this->task = $this->getTaskInstance(true);

        if (!$this->task instanceof AbstractTaskQueue) {
            return STATUS_ERROR;
        }

        $dir = $this->input->getAnyOption('dir', 'd');

        if (!$dir) {
            Terminal::writeln("✖ No export path specified. Use --dir=path/to/file.txt", 'yellow');
            return STATUS_ERROR;
        }

        $status = $this->input->getAnyOption('status', 's', AbstractTaskQueue::ALL);
        $metadata = '';

        if ($this->task->export($status, $dir, $metadata)) {
            Terminal::writeln("✔ Tasks were successfully exported to: {$dir}", 'green');

            if (!empty($metadata)) {
                Terminal::writeln($metadata);
            }

            return STATUS_SUCCESS;
        }

        Terminal::writeln("✖ Failed to export tasks to: {$dir}", 'red');
        return STATUS_ERROR;
    }

    /**
     * Get signal file path from class or create custom.
     */
    private function getSignalPath(AbstractTaskQueue $task): array
    {
        $info = $task->getPathInfo('signal');

        if($info !== null){
            return $info;
        }

        $id = str_replace('\\', '_', $task::class);
        $path = Luminova::root("/writeable/locks/queues/");

        return [$path, "{$path}task_signal_{$id}.lock"];
    }

    /**
     * Write a styled block with optional JSON formatting.
     *
     * @param string $title Block title to print (styled).
     * @param string|array|null $value The value to print.
     * @param string $color Text color for the title.
     */
    protected function writeBlock(string $title, mixed $value, string $color): void
    {
        if ($value === null || $value === '') {
            return;
        }

        Terminal::writeln(Text::style($title, Text::FONT_BOLD | Text::FONT_UNDERLINE), $color);
        Terminal::newLine();

        $output = is_array($value) || is_object($value)
            ? json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            : (string) $value;

        Terminal::writeln($output);
    }

    /**
     * Resolve column name.
     *
     * @param string $column The column name.
     * 
     * @return string Return column title
     */
    private function getColumnName(string $column): string 
    {
        return match($column){
            'id'           => 'Task ID',
            'priority'     => 'Execution Priority',
            'attempts'     => 'Execution Attempts',
            'retries'      => 'Retry Limit',
            'forever'      => 'Recurring Interval (minutes)',
            'status'       => 'Task Status',
            'group_name'   => 'Task Group',
            'handler'      => 'Task Handler',
            'arguments'    => 'Handler Arguments',
            'signature'    => 'Task Signature (XXH3)',
            'outputs'      => 'Execution Outputs',
            'scheduled_at' => 'Scheduled Time',
            'created_at'   => 'Creation Time',
            'updated_at'   => 'Last Updated',
            default         => ucfirst($column)
        };
    }

    /**
     * Send output to file if specified otherwise discard.
     * 
     * @param string $output The output.
     */
    private function logOutput(string $output, bool $failed): void 
    {
        if($output === ''){
            return;
        }

        $logger = $this->input->getAnyOption('output', 'o');

        if (!$logger) {
            Terminal::writeln($output, $failed ? 'red' : null);
            return;
        }

        if (LogLevel::has($logger)) {
            if($failed && !LogLevel::isCritical($logger)){
                $logger = LogLevel::CRITICAL;
            }

            Logger::dispatch($logger, $output);
            return;
        } 
        
        if(($info = pathinfo($logger)) !== []){
            make_dir($info['dirname']);
            Filesystem::write($logger, $output, LOCK_EX);
            return;
        }
    }
}