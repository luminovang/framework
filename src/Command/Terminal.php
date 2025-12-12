<?php
declare(strict_types=1);
/**
 * Luminova Framework CLI Terminal class.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Command;

use \Closure;
use \Throwable;
use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Command\Novakit;
use Luminova\Http\Network\IP;
use Luminova\Security\Validation;
use Luminova\Exceptions\IOException;
use Luminova\Foundation\Error\Error;
use Luminova\Command\Consoles\Commands;
use Luminova\Command\Utils\{Text, Color};
use function Luminova\Funcs\{get_temp_file, list_to_array};
use Luminova\Exceptions\{RuntimeException, InvalidArgumentException};

/**
 * @see https://luminova.ng/docs/0.0.0/cli-tools/terminal-io-utility
 */
final class Terminal
{
    /**
     * Represents the standard output stream.
     * 
     * @var int STD_OUT
     */
    public const STD_OUT = 1;

    /**
     * Represents the standard error stream.
     * 
     * @var int STD_ERR
     */
    public const STD_ERR = 2;

    /**
     * Represents the standard input stream.
     * 
     * @var int STD_IN
     */
    public const STD_IN = 0;

    /**
     * Height of terminal visible window
     *
     * @var int|null $windowHeight
     */
    private static ?int $windowHeight = null;

    /**
     * Width of terminal visible window
     *
     * @var int|null $windowWidth
     */
    private static ?int $windowWidth = null;

    /**
     * About system information.
     *
     * @var array $session
     */
    private static array $session = [
        'metadata' => null,
        'ppid' => null,
        'model' => null,
        'name' => null,
        'id' => null,
    ];

    /**
     * Cached paths for resolved commands.
     *
     * @var array<string,?string> $paths
     */
    private static array $paths = [];

    /**
     * Is the readline library on the system.
     *
     * @var bool $isReadLine
     */
    public static bool $isReadLine = false;

    /**
     * Is last write a new line.
     *
     * @var bool $isNewLine
     */
    private static bool $isNewLine = true;

    /**
     * Is any write is new in line.
     *
     * @var bool $isPrintedNewline
     */
    private static bool $isPrintedNewline = false;

    /**
     * Flags to determine if color and ansi are supported 
     * based on different `STDOUT` and `STDERR` resource.
     *
     * @var array{colors:array{0:?bool,1:?bool},ansi:array{0:?bool,1:?bool}} $isSupported
     */
    private static array $isSupported = [
        'colors' => [
            0 => null, // stdin
            1 => null, // stdout
            2 => null  //stderr
        ],
        'ansi' => [
            0 => null, // stdin
            1 => null, // stdout
            2 => null  //stderr
        ]
    ];

    /**
     * STD string paths.
     * 
     * @var array<string,string> STDPATH
     */
    private const STDPATH = [
        'STDIN' => 'php://stdin',
        'STDOUT' => 'php://output',
        'STDERR' => 'php://stderr'
    ];

    /**
     * Input validations object.
     * 
     * @var Validation|null $validation;
     */
    private static ?Validation $validation = null;

    /**
     * Command is initialized.
     * 
     * @var bool $isInitialized;
     */
    private static bool $isInitialized = false;

    /**
     * Private constructor to prevent direct instantiation.
     *
     * Use `Terminal::init()` if manual initialization is needed.
     */
    private function __construct(){}

    /**
     * Initialize the terminal instance for CLI operations.
     *
     * - Sets up standard input/output streams.
     * - Detects whether `readline` extension is available.
     * - Checks for color support in the terminal output.
     *
     * Subsequent calls to this method have no effect once initialization is complete.
     *
     * @return void
     *
     * @example - Manual initialization:
     * ```php
     * Terminal::init();
     * ```
     */
    public static function init(): void
    {
        if(self::$isInitialized){
            return;
        }

        self::$isReadLine = extension_loaded('readline');

        Runtime::defineStandardStreams();
        self::isColorSupported(self::STD_OUT);

        self::$isInitialized = true;
    }

    /**
     * Display an error message box in the console.
     * 
     * The message is formatted as a block with a default red background and white text.
     *
     * @param string $text The error message to display.
     * @param string|null $foreground Optional text color (default: white).
     * @param string|null $background Optional background color (default: red).
     * @param int|null $width Optional width of the block (default: auto).
     *
     * @return void
     * 
     * @example - Example:
     * ```php
     * Terminal::error("Something went wrong!");
     * ```
     * 
     * @see self::exception()
     */
    public static function error(
        string $text, 
        ?string $foreground = 'white', 
        ?string $background = 'red',
        ?int $width = null
    ): void
    {
        self::card($text, self::STD_ERR, $foreground, $background, $width);
    }

    /**
     * Renders an exception and its stack trace in the CLI.
     *
     * Displays the exception message, class, source location, and formatted
     * stack trace. Previous exceptions are rendered separately when present.
     *
     * @param Throwable $e The exception to display.
     *
     * @return void
     */
    public static function exception(Throwable $e): void
    {
        self::error(Error::prettify($e->getMessage()));
        self::newLine();

        self::writeln('Class: ' . Color::apply(
            $e::class,
            Text::FONT_BOLD,
            'red'
        ), stream: self::STD_ERR);

        self::writeln('File: ' . Color::style(
            Luminova::toDisplayPath($e->getFile()),
            'green'
        ), stream: self::STD_ERR);

        self::writeln('Line: ' . Color::style(
            (string) $e->getLine(),
            'green'
        ), stream: self::STD_ERR);

        self::newLine();
        self::writeln(
            Color::apply('Stack trace:', Text::FONT_BOLD),
            stream: self::STD_ERR
        );

        foreach ($e->getTrace() as $index => $frame) {
            $file = isset($frame['file'])
                ? Luminova::toDisplayPath($frame['file'])
                : '[internal function]';

            $line = $frame['line'] ?? null;
            $location = $line !== null ? "{$file}:{$line}" : $file;

            $class = $frame['class'] ?? '';
            $type = $frame['type'] ?? '';
            $function = $frame['function'] ?? '{main}';

            self::writeln(sprintf(
                '  #%d %s %s%s%s()',
                $index,
                Color::style($location, 'green'),
                $class,
                $type,
                $function
            ), stream: self::STD_ERR);
        }

        self::writeln(sprintf(
            '  #%d {main}',
            count($e->getTrace())
        ), stream: self::STD_ERR);

        if (
            ($previous = $e->getPrevious()) !== null
            && $previous !== $e
            && $previous->getFile() !== $e->getFile()
            && $previous->getLine() !== $e->getLine()
        ) {

            self::newLine();
            self::writeln(Color::apply(
                'Caused by:',
                Text::FONT_BOLD,
                'yellow'
            ), stream: self::STD_ERR);

            self::exception($previous);
        }
    }

    /**
     * Display a success message box in the console.
     * 
     * The message is formatted as a block with a default green background and white text.
     *
     * @param string $text The success message to display.
     * @param string|null $foreground Optional text color (default: white).
     * @param string|null $background Optional background color (default: green).
     * @param int|null $width Optional width of the block (default: auto).
     *
     * @return void
     * 
     * @example - Example:
     * ```php
     * Terminal::success("Operation completed successfully!");
     * ```
     */
    public static function success(
        string $text, 
        ?string $foreground = 'white', 
        ?string $background = 'green',
        ?int $width = null
    ): void
    {
        self::card($text, self::STD_OUT, $foreground, $background, $width);
    }

    /**
     * Display an informational message in the console.
     * 
     * By default, the text is displayed with a blue foreground and no background.
     *
     * @param string $text The message to display.
     * @param string|null $foreground Optional foreground color (default: blue).
     * @param string|null $background Optional background color (default: none).
     * @param int|null $width Optional width of the block (default: auto).
     *
     * @return void
     * 
     * @example - Example:
     * ```php
     * Terminal::info("Server is starting...");
     * ```
     */
    public static function info(
        string $text, 
        ?string $foreground = 'blue', 
        ?string $background = 'cyan',
        ?int $width = null
    ): void
    {
        self::card($text, self::STD_OUT, $foreground, $background, $width);
    }

    /**
     * Write a line to the given stream (default: STDOUT) and append a newline.
     *
     * Applies ANSI colors when supported by the target stream.
     * If the previous output did not end with a newline, one is added before writing.
     *
     * @param string $text The text to write.
     * @param string|null $foreground Optional foreground color name.
     * @param string|null $background Optional background color name.
     * @param int|resource $stream Target stream or stream identifier 
     *        (e.g. `Terminal::STD_OUT`, `STDERR`, or custom resource).
     * @param bool $closeHandler Whether to close non-standard streams after writing.
     *
     * @return void
     *
     * @example - Example:
     * ```php
     * Terminal::writeln('Hello, World!', 'green');
     * ```
     */
    public static function writeln(
        string $text = '', 
        ?string $foreground = null, 
        ?string $background = null,
        int $stream = self::STD_OUT,
        bool $closeHandler = true
    ): void
    {
        if(($foreground || $background) && self::isColorSupported($stream)){
            $text = Color::style($text, $foreground, $background);
        }

        if (!self::$isNewLine && !str_starts_with($text, PHP_EOL)) {
            $text = PHP_EOL . $text;
        }

        self::fwrite($text . PHP_EOL, $stream, $closeHandler);
        self::$isNewLine = true;
    }

    /**
     * Write text to the given stream (default: STDOUT) without appending a newline.
     *
     * Applies ANSI colors when supported. Marks the output as not ending with a newline,
     * so the next `writeln()` may prepend one.
     *
     * @param string $text The text to write.
     * @param string|null $foreground Optional foreground color name.
     * @param string|null $background Optional background color name.
     * @param int|resource $stream Target stream or stream identifier.
     * @param bool $closeHandler Whether to close non-standard streams after writing.
     *
     * @return void
     *
     * @example - Example:
     * ```php
     * Terminal::write('Loading...', 'yellow');
     * ```
     *
     * > **Note:** 
     * > The underlying stream may be closed automatically after writing (see `fwrite()` for details).
     */
    public static function write(
        string $text = '', 
        ?string $foreground = null, 
        ?string $background = null,
        int $stream = self::STD_OUT,
        bool $closeHandler = true
    ): void
    {
        if(($foreground || $background) && self::isColorSupported($stream)){
            $text = Color::style($text, $foreground, $background);
        }

        self::fwrite($text, $stream, $closeHandler);
    }

    /**
     * Output text using `echo` (bypasses stream handling).
     *
     * Applies ANSI colors when supported by the current environment.
     * Does not append a newline and does not manage stream state.
     *
     * @param string $text The text to print.
     * @param string|null $foreground Optional foreground color name.
     * @param string|null $background Optional background color name.
     *
     * @return void
     *
     * @example - Example:
     * ```php
     * Terminal::print('Processing...', 'cyan');
     * ```
     */
    public static function print(
        string $text, 
        ?string $foreground = null, 
        ?string $background = null
    ): void
    {
        if (($foreground || $background) && self::isColorSupported()) {
            $text = Color::style($text, $foreground, $background);
        }

        echo $text;
        self::isNewline($text);
        //self::$isNewLine = self::isNewline($text);
    }

    /**
     * Write raw text to a stream.
     *
     * In CLI mode, the text is written using `fwrite()` to the resolved stream.
     * In non-CLI environments, falls back to `echo`.
     *
     * By default, non-standard streams (e.g. file handles or pipes) are closed
     * after writing to prevent resource leaks. Standard streams (STDOUT, STDERR, STDIN)
     * and TTY streams are never closed.
     *
     * @param string $text The text to write.
     * @param int|resource|string $handler Stream identifier, resource, or path.
     * @param bool $closeHandler Whether to close non-standard streams after writing.
     *
     * @return void
     *
     * @see self::write()   For colored output without newline.
     * @see self::writeln() For colored output with newline.
     * @see self::print()   For direct `echo` output.
     *
     * @example - Example:
     * ```php
     * Terminal::fwrite("Log message\n", STDERR);
     * ```
     */
    public static function fwrite(string $text, mixed $handler = self::STD_OUT, bool $closeHandler = true): void
    {
        if (!Runtime::isCommand()) {
            echo $text;
            return;
        }

        $handler = self::getStd($handler);
        fwrite($handler, $text);

        if (
            $closeHandler
            && is_resource($handler)
            && !in_array($handler, [STDOUT, STDERR, STDIN], true)
            && !@stream_isatty($handler)
        ) {
            @fclose($handler);
        }

        self::isNewline($text);
        //self::$isNewLine = self::isNewline($text);
    }

    /**
     * Displays a countdown timer in the console.
     * 
     * This method shows a countdown with a custom message, 
     * or prompts the user to press any key to continue if the timer is 0 or negative.
     *
     * @param int $seconds Number of seconds to wait before continuing (default: 0).
     * @param string $pattern Message pattern displayed during the countdown (default: 'Waiting...(%d seconds)'). 
     *                        Use '%d' as a placeholder for the remaining seconds.
     *
     * @return void
     *
     * > **Note:** 
     * > - The console screen will be cleared during the countdown.
     * > - If $seconds is less than 1, it displays 'Press any key to continue...' and waits for input.
     *
     * @example - Simple countdown:
     * ```php
     * Terminal::waiting(5);
     * ```
     *
     * @example - Custom message pattern:
     * ```php
     * Terminal::waiting(3, 'Hold on... %d sec remaining');
     * ```
     */
    public static function waiting(
        int $seconds = 0, 
        string $pattern = 'Waiting...(%d seconds)'
    ): void
    {
        if ($seconds <= 0) {
            self::writeln('Press any key to continue...');
            self::input();
            return;
        }

        for ($time = $seconds; $time > 0; $time--) {
            self::fwrite(sprintf("\r{$pattern}", $time));
            uwait(1);
            self::clear();
        }

        self::fwrite(sprintf("\r{$pattern}"));
    }

    /**
     * Pauses execution for a specified number of seconds, optionally clearing the screen during the freeze.
     *
     * @param float|int $seconds Number of seconds to pause execution (default: 10).
     * @param bool $clear Whether to clear the console screen during the freeze (default: true).
     *
     * @return void
     *
     * @example - Pause without clearing screen:
     * ```php
     * Terminal::freeze(5, false);
     * ```
     *
     * @example - Pause with screen cleared every second:
     * ```php
     * Terminal::freeze(3, true);
     * ```
     */
    public static function freeze(float|int $seconds = 1, bool $clear = true): void
    {
        if ($clear) {
            self::clear();
            for ($time = 0; $time < $seconds; $time++) {
                uwait(1);
                self::clear();
                flush();
            }

            return;
        }

        uwait($seconds);
    }

    /**
     * Displays a rotating spinner animation in the CLI.
     *
     * The spinner cycles through a set of characters to create a simple loading animation.
     * You can customize the spinner frames, the number of rotations, the speed, and
     * optionally execute a callback or print "Done!" when finished.
     *
     * @param array<int,string> $spinners Characters representing each frame of the spinner animation.
     *                                    Default: ['-', '\', '|', '/'].
     * @param int $spins Number of full rotations through the spinner array (default: 10).
     * @param float|int $sleep Delay in seconds between frames to control animation speed (default: 0.1s).
     * @param (Closure():void)|bool|null $onComplete Callback or flag executed after completion.
     *        - If `true`, prints "Done!\n".
     *        - If a `Closure`, executes the callback.
     *        - If `null`, does nothing.
     *
     * @return void
     *
     * @example - Basic spinner:
     * ```php
     * Terminal::spinner();
     * ```
     *
     * @example - Custom spinner frames and speed:
     * ```php
     * Terminal::spinner(
     *     spinners: ['⠁','⠂','⠄','⡀','⢀','⠠','⠐','⠈'],
     *     spins: 20,
     *     sleep: 50000
     * );
     * ```
     *
     * @example - Spinner with a completion callback:
     * ```php
     * Terminal::spinner(onComplete: function() {
     *     echo "Task completed!\n";
     * });
     * ```
     */
    public static function spinner(
        array $spinners = ['-', '\\', '|', '/'], 
        int $spins = 10, 
        float|int $sleep = 0.1, 
        Closure|bool|null $onComplete = null
    ): void 
    {
        $count = count($spinners);
        $iterations = $count * $spins;

        for ($i = 0; $i < $iterations; $i++) {
            $current = $spinners[$i % $count];
            self::fwrite("\r$current");
            flush();
            uwait($sleep);
        }
         
        self::fwrite("\r \r");

        if ($onComplete === true) {
            self::fwrite("\rDone!\n");
            return;
        }

        if ($onComplete instanceof Closure) {
            $onComplete();
        }
    }

    /**
     * Displays a progress bar in the console for a given step out of a total.
     *
     * @param int|false $step Current step of the progress (1-based). 
     *              Set to `false` to mark completion.
     * @param int $steps Total number of steps for the progress (default: 10).
     * @param bool $beep Whether to beep when progress completes (default: true).
     *
     * @return float|int Returns the completion percentage (0-100). Returns 100 if completed.
     *
     * @example - Basic usage:
     * ```php
     * for ($i = 1; $i <= 10; $i++) {
     *     Terminal::progress($i, 10);
     *     uwait(0.2);
     * }
     * ```
     *
     * @example - Mark as complete manually:
     * ```php
     * Terminal::progress(false, 10); // prints 100% completion bar
     * ```
     */
    public static function progress(
        int|bool $step = 1, 
        int $steps = 10, 
        bool $beep = true
    ): float|int
    {
        $percent = 100;
        if ($step === false || $step >= $steps) {
            self::fwrite("\r" . self::applyAnsi('[##########] 100%', '32m') . "\n");
        }else{
            $step = max(0, $step);
            $steps = max(1, $steps);
            $percent = min(100, max(0, ($step / $steps) * 100));

            $barWidth = (int) round($percent / 10);
            $progressBar = '[' . str_repeat('#', $barWidth) . str_repeat('.', 10 - $barWidth) . ']';
            $progressText = sprintf(' %3d%%', $percent);
            self::fwrite("\r" . self::applyAnsi($progressBar, '32m') . $progressText);
        }

        flush();
        if($beep && $percent >= 100){
            self::beeps(1);
        }
        
        return $percent;
    }

    /**
     * Displays a progress bar and executes optional callbacks at each step and upon completion.
     *
     * Handles iteration internally and provides hooks for progress and finish events.
     * Useful for visual feedback during long-running tasks.
     *
     * @param int $limit Total number of progress steps.
     * @param Closure|null $onFinish Optional callback executed once when progress reaches 100%.
     * @param Closure|null $onProgress Optional callback executed on each progress step with the current percentage.
     * @param bool $beep Whether to emit a beep upon completion (default: true).
     *
     * @return void
     *
     * @example - Simple usage:
     * ```php
     * Terminal::watcher(5);
     * ```
     *
     * @example - With progress callback:
     * ```php
     * Terminal::watcher(10, onProgress: function(int $percent) {
     *     echo "Progress: $percent%\n";
     * });
     * ```
     *
     * @example - With finish callback:
     * ```php
     * Terminal::watcher(10, onFinish: function() {
     *     echo "Task completed!\n";
     * });
     * ```
     */
    public static function watcher(
        int $limit, 
        ?Closure $onFinish = null, 
        ?Closure $onProgress = null, 
        bool $beep = true
    ): void 
    {
        for ($step = 0; $step <= $limit; $step++) {
            $progress = self::progress($step, $limit, $beep);

            if ($onProgress instanceof Closure) {
                $onProgress($progress);
            }

            uwait(0.1); 
            if ($progress >= 100) {
                break;
            }
        }

        if ($onFinish instanceof Closure) {
            $onFinish();
        }
    }

    /**
     * Prompt the user to type input with optional validation and selectable options.
     *
     * You can optionally pass an array of options to suggest possible values.
     * Each option can also have a color if supported (e.g., `['green' => 'YES', 'red' => 'NO']`).
     * Validation rules can restrict allowed values or be disabled entirely.
     *
     * @param string $message The message to prompt the user with.
     * @param array<string|int,string|int> $options Optional list of suggested options.
     * @param string|bool|null $validations Optional validation rules:
     *      - null (default): automatically uses required|in_array(options)
     *      - false: disables validation
     *      - string: custom validation rules
     * @param bool $silent Whether to suppress validation failure messages (default: false)
     *
     * @return string Returns the user's input after validation.
     * @see self::input()
     * @see self::read()
     *
     * @example - Basic usage:
     * ```php
     * $name = Terminal::prompt('Enter your name');
     * ```
     *
     * @example - With options and color:
     * ```php
     * $answer = Terminal::prompt(
     *     'Do you want to continue?', 
     *     ['green' => 'YES', 'red' => 'NO']
     * );
     * ```
     *
     * @link https://luminova.ng/docs/0.0.0/security-validations/input-validation
     */
    public static function prompt(
        string $message, 
        array $options = [], 
        string|bool|null $validations = null, 
        bool $silent = false
    ): string
    {
        $default = '';
        $placeholder = '';
        $textOptions = [];
        $validations = ($validations === false) ? 'none' : $validations;
        $isColor = self::isColorSupported();

        if($options !== []){
            foreach($options as $color => $text){
                $textOptions[] = $text;
                $placeholder .= (($isColor && is_string($color))
                    ? Color::style($text, $color) 
                    : $text
                ) . ', ';
            }

            $placeholder = '[' . rtrim($placeholder, ', ') . ']';
            $default = $textOptions[0];
        }

        $rules = ($validations === 'none') ? false : ($validations ?? $textOptions);
        $errors = [];

        if($rules && is_array($rules)){
            $rules = "required|in_array([" .  implode(",", $rules) . "], false)";
        }

        if ($rules) {
            if(str_contains($rules, 'required')){
                $default = '';
                $errors['required'] = 'Input is required, choose one of options';
            }

            if(str_contains($rules, 'in_array')){
                $errors['in_array'] = 'Invalid value: {value} no allowed.';
            }
        }
        
        do {
            if(!$silent){
                if (isset($input)) {
                    self::fwrite('Input validation failed. ');
                }
                self::fwrite($message . ' ' . $placeholder . ': ');
            }
            
            $input = self::input();
            $input = ($input === '') ? $default : $input;
        } while (
            $rules !== false  
            && !self::validate($input, ['input' => $rules], $errors)
        );
    
        return $input;
    }

    /**
     * Display a multiple-choice selection prompt in the terminal.
     *
     * Users select options using index numbers. Supports single or multiple selection.
     * - If `$isRequired` is true, at least one option must be selected.
     * - `$allowMultiChoice` allows selecting multiple options separated by commas.
     *
     * @param string $text The message describing the choice.
     * @param array<string|int,mixed> $options The list of selectable options.
     *      Can be indexed or associative array (keys will still be shown as selection indexes).
     * @param bool $isRequired Whether the user must select at least one option (default: false).
     * @param bool $allowMultiChoice Allow multiple selections separated by commas (default: true).
     *
     * @return array<string|int,mixed> Returns an array of selected keys and their corresponding values.
     *
     * @throws IOException If `$options` is empty or invalid.
     *
     * @example - Single choice:
     * ```php
     * $gender = Terminal::chooser(
     *      'Select gender:', 
     *      [
     *          'male' => 'Male', 
     *          'female' => 'Female'
     *      ], 
     *      isRequired: true, 
     *      allowMultiChoice: false
     * );
     * ```
     *
     * @example - Multiple choices:
     * ```php
     * $fruits = Terminal::chooser('Select your favorite fruits:', ['Apple','Banana','Cherry']);
     * ```
     */
    public static function chooser(
        string $text, 
        array $options, 
        bool $isRequired = false,
        bool $allowMultiChoice = true
    ): array
    {
        if ($options == []) {
            throw new IOException(
                'Invalid argument, $options is required for chooser.'
            );
        }

        $lastIndex = 0;
        $placeholder = $allowMultiChoice 
            ? 'To specify multiple values, separate them with commas.'
            : '';
        $rules = '';
        $optionValues = [];
        $index = 0;

        foreach ($options as $key => $value) {
            $optionValues[$index] = [
                'key' => $key,
                'value' => $value
            ];

            $rules .= $index . ',';
            $lastIndex = $index;
            $index++;
        }
        
        $rules = $isRequired 
            ? "required|key_exist([" . rtrim($rules, ',')  . "])" 
            : 'nullable';

        self::writeln($text);
        self::writeOptions($optionValues, strlen((string) $lastIndex));
        self::writeln($placeholder);

        do {
            if (isset($input)) {
                self::fwrite('Required, please select an option to continue.');
                self::newLine();
            }

            $input = self::input();
            $input = ($input === '') ? '0' : $input;

            if(!$allowMultiChoice && str_contains($input, ',')){
                $input = null;
                self::fwrite('Multiple options is not allowed, select one option to continue.');
                self::newLine();
            }
        } while ($isRequired && ($input === null) ? true : !self::validate($input, ['input' => $rules]));

        return self::getInputValues($allowMultiChoice 
            ? list_to_array($input) 
            : [$input], 
            $optionValues
        );
    }

    /**
     * Prompt the user to enter a password securely (input hidden).
     *
     * Works cross-platform:
     * - Windows: uses PowerShell or VBS to hide input.
     * - Linux/macOS: uses terminal raw input to hide password.
     *
     * Supports retry attempts, optional empty passwords, and optional timeout.
     *
     * @param string $message Optional prompt message (default: 'Enter Password').
     * @param bool $allowEmptyPassword Whether empty passwords are permitted (default: false).
     * @param int $retry Number of retry attempts, 0 for unlimited (default: 3).
     * @param int $timeout Optional timeout in seconds for input, 0 for no timeout (default: 0).
     *
     * @return string Returns the entered password, or empty string if max retries exceeded.
     *
     * @example - Basic password input:
     * ```php
     * $password = Terminal::password();
     * ```
     *
     * @example - With unlimited retries:
     * ```php
     * $password = Terminal::password('Enter Admin Password', allowEmptyPassword: false, retry: 0);
     * ```
     *
     * @example - With timeout (10 seconds):
     * ```php
     * $password = Terminal::password('Enter your key', timeout: 10);
     * ```
     */
    public static function password(
        string $message = 'Enter Password', 
        bool $allowEmptyPassword = false,
        int $retry = 3, 
        int $timeout = 0
    ): string
    {
        $attempts = 0;
        $isVisibilityPromptShown = false;
        $isWindows = (Runtime::isPlatform('windows') || self::isWindowsTerminal(self::STD_IN));

        do {
            $password = $isWindows
                ? self::getWindowsHiddenPassword($message, $timeout)
                : self::getLinuxHiddenPassword($message, $timeout, $isVisibilityPromptShown);
    
            if ($password !== '' || $allowEmptyPassword) {
                self::newLine();
                return $password;
            }
    
            $attempts++;
            $isVisibilityPromptShown = true;
            if ($retry === 0 || $attempts < $retry) {
                self::newLine();
                self::error("Error: Password cannot be empty. Please try again.");
            }
        } while ($retry === 0 || $attempts < $retry);
    
        if($retry !== 0){
            self::newLine();
            self::error("Error: Maximum retry attempts reached. Exiting.");
        }

        return '';
    }

    /**
     * Read a single line of user input from the terminal or piped input.
     *
     * If $default is null, input is required and the prompt repeats until a value is entered.
     * Supports optional prompts, default values, and a separate STDIN stream handle.
     * For multi-line input, use {@see self::read()} instead.
     *
     * @param string|null $prompt Optional message displayed before reading input.
     * @param string|null $default Default value returned if input is empty. Null = required input.
     * @param bool $newStream Open a new STDIN stream as a separate handle (default: false).
     *
     * @return string Returns the trimmed input string or the default value.
     */
    public static function input(
        ?string $prompt = null,
        ?string $default = '',
        bool $newStream = false
    ): string 
    {
        while (true) {
            $input = null;

            if (self::$isReadLine && ENVIRONMENT !== 'testing') {
                $input = @readline($prompt) ?: null;
            } elseif ($prompt !== null) {
                self::print($prompt);
            }

            if ($input === null) {
                $input = self::readFromInput($newStream);
            }

            if ($input !== null && $input !== '') {
                return trim($input);
            }

            if ($default !== null) {
                return $default;
            }

            // Required input: loop until user enters something
        }
    }

    /**
     * Read input from STDIN, supporting single or multi-line input.
     *
     * Suitable for piped data or long content. For interactive prompts or single-line input,
     * use {@see self::input()} instead.
     * 
     * When `$eof` is true, the entire STDIN stream is read until EOF.
     * When `$eof` is false, a single line is read.
     * 
     * Alias {@see self::readInput()}
     *
     * @param string $default Default value returned if reading fails or input is empty.
     * @param bool $eof Read until EOF if true, otherwise single line (delegates to {@see self::input()}).
     * @param bool $newStream Open a new STDIN stream as a separate handle (default: false).
     *
     * @return string Returns trimmed input string or default if empty/failure.
     * @example - In CLI:
     * 
     * ```bash
     * echo "Log Message From Pipe" | php index.php logger
     * ```
     * 
     * ```bash
     * php index.php list-something | php index.php logger
     * ```
     * @example - In PHP (Read From Pipe Input):
     * ```php
     * $data = Terminal::read();
     * ```
     */
    public static function read(string $default = '', bool $eof = true, bool $newStream = false): string
    {
        if (!$eof) {
            return self::input(
                default: $default, 
                newStream: $newStream
            );
        }

        $handle = $newStream 
            ? @fopen(self::STDPATH['STDIN'], 'rb') 
            : STDIN;

        if (!$handle) {
            return $default;
        }

        $input = stream_get_contents($handle);

        if ($newStream && is_resource($handle)) {
            fclose($handle);
        }

        return ($input === false || trim($input) === '') ? $default : trim($input);
    }

    /**
     * Displays a selectable list in the terminal with keyboard navigation.
     *
     * Users can navigate the options using:
     * - Arrow keys (up/down)
     * - Tab / Shift+Tab
     * - Enter to select
     * - Escape to cancel (returns empty string)
     * - Ctrl+C to exit
     *
     * The selected option is returned as a string. Supports optional placeholder text,
     * foreground and background colors for the highlighted selection, and clearing the screen after selection.
     *
     * @param array<int,string|int> $options The list of selectable options.
     * @param int $default The default selected index (0-based).
     * @param string|null $placeholder Optional placeholder text to display above the list (default: `null`).
     * @param bool $clearOnSelect Whether to clear the terminal after selection (default: true).
     * @param string $foreground Foreground color for the highlighted option (default: 'green').
     * @param string|null $background Optional background color for the highlighted option.
     *
     * @return string Returns the selected option as a string, or empty string if cancelled.
     *
     * @example - Basic usage:
     * ```php
     * $choice = Terminal::tablist(['Apple', 'Banana', 'Cherry']);
     * 
     * Terminal::writeln("You selected: $choice\n");
     * ```
     *
     * @example With placeholder and colors:
     * ```php
     * $choice = Terminal::tablist(
     *     ['Red', 'Green', 'Blue'], 
     *     default: 1, 
     *     placeholder: 'Select a color:', 
     *     foreground: 'white', 
     *     background: 'blue'
     * );
     * Terminal::writeln("You picked: $choice");
     * ```
     */
    public static function tablist(
        array $options, 
        int $default = 0,
        ?string $placeholder = null,
        bool $clearOnSelect = true,
        string $foreground = 'green', 
        ?string $background = null
    ): string 
    {
        if($options === []){
            return '';
        }

        self::cursorVisibility(false);
        $totalOptions = count($options);
        $index = ($default >= 0 && $default < $totalOptions) ? $default : 0;
        $value = null;

        while ($value === null) {
            self::writeln(self::tablistUpdate($options, $index, $foreground, $background, $placeholder));
            switch (Keyboard::capture()['name']) {
                case Keyboard::UP:
                case Keyboard::SHIFT_TAB:
                    $index = ($index - 1 + $totalOptions) % $totalOptions;
                    break;
                case Keyboard::DOWN:
                case Keyboard::TAB:
                    $index = ($index + 1) % $totalOptions;
                    break;
                case Keyboard::ENTER:
                    self::cursorVisibility(true);
                    $value = $options[$index] ?? '';
                    break;
                case Keyboard::ESCAPE: 
                    self::cursorVisibility(true);
                    $clearOnSelect = true;
                    $value = '';
                    break;
                case Keyboard::CTRL_C:
                    self::cursorVisibility(true);
                    self::clear();
                    exit(0);
            }
        }

        if($clearOnSelect){
            self::clear();
        }

        return (string) $value;
    }
    
    /**
     * Generate a formatted table from associative array rows.
     *
     * Column headers are automatically derived from the keys of the first row.
     * Each subsequent row must use matching keys to populate the corresponding
     * columns. Cell content is automatically wrapped to fit the calculated column
     * widths.
     *
     * Supports optional text colors for headers, body, 
     * and borders, controlling row separators, and preserving line breaks within cell content.
     *
     * @param array<int,array<string, string>> $data Table data, where each row is an associative array of column names and cell values.
     * @param string|null $foreground Optional text color for table body (default: null).
     * @param string|null $headerColor Optional text color for column headers (default: null).
     * @param string|null $borderColor Optional text color for table borders (default: null).
     * @param bool $tableBorder Whether to display separators between data rows (default: true).
     * @param bool $shouldRetainNewlines Whether to preserve line breaks within cell content instead of joining wrapped lines (default: false).
     *
     * @return string Returns the formatted table as a string, ready for console output.
     *
     * @example - Simple table:
     * ```php
     * Terminal::print(Terminal::table(
     *     [
     *         ['Name' => 'Peter', 'Email' => 'peter@example.com'],
     *         ['Name' => 'Hana', 'Email' => 'hana@example.com']
     *     ]
     * ));
     * ```
     *
     * @example - Colored table without row separators:
     * ```php
     * Terminal::print(Terminal::table(
     *     [
     *         ['Name' => 'Alice', 'Email' => 'alice@example.com'],
     *         ['Name' => 'Bob', 'Email' => 'bob@example.com']
     *     ],
     *     foreground: 'cyan',
     *     headerColor: 'yellow',
     *     tableBorder: false
     * ));
     * ```
     */
    public static function table(
        array $data, 
        ?string $foreground = null,
        ?string $headerColor = null, 
        ?string $borderColor = null,
        bool $tableBorder = true,
        bool $shouldRetainNewlines = false
    ): string
    {
        if($data === []){
            return '';
        }

        $headers = array_keys($data[0] ?? []);

        if($headers === []){
            return '';
        }

        $widths = self::getTableHeaderWidths($headers, $data);
        $heights = self::getTableHeaderHeights(
            $headers, 
            $data, 
            $widths, 
            $shouldRetainNewlines
        );
        
        $verticalBorder = Color::style(
            self::getTableCorner('vertical'), 
            $borderColor
        );

        $table = self::tBorder(
            $widths, 
            'topLeft', 
            'topConnector', 
            'topRight', 
            $borderColor
        );

        $table .= self::trow(
            $headers, 
            $widths, 
            $headerColor ?? $foreground, 
            $verticalBorder, 
            true
        );
        $table .= self::tBorder(
            $widths, 
            'leftConnector', 
            'crossings', 
            'rightConnector', 
            $borderColor
        );

        foreach ($data as $index => $row) {
            $height = $heights[$index];
            $lines = array_map(
                fn($header) => Text::lines(Text::wrap(
                    (string) $row[$header] ?? '', 
                    $widths[array_search($header, $headers)]
                )),
                $headers
            );

            for ($lIdx = 0; $lIdx < $height; $lIdx++) {
                $tData = $verticalBorder;

                foreach ($headers as $i => $header) {
                    $value = $lines[$i] ?? [];
                    $hWidth = $widths[$i];

                    $tRow = ' ' . Color::style(
                        str_pad(
                            $shouldRetainNewlines 
                                ? ($value[$lIdx] ?? '') 
                                : implode(' ', $value),
                            $hWidth
                        ), 
                        $foreground
                    );

                    $width = Text::strlen($tRow);

                    if($hWidth > $width){
                        $tRow .= Text::padding('', $hWidth - $width, Text::RIGHT);
                    }

                    $tData .= $tRow;
                    $tData .= ' ' . $verticalBorder;
                }

                $table .= $tData . PHP_EOL;
            }
    
            if ($tableBorder && $index < count($data) - 1) {
                $table .= self::tBorder(
                    $widths, 
                    'leftConnector', 
                    'crossings', 
                    'rightConnector', 
                    $borderColor
                );
            }
        }
    
        $table .= self::tBorder(
            $widths, 
            'bottomLeft', 
            'bottomConnector', 
            'bottomRight', 
            $borderColor
        );
    
        return $table;
    }

    /**
     * Prints formatted help information for CLI commands.
     *
     * Accepts command metadata and renders descriptions, usages, options,
     * and examples in a readable CLI layout. When `$all` is enabled, help
     * output is grouped and labeled per command.
     *
     * If `$helps` is null, all registered commands are loaded automatically.
     *
     * @param array|null $helps Command metadata, usually controller protected properties.
     * @param bool $all Whether to print help for all commands or a single command.
     *
     * @return void
     * @internal Used by the router to render controller help output.
     */
    public static function helper(?array $helps, bool $all = false): void
    {
        $leftPadding = Text::padding('', 3, Text::LEFT);
        $helps = ($helps === null) 
            ? Commands::getCommands() 
            : ($all ? $helps : [$helps]);

        foreach($helps as $name => $properties){
            if(!$properties || !is_array($properties)){
                continue;
            }

            if($all){
                if(self::$isPrintedNewline){
                    self::newLine();
                }

                $head = Color::apply(
                    "------[{$name} Help Information]------", 
                    Text::FONT_BOLD, 
                    'brightCyan'
                );
                self::writeln($head);
            }

            $description = $properties['description'] ?? null;
            $aliases = $properties['aliases'] ?? [];

            if($description){
                if(self::$isPrintedNewline){
                    self::newLine();
                }

                self::writeln('Description:', 'lightYellow');

                foreach(Text::lines($description) as $des){
                    self::writeln($leftPadding . trim($des));
                }
            }

            if($aliases){
                if(self::$isPrintedNewline){
                    self::newLine();
                }

                self::writeln('Aliases:', 'lightYellow');

                foreach($aliases as $alias){
                    self::writeln($leftPadding . $alias);
                }
            }

            foreach($properties as $key => $value){
                if(!in_array($key, ['usages', 'examples', 'options', 'usages'], true)){
                    continue;
                }

                if(self::$isPrintedNewline){
                    self::newLine();
                }

                if (is_array($value)){
                    self::printHelp($value, $key, $leftPadding);
                    continue;
                } 

                self::writeln(ucfirst($key) . ':', 'lightYellow');
                self::writeln($leftPadding . trim($value));
            }
        }
    }

    /**
     * Displays system and environment information in a table format.
     *
     * Intended for CLI usage, this method outputs details such as
     * PHP version, operating system, terminal size, and other
     * runtime-related information.
     *
     * @return void
     */
    public static function about(): void 
    {
        self::writeln(self::table(
            self::getSystemInfo()
        ));
    }

    /**
     * Prints the NovaKit CLI header banner.
     *
     * Displays framework version, CLI tool version, and current server time.
     * The header is skipped if the `--no-header` argument is present.
     *
     * @return bool Returns true if the header was printed, false if suppressed.
     */
    public static function header(): bool
    {
        if(self::hasArgument('--no-header')){
            return false;
        }

        self::writeln(sprintf(
            'PHP Luminova v%s NovaKit Command Line Tool v%s - Server Time: %s UTC%s',
            Luminova::VERSION,
            Luminova::NOVAKIT_VERSION,
            date('Y-m-d H:i:s'),
            date('P')
        ), 'green');
        return true;
    }

    /**
     * Returns the system user executing the current script.
     *
     * Attempts to resolve the actual OS-level user using a shell command.
     * If unavailable, falls back to PHP's process user.
     *
     * @return string The current system username with whitespace removed.
     */
    public static function whoami(): string
    {
        $user = self::exec(Runtime::isPlatform('windows') ? 'echo %USERNAME%' : 'whoami', true) 
            ?: get_current_user();

        return trim($user);
    }

    /**
     * Get the current user's home directory path.
     *
     * This method resolves the user's home directory using the
     * appropriate environment variable for the current platform:
     *
     * - Windows: `APPDATA`
     * - Unix/Linux/macOS: `HOME`
     *
     * If no environment variable is available, it falls back to
     * resolving the directory using `posix_getpwuid()` when the
     * POSIX extension is supported.
     *
     * @return string|null Return the resolved user home directory,
     *                     or null if it cannot be determined.
     */
    public static function userHome(): ?string
    {
        if (Runtime::isPlatform('windows')) {
            return getenv('USERPROFILE')
                ?: (
                    (getenv('HOMEDRIVE') && getenv('HOMEPATH'))
                        ? getenv('HOMEDRIVE') . getenv('HOMEPATH')
                        : null
                );
        }

        $home = getenv('HOME');

        if ($home !== false && $home !== '') {
            return $home;
        }

        if (function_exists('posix_getpwuid') && function_exists('posix_getuid')) {
            $info = posix_getpwuid(posix_getuid());

            return $info['dir'] ?? null;
        }

        return null;
    }

    /**
     * Check whether a binary or executable command is available.
     *
     * - POSIX mode: only checks if command exists in PATH
     * - Default mode: tries to execute version command as a best-effort validation
     *
     * @param string $bin Binary name or full path.
     * @param string|null $php Optional PHP wrapper for PHAR executables (e.g. 'php' for 'composer.phar').
     * @param bool $posix If true, only checks existence via system lookup (default: `false`).
     * 
     * @return bool Return true if the binary is executable and responds
     *              successfully, otherwise false.
     */
    public static function isBinary(string $bin, ?string $php = null, bool $posix = false): bool
    {
        if ($bin === '') {
            return false;
        }

        foreach([$bin, $php] as $candidate){
            if ($candidate === null) {
                continue;
            }

            if (str_contains($candidate, "\0") || !preg_match('/^[a-zA-Z0-9_\/\\\\.\-:]+$/', $candidate)) {
                return false;
            }
        }

        if (str_contains($bin, DIRECTORY_SEPARATOR)) {
            return is_file($bin) && is_executable($bin);
        }

        if ($posix) {
            return self::binExists($bin);
        }

        $cmdBin = escapeshellcmd($bin);
        $command = $php
            ? escapeshellcmd($php) . ' ' . $cmdBin . ' --version'
            : $cmdBin . ' --version';

        $output = [];
        $status = 1;

        @exec($command, $output, $status);

        return $status === 0 && !empty($output);
    }

    /**
     * Terminates script execution immediately, optionally displaying a message and providing an exit code.
     *
     * @param string|null $message Optional message to display before exiting.
     * @param int $exitCode Exit status code (default: `STATUS_SUCCESS`).
     *
     * @return never
     *
     * @example - Terminate with a message and default success code:
     * ```php
     * Terminal::terminate('Operation completed successfully.');
     * ```
     *
     * @example - Terminate with a custom exit code:
     * ```php
     * Terminal::terminate('Fatal error occurred.', STATUS_ERROR);
     * ```
     */
    public static function terminate(?string $message = null, int $exitCode = STATUS_SUCCESS): never
    {
        if ($message === null) {
            exit($exitCode);
        }

        self::writeln(
            $message, 
            stream: ($exitCode === STATUS_SUCCESS) 
                ? self::STD_OUT 
                : self::STD_ERR
        );

        exit($exitCode);
    }

    /**
     * Highlights a URL in the terminal to indicate it is clickable.
     *
     * If ANSI hyperlinks are supported, the URL will be clickable. Otherwise, it will be underlined.
     *
     * @param string $url The URL to highlight.
     * @param string|null $title Optional title to display instead of the URL (default: null).
     *
     * @return void
     *
     * @example - Example:
     * ```php
     * Terminal::link('https://luminova.ng');
     * Terminal::link('https://luminova.ng', 'Luminova Website');
     * ```
     */
    public static function link(string $url, ?string $title = null): void 
    {
        $title ??= $url;
        self::write(self::isAnsiSupported() 
            ? "\033]8;;{$url}\033\\{$title}\033]8;;\033\\" 
            : "\033[4m{$url}\033[0m"
        );
    }

    /**
     * Executes a callback function if no activity is detected on the specified stream within a timeout.
     *
     * @param Closure $callback Callback function to execute on timeout.
     * @param int $timeout Timeout in seconds. If <= 0, the callback is executed immediately (default: 0).
     * @param resource|string|int $stream Optional stream to monitor for activity (default: STDIN).
     * 
     * @return bool Returns true if the timeout occurred and the callback was executed, false otherwise.
     *
     * @example - Example:
     * ```php
     * Terminal::timeout(fn() => echo "No input detected!\n", 5);
     * ```
     */
    public static function timeout(Closure $callback, int $timeout = 0, mixed $stream = self::STD_IN): bool
    {
        if ($timeout <= 0) {
            $callback();
            return true;
        }

        $write = null;
        $except = null;
        $read = [self::getStd($stream)];
        $result = stream_select($read, $write, $except, $timeout);
        
        if ($result === false || $result === 0) {
            $callback();
            return true;
        }

        return false;
    }

    /**
     * Execute a system command and return its output as an array of lines.
     *
     * @param string $command The command to execute.
     * 
     * @return array|false Returns the output lines of the command on success, or false on failure.
     *
     * @example - Example:
     * ```php
     * $output = Terminal::execute('ls -la');
     * if ($output !== false) {
     *     print_r($output);
     * }
     * ```
     */
    public static function execute(string $command): array|bool
    {
        $code = STATUS_ERROR;
        $output = [];

        exec($command, $output, $code);
        
        if ($code === STATUS_SUCCESS) {
            return $output;
        }

        return false;
    }

    /**
     * Emits a beep (bell) sound in the terminal a specified number of times.
     *
     * Useful for notifications, alerts, or signaling the user in CLI scripts.
     *
     * @param int $total Number of times to beep (default: 1).
     *
     * @return void
     * 
     * @example - Multiple beeps:
     * ```php
     * Terminal::beeps(3);
     * ```
     */
    public static function beeps(int $total = 1): void
    {
        self::print(str_repeat("\x07", $total));
    }

    /**
     * Display an error message for an unknown command.
     *
     * Prints a formatted "command not found" message to STDERR.
     *
     * @param string $command The executed command.
     * @param string|null $color Optional text color for the command name (default: red).
     *
     * @return int Always returns STATUS_ERROR.
     */
    public static function oops(string $command, ?string $color = 'red'): int 
    {
        $command = "'{$command}'";
        $command = self::isColorSupported() 
            ? Color::style($command, $color) 
            : $command;

        self::fwrite("Unknown command {$command} not found." . PHP_EOL, self::STD_ERR);
        return STATUS_ERROR;
    }

    /**
     * Show or hide user input in the terminal.
     *
     * Useful for password prompts or sensitive input.
     *
     * @param bool $visibility True to show input, false to hide it.
     *
     * @return bool Returns true on success, false on failure.
     */
    public static function visibility(bool $visibility = true): bool
    {
        $command = Runtime::isPlatform('windows') 
            ? ($visibility ? 'echo on' : 'echo off')
            : ($visibility ? 'stty echo' : 'stty -echo');

        return self::exec($command, true) !== null;
    }

    /**
     * Clear the terminal screen.
     *
     * Supported modes:
     * - default: Clear the entire screen.
     * - partial: Clear from cursor to bottom.
     * - full: Clear screen and scroll-back buffer.
     *
     * @param string $mode Clearing mode (default: "default").
     *
     * @return void
     * @see self::flush()
     */
    public static function clear(string $mode = 'default'): void
    {
        self::$isPrintedNewline = false;
        
        if (Runtime::isPlatform('windows') && !self::isStreamSupports('sapi_windows_vt100_support', self::STD_OUT)) {
            if (self::exec('cls', true)) {
                return;
            }

            self::newLine(self::getHeight(40));
            return;
        }

        $sequences = [
            'default' => "\033[H\033[2J",
            'partial' => "\033[J",
            'full'    => "\033[H\033[2J\033[3J"
        ];
            
        self::fwrite($sequences[$mode] ?? $sequences['default']);
    }

    /**
     * Remove the last printed line(s) from the terminal output.
     *
     * If no output is provided, clears the previous line.
     * If output is provided, clears the exact number of wrapped lines.
     *
     * @param string|null $lastOutput Previously printed output (optional).
     *
     * @return void
     * @see self::clear()
     */
    public static function flush(?string $lastOutput = null): void
    {
        self::$isPrintedNewline = false;

        if (Runtime::isPlatform('windows') && !self::isStreamSupports('sapi_windows_vt100_support', self::STD_OUT)) {
            self::fwrite("\r");
            return;
        }

        if ($lastOutput === null) {
            self::fwrite("\033[1A\033[2K");
            return;
        }

        $lines = explode(
            PHP_EOL,
            wordwrap($lastOutput, self::getWidth(), PHP_EOL, true)
        );

        foreach ($lines as $_) {
            self::fwrite("\033[1A\033[2K");
        }
    }

    /**
     * Validate user input against a set of rules, typically used for prompts.
     *
     * @param string $value The input value to validate.
     * @param array $rules Validation rules to apply (e.g., `required|in_array([yes,no])`).
     * @param array $messages Validation error messages.
     * 
     * @return bool Returns true if validation passes, false otherwise.
     *
     * @example - Example:
     * ```php
     * $input = Terminal::prompt('Continue?');
     * 
     * if (!Terminal::validate($input, ['input' => 'required|in_array([yes,no])'])) {
     *     echo "Invalid input!";
     * }
     * ```
     */
    public static function validate(string $value, array $rules, array $messages = []): bool
    {
        $field = ['input' => $value]; 
        self::$validation ??= new Validation();

        self::$validation->setRules($rules)
            ->setMessages([
                'input' => $messages
            ])
            ->setBody($field);
    
        if (!self::$validation->validate()) {
            self::error(self::$validation->getError('input'));
            return false;
        }

        return true;
    }

    /**
     * Escape a command-line argument to ensure it is safely executed in the shell.
     *
     * Handles special characters differently for Windows and Unix-like platforms.
     *
     * @param string|null $argument The argument to escape.
     * 
     * @return string Returns the safely escaped string ready for shell execution.
     *
     * @example - Example:
     * ```php
     * $safeArg = Terminal::escape('file with spaces.txt');
     * exec("cat $safeArg");
     * ```
     */
    public static function escape(?string $argument): string
    {
        if ($argument === '' || $argument === null) {
            return '""';
        }

        if (DIRECTORY_SEPARATOR !== '\\') {
            return "'" . str_replace("'", "'\\''", $argument) . "'";
        }

        if (str_contains($argument, "\0")) {
            $argument = str_replace("\0", '?', $argument);
        }

        if (preg_match('/[\/()%!^"<>&|\s]/', $argument)) {
            return '"' . str_replace(
                ['"', '^', '%', '!', "\n"], 
                ['""', '"^^"', '"^%"', '"^!"', '!LF!'], 
                preg_replace('/(\\\\+)$/', '$1$1', $argument)
            ) . '"';
        }

        return $argument;
    }

    /**
     * Replace placeholders in a command string with values from an environment array.
     *
     * Placeholders must follow the format `${:VAR_NAME}`, where `VAR_NAME` corresponds to a key in `$env`.
     * Optionally, replacements can be escaped for safe shell execution.
     *
     * @param string $command The command containing placeholders (e.g., `echo ${:USER}`).
     * @param array<string,mixed> $env Associative array mapping placeholder names to values.
     * @param bool $escape Whether to escape each replacement for shell safety (default: false).
     * 
     * @return string Returns the command with all placeholders replaced.
     * @throws IOException If a placeholder is missing in `$env` or its value is `false`.
     *
     * @example - Example:
     * ```php
     * $cmd = "echo ${:USER} is logged in";
     * $env = ['USER' => 'Alice'];
     * 
     * $safeCommand = Terminal::replace($cmd, $env);
     * // Output: "echo Alice is logged in"
     *
     * $safeCommandEscaped = Terminal::replace($cmd, $env, true);
     * // Output: "echo 'Alice' is logged in" on Unix
     * ```
     */
    public static function replace(string $command, array $env, bool $escape = false): string
    {
        return preg_replace_callback(
            '/\$\{:([_a-zA-Z][\w]*)\}/', 
            function ($matches) use ($command, $env, $escape) {
                $key = $matches[1];

                if (!array_key_exists($key, $env)) {
                    throw new IOException(sprintf(
                        'Missing value for parameter "%s" in command: %s',
                        $key, $command
                    ));
                }

                return $escape ? self::escape($env[$key]) : $env[$key];
            }, 
            $command
        );
    }

    /**
     * Controls the cursor visibility in the terminal.
     *
     * @param bool $showCursor Set to true to show the cursor, false to hide it.
     * @return void
     */
    public static function cursorVisibility(bool $showCursor):  void
    {
        self::print($showCursor ? "\033[?25h" : "\033[?25l");
    }

    /**
     * Print new lines based on specified count.
     *
     * @param int $count The number of new lines to print.
     * 
     * @return void 
     */
    public static function newLine(int $count = 1): void
    {
        if($count >= 1){
            for ($i = 0; $i < $count; $i++) {
                self::writeln();
            }
        }

        self::$isNewLine = true;
        self::$isPrintedNewline = true;
    }

    /**
     * Attempts to determine the width of the viewable CLI window.
     * 
     * @param int $default Optional default width (default: 80).
     * 
     * @return int Return terminal window width or default.
     */
    public static function getWidth(int $default = 80): int
    {
        if (self::$windowWidth === null) {
            self::getVisibleWindow();
        }

        return self::$windowWidth ?: $default;
    }

    /**
     * Attempts to determine the height of the viewable CLI window.
     * 
     * @param int $default Optional default height (default: 24).
     * 
     * @return int Return terminal window height or default.
     */
    public static function getHeight(int $default = 24): int
    {
        if (self::$windowHeight === null) {
            self::getVisibleWindow();
        }

        return self::$windowHeight ?: $default;
    }

    /**
     * Resolve a Terminal stream identifier to its PHP global stream.
     *
     * Maps `Terminal::STD_OUT`, `Terminal::STD_ERR`, and `Terminal::STD_IN`
     * to their corresponding PHP predefined streams (`STDOUT`, `STDERR`, `STDIN`).
     * Any other value is returned as-is, allowing custom stream handlers.
     *
     * @param resource|int $std A Terminal stream constant or a custom stream value.
     *
     * @return resource|mixed Returns the resolved PHP stream resource, or the original value
     *                        if it is not a recognized Terminal stream constant.
     */
    public static function getStd(mixed $std): mixed
    {
        return match ($std) {
            self::STD_IN  => STDIN,
            self::STD_OUT => STDOUT,
            self::STD_ERR => STDERR,
            default       => $std,
        };
    }

    /**
     * Locate the full path of a binary executable.
     *
     * This method first checks an internal cache for previously resolved paths.
     * If not found, it scans common system paths and, on Windows, the registry.
     *
     * @param string $bin The name of the binary to locate (e.g., "php").
     * @param bool $multiple If true, return all matching paths; otherwise, return the first match (default: false).
     * @param bool $latest If true the most recently version is returned or at the top (default: false).
     * @param string|null $version Optional version number to filter candidates (e.g., `8.2.4`).
     * 
     * @return array|string|null Returns the path(s) to the binary if found, or null if not found.
     * 
     * @see self::where() For Windows-style first match lookup alias.
     * @see self::which() For Unix-style first match lookup alias.
     * @see self::whichPhp() For PHP-specific binary resolution with verification.
     * 
     * @example - Example usage:
     * ```php
     * $phpPath = Terminal::where('php');
     * 
     * if ($phpPath) {
     *     echo "PHP binary found at: $phpPath";
     * } else {
     *     echo "PHP binary not found.";
     * }
     * ```
     * 
     * @example - Multiple matches:
     * ```php
     * $nodePaths = Terminal::resolve('node', multiple: true);
     * * if ($nodePaths) {
     *     echo "Node.js binaries found at:\n" . implode("\n", $nodePaths);
     * } else {
     *     echo "Node.js binary not found.";
     * }
     * ```
     * 
     * @example - Latest version:
     * ```php
     * $pythonPath = Terminal::resolve('python', latest: true);
     * * if ($pythonPath) {
     *     echo "Latest Python binary found at: $pythonPath";
     * } else {
     *     echo "Python binary not found.";
     * }
     * ```
     */
    public static function resolve(
        string $bin, 
        bool $multiple = false, 
        bool $latest = false,
        ?string $version = null
    ): array|string|null
    {
        $bin = trim($bin);

        if($bin === '' || str_contains($bin, "\0") || str_contains($bin, ' ')) {
            return null;
        }

        if($version){
            if(str_contains($version, "\0")) {
                return null;
            }
            
            $multiple = false;
            $version = trim($version);
        }

        $key = $bin . ':' . (int) $multiple . ':' . (int) $latest . ':' . (string) $version;

        if (isset(self::$paths[$key])) {
            return self::$paths[$key];
        }

        $candidates = self::scanPathCandidates($bin, $version);
        $result = self::resolveFromCandidates($candidates, $multiple, $latest);

        if ($result !== null) {
            return self::$paths[$key] = $result;
        }

        if (!$version && Runtime::isPlatform('windows')) {
            return self::$paths[$key] = self::scanWindowsRegistry($bin, $version);
        }

        return self::$paths[$key] = null;
    }
    
    /**
     * Alias for {@see self::resolve()}, provided for semantic clarity when locating binaries.
     *
     * @param string $bin The name of the binary to locate.
     * 
     * @return array|string|null Returns the path(s) to the binary if found, or null if not found.
     * 
     * @see self::resolve() For detailed behavior and options.
     * @see self::which() For Unix-style first match lookup naming alias.
     * @see self::whichPhp() For PHP-specific binary resolution with verification.
     * 
     * @example location description
     * ```php 
     * $phpPath = Terminal::where('php');
     * 
     * if ($phpPath) {
     *     echo "PHP binary found at: $phpPath";
     * } else {
     *     echo "PHP binary not found.";
     * }
     * ```
     */
    public static function where(string $bin): ?string
    {
        return self::resolve($bin);
    }

    /**
     * Alias for {@see self::resolve()}, provided for semantic clarity when locating binaries.
     *
     * @param string $bin The name of the binary to locate.
     * 
     * @return array|string|null Returns the path(s) to the binary if found, or null if not found.
     * 
     * @see self::resolve() For detailed behavior and options.
     * @see self::where() For Windows-style first match lookup naming alias.
     * @see self::whichPhp() For PHP-specific binary resolution with verification.
     * 
     * @example location description
     * ```php
     * $phpPath = Terminal::which('php');
     * 
     * if ($phpPath) {
     *     echo "PHP binary found at: $phpPath";
     * } else {
     *     echo "PHP binary not found.";
     * }
     * ```
     */
    public static function which(string $bin): ?string
    {
        return self::resolve($bin);
    }

    /**
     * Detect a working PHP CLI binary.
     *
     * @param string|null $version PHP version to match, such as "8.2" or "8.2.4".
     * @param bool $verify Whether to verify the chosen executable (default: true).
     *
     * @return string|null The path to the PHP binary, or null if no matching binary is found.
     */
    public static function whichPhp(?string $version = null, bool $verify = true): ?string
    {
        if ($version !== null && !preg_match('/^\d+(?:\.\d+){0,2}$/D', $version)) {
            return null;
        }

        $key = 'which-php:' . ((int) $verify ). ':' . $version;

        if (isset(self::$paths[$key])) {
            return self::$paths[$key];
        }

        $current = (PHP_SAPI === 'cli') ? PHP_BINARY : null;

        if (
            $current 
            && self::matchesPhpVersion(PHP_VERSION, $version)
            && (!$verify || (is_file($current) && is_executable($current)))
        ) {
            return self::$paths[$key] = $current;
        }

        $candidates = [self::resolve('php'), $_SERVER['_'] ?? null];

        if ($version !== null) {
            $versioned = self::scanPathCandidates('php');
            usort($versioned, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);
            $candidates = [...array_column($versioned, 'path'), ...$candidates];
        }

        foreach (array_unique($candidates) as $candidate) {
            if (!$candidate || !is_file($candidate) || !is_executable($candidate)) {
                continue;
            }

            if ($verify || $version !== null) {
                $output = self::execute(escapeshellarg($candidate) . ' -v');
                
                if (
                    !$output 
                    || !preg_match('/^PHP (\d+\.\d+\.\d+)\S* \(cli\)/', $output[0] ?? '', $matches)
                    || !self::matchesPhpVersion($matches[1], $version)
                ) {
                    continue;
                }
            }

            return self::$paths[$key] = $candidate;
        }

        return null;
    }

    /**
     * Check that a PHP version begins with the requested version components.
     */
    private static function matchesPhpVersion(string $actual, ?string $requested): bool
    {
        return $requested === null
            || $actual === $requested
            || str_starts_with($actual, $requested . '.')
            || str_starts_with($actual, $requested . '-');
    }

    /**
     * Convert executed command array arguments to their original string form.
     * 
     * @param array $arguments The command arguments from $_SERVER['argv'].
     * 
     * @return string|null Returns the parsed command arguments as a string, or null if the array is empty.
     */
    public static function toString(array $arguments): ?string
    {
        return ($arguments === []) 
            ? null 
            : implode(' ', $arguments);
    }

    /**
     * Parses raw Novakit command-line arguments into command, arguments, and options.
     *
     * Supports commands invoked through the Novakit executable, a PHP front
     * controller, or directly from the command line. When `$isCommandController`
     * is enabled, the first two arguments are treated as the command group and
     * command name. Otherwise, the command name is parsed from the first command
     * argument, including its optional `group:name` format.
     *
     * @param array<int,mixed> $arguments The raw command arguments from `$_SERVER['argv']`.
     * @param bool $isCommandController Whether the arguments are being parsed for
     *                                   a CLI command controller.
     *
     * @return array{
     *     group: string,
     *     name: string,
     *     arguments: array,
     *     options: array,
     *     command: string,
     *     argv: array,
     *     input: string
     * } Returns the parsed command, arguments, options, and original input.
     *
     * @internal This method expects raw command arguments from `$_SERVER['argv']`.
     */
    public static function parseCommands(
        array $arguments,
        bool $isCommandController = false
    ): array 
    {
        $script = $arguments[0] ?? '';

        $result = [
            'group'     => '',
            'name'      => '',
            'arguments' => [],
            'options'   => [],
            'command'   => '',
            'argv'      => $arguments,
            'input'     => self::toString($arguments),
        ];

        $isPhpScript = $script === 'novakit'
            || $script === 'php'
            || str_ends_with($script, '.php');

        if ($isPhpScript) {
            array_shift($arguments);

            $result['command'] = implode(' ', $arguments);

            $command = $arguments[0] ?? '';

            if ($isCommandController) {
                $result['group'] = $command;
                $result['name'] = $arguments[1] ?? '';
            } else {
                $separator = strpos($command, ':');

                $result['group'] = ($separator === false)
                    ? $command
                    : substr($command, 0, $separator);

                $result['name'] = $command;
            }
        } else {
            $hasSpace = array_reduce(
                $arguments, 
                fn($carry, $item) => $carry || str_contains($item, ' '), 
                false
            );

            $scriptCommend = $arguments;

            if ($hasSpace) {
                $scriptCommend = implode(' ', $arguments);
                $scriptCommend = $scriptCommend[0];
            }
            
            $result['command'] = $scriptCommend;
            $result['name'] = $arguments[1] ?? '';

           // $result['command'] = $arguments[0] ?? '';
           // $result['name'] = $arguments[1] ?? '';
        }

        if ($isCommandController) {
            unset($arguments[0], $arguments[1]);
        } else {
            unset($arguments[0]);
        }

        $parsed = self::extract($arguments);

        $result['arguments'] = $parsed['arguments'];
        $result['options'] = $parsed['options'];

        return $result;
    }

    /**
     * Extract and process command line arguments.
     * 
     * This method iterates through the provided command line arguments, distinguishing between options 
     * (prefixed with `-`) and positional arguments. 
     * 
     * It supports both short (`-o`) and long (`--option`) style options, as well as options with values specified either inline (e.g., `--option=value`) or as the next argument (e.g., `--option value`).
     * 
     * @param array $arguments Command line arguments.
     * @param bool $controller is the controller command?.
     * 
     * @return array{arguments: list<string>, options: array<array-key, string|null>} Return extracted command line arguments and options.
     * @internal
     */
    public static function extract(array $arguments, $controller = false): array
    {
        $optionValue = false;
        $result = [
            'arguments' => [],
            'options'   => [],
        ];

        foreach ($arguments as $i => $arg) {
            if ($arg[0] !== '-') {
                if ($optionValue) {
                    $optionValue = false;
                    continue;
                } 

                if(str_contains($arg, '=')){
                    [$arg, $value] = explode('=', $arg, 2);

                    if (!$controller) {
                        $result['options'][$arg] = $value;
                        continue;
                    }

                    $result['arguments'][] = $value;
                }

                $result['arguments'][] = $arg;
                continue;
            } 

            $arg = ltrim($arg, '-');
            $value = null;

            if(str_contains($arg, '=')){
                [$arg, $value] = explode('=', $arg, 2);
            }

            if (isset($arguments[$i + 1]) && $arguments[$i + 1][0] !== '-') {
                $value = $arguments[$i + 1];
                $optionValue = true;
            }

            $result['options'][$arg] = $value;
        }

        return $result;
    }

    /**
     * Set the terminal to force enable color output regardless of environment support.
     * 
     * Force enables color output for all standard streams (STDOUT, STDERR, STDIN)
     * without checking whether the terminal or console supports colors. 
     * 
     * @return void
     */
    public static function setColorOutputEnabled(): void 
    {
        self::forceEnableSupport('colors');
    }

    /**
     * Set the terminal to force enable ANSI escape code support regardless of environment support.
     * 
     * Force enables ANSI escape codes (for formatting like text color, cursor movement, etc.) 
     * for all standard streams (STDOUT, STDERR, STDIN), without checking whether 
     * the terminal or console supports ANSI codes. 
     * 
     * @return void
     */
    public static function setAnsiSupportEnabled(): void 
    {
        self::forceEnableSupport('ansi');
    }

    /**
     * Execute a system command using a safe process wrapper.
     *
     * This method runs a binary with escaped arguments using `proc_open`
     * and supports both synchronous and asynchronous execution modes.
     *
     * In synchronous mode, the method waits for the process to complete,
     * captures STDOUT and STDERR, and returns the exit code and output.
     *
     * In asynchronous mode, the process is detached from the PHP execution
     * flow and only the process ID (PID) is returned. No output is captured.
     *
     * ## Execution behavior
     * - Arguments are always escaped to prevent shell injection.
     * - STDERR can be merged with STDOUT using `mergeStderr` option.
     * - Working directory and environment variables are supported.
     * - Timeout is applied to stream reads (not process killing).
     *
     * ## Async behavior
     * - Returns immediately after process creation.
     * - Provides PID for external tracking.
     * - Streams are closed and not monitored.
     *
     * ## Failure handling
     * - Throws RuntimeException if binary is not found.
     * - Throws RuntimeException if process cannot be started.
     * - Optionally throws RuntimeException on non-zero exit code
     *   when `throwOnError` is enabled.
     *
     * @param string $bin The executable binary name or full path to execute.
     * @param array $args List of command arguments (unescaped, raw values).
     * @param array{
     *   async?: bool,
     *   blocking?: bool,
     *   mergeStderr?: bool,
     *   timeout?: int,
     *   cwd?: string|null,
     *   env?: array|null,
     *   options?: array|null,
     *   throwOnError?: bool
     * } $options Execution options controlling process behavior.
     *
     * @return Result
     *   The execution result containing exit code, output, PID (if async),
     *   and parsed output lines.
     *
     * @throws RuntimeException
     *   Thrown when `throwOnError` is enabled and execution fails.
     *   If the binary cannot be found or process fails to start.
     * 
     * @example - Synchronous execution:
     * ```php
     * $result = Terminal::run('ls', ['-la']);
     * echo "Exit code: {$result->exitCode}\n";
     * echo "Output:\n{$result->output}\n";
     * ```
     */
    public static function run(string $bin, array $args = [], array $options = []): Result
    {
        $pipes = [];
        $process = null;
        $command = '';
        $hasError = false;
        $startTime = 0;
        $exitCode = 1;
        $output = '';
        $error = '';

        $options = array_replace(Result::DEFAULT_RUN_OPTIONS, $options);

        $isAsync = (bool) ($options['async'] ?? false);
        $throwOnError = (bool) ($options['throwOnError'] ?? false);

        $validation = self::validateBinary($bin);

        if ($validation !== null) {
            [$exitCode, $error] = $validation;
            $hasError = true;
        } else {
            // Detect PHP shebang and correct execution environment
            //  $content = @file_get_contents($bin, false, null, 0, 64);
            //
            // if ($content !== false && str_starts_with($content, '#!/usr/bin/env php')) {
            //    $php = self::where('php');
            //
            //    if ($php) {
            //        array_unshift($args, $bin);
            //        $bin = $php;
            //    }
            // }

            $escaped = self::escapeArguments($args);
            $command = trim($bin . ' ' . implode(' ', $escaped));

            // if ($mergeStderr) {
            //    $command .= ' 2>&1';
            // }

            $startTime = microtime(true);

            [$process, $hasError, $exitCode, $error] = self::openPipeProcess(
                $command,
                $options,
                $throwOnError,
                $pipes
            );
        }

        if ($hasError) {
            if ($throwOnError) {
                throw new RuntimeException($error);
            }

            return new Result(
                exitCode: $exitCode,
                output: $error,
                pid: null,
                hasError: true,
                async: $isAsync,
                args: $args,
                options: $options
            );
        }

        try {
            return self::handleProcessResult(
                $process,
                $pipes,
                $command,
                $args,
                $options,
                $startTime,
                $exitCode,
                $output,
                $error
            );
        } finally {
            self::cleanupProcess($process, $pipes);
        }
    }

    /**
     * Execute a shell command and return its output as a string.
     *
     * This method uses the system shell to execute the command, which allows for
     * complex commands with pipes, redirects, and other shell features. It is
     * important to ensure that the command is properly escaped to prevent
     * command injection vulnerabilities.
     *
     * @param string $command The shell command to execute.
     * 
     * @return string|null Returns the output of the command if successful, or null on failure.
     *
     * @example - Example usage:
     * ```php
     * $output = Terminal::shell('echo "Hello, World!"');
     * 
     * if ($output !== null) {
     *     echo "Command output: $output";
     * } else {
     *     echo "Command execution failed.";
     * }
     * ```
     */
    public static function shell(string $command): ?string
    {
        $isWindows = Runtime::isPlatform('windows');
        $result = self::run(
            $isWindows ? 'cmd' : 'sh',
            $isWindows
                ? ['/c', $command]
                : ['-c', $command]
        );

        return $result->getOutput() ?: null;
    }

    /**
     * Starts a command as a detached background process.
     *
     * Supports both Windows and Unix-like systems. On Linux/macOS, the process PID
     * is returned directly. On Windows, the PID is read from the optional PID pipe
     * written by the child process.
     *
     * Supported options:
     * - `cwd` (string): Working directory for the command.
     * - `pid-pipe` (string): PID file or Windows pipe path.
     * - `stdout` (?string): Redirect stdout to a file.
     * - `stderr` (?string): Redirect stderr to a file.
     *
     * @param string $command Command to execute.
     * @param array{
     *     cwd?: string,
     *     pid-pipe?: string,
     *     stdout?: string,
     *     stderr?: string
     * } $options Execution options.
     *
     * @return int|null The background process PID, or null on failure.
     */
    public static function async(string $command, array $options = []): ?int
    {
        $pipe = null;
        $previousCwd = null;
        $cwd = $options['cwd'] ?? null;

        if ($cwd) {
            $previousCwd = getcwd();

            if ($previousCwd !== false) {
                chdir($cwd);
            }
        }

        $pidPipe = $options['pid-pipe'] ?? null;
        $stdout  = $options['stdout'] ?? $options['output'] ?? null;
        $stderr  = $options['stderr'] ?? $options['error'] ?? null;
        $isWindows = Runtime::isPlatform('windows');

        try {
            if ($isWindows && is_string($pidPipe)) {
                $pipe = @fopen($pidPipe, 'r+') ?: null;
            }

            $pid = $isWindows
                ? self::asyncWindows($command, $stdout, $stderr)
                : self::asyncLinux($command, $pidPipe, $stdout, $stderr);

            $pid = ($pid && $pid > 0) ? $pid : null;

            if ($pipe) {
                return self::readPidPipe($pipe) ?: $pid;
            }

            return $pid;
        } finally {
            if ($previousCwd !== false && $previousCwd !== null) {
                chdir($previousCwd);
            }

            if(is_resource($pipe)){
                fclose($pipe);
            }
        }
    }

    /**
     * Execute a shell command and capture its output and exit code.
     * 
     * This method provides a unified interface for executing commands, 
     * with options to suppress errors and choose between `exec` and `shell_exec`. 
     * It returns the last line of output or null on failure, while also populating 
     * the output array and result code by reference.
     * 
     * @param string $command The command to execute.
     * @param bool $viaShell Whether to execute the command via `shell_exec` (default: false).
     * @param array &$output Output lines of the executed command (default: `[]`).
     * @param int &$resultCode Exit status code of the executed command (default: `STATUS_ERROR`).
     * 
     * @return string|null Return the last line of the command output, or null on error.
     * @internal Always suppress error.
     * 
     * @see self::run() For a more robust and secure command execution method with detailed results.
     * @see self::shell() For executing commands through the system shell with support for complex syntax.
     */
    public static function exec(
        string $command, 
        bool $viaShell = false,
        ?array &$output = null, 
        int &$resultCode = STATUS_ERROR
    ): ?string
    {
        $output = [];
        $devNull = Runtime::isPlatform('windows') ? ' 2>nul' : ' 2>/dev/null';

        if(str_contains($command, $devNull)){
            $devNull = '';
        }

        if(!$viaShell){
            $result = exec("{$command}{$devNull}", $output, $resultCode);

            if ($result === false) {
                return null;
            }

            return $result;
        }

        $result = shell_exec("{$command}{$devNull}");

        if ($result === null || $result === false) {
            $resultCode = STATUS_ERROR;
            return null;
        }

        $resultCode = STATUS_SUCCESS;

        if($output !== null){
            $output = explode(PHP_EOL, $result);
        }

        return trim((string) $result);
    }
    
    /**
     * Check whether a binary exists in the system PATH.
     *
     * This method resolves the executable using OS-specific commands:
     * - Windows: `where`
     * - Unix/Linux/macOS: `command -v`
     *
     * It returns true if the binary is found in PATH and produces output.
     *
     * @param string $bin The binary name to check (e.g. "php", "git").
     * 
     * @return bool True if the binary exists in system PATH.
     */
    public static function binExists(string $bin): bool
    {
        $cmd = Runtime::isPlatform('windows')
            ? "where {$bin} 2>nul"
            : "command -v {$bin} 2>/dev/null";

        $output = shell_exec($cmd);

        return !empty(trim((string) $output));
    }

    /**
     * Validate whether a binary reference is safe to execute.
     *
     * If the value contains a directory separator, it is treated as a path
     * and validated using filesystem safety rules.
     *
     * Otherwise, it is treated as a command name and validated as a shell-safe identifier.
     *
     * @param string $bin Binary name or full executable path.
     * 
     * @return bool True if the binary reference is considered safe.
     */
    public static function isSafeBinaryPath(string $bin): bool
    {
        if (str_contains($bin, '/') || str_contains($bin, '\\')) {
            return self::isSafeShellPath($bin);
        }

        return self::isSafeShellArgument($bin);
    }

    /**
     * Validate a shell argument for unsafe characters.
     *
     * This prevents command injection by rejecting characters commonly used
     * for shell operations such as pipes, redirects, and command chaining.
     *
     * Note: This does NOT validate filesystem paths.
     *
     * @param string $value The argument to validate.
     * 
     * @return bool True if the argument is safe for shell usage.
     */
    public static function isSafeShellArgument(string $value): bool
    {
        return !preg_match('/[<>|;&$`\\\[\]\{\}\(\)]/', $value);
    }

    /**
     * Validate a filesystem path string for safe usage.
     *
     * This method ensures the path does not contain:
     * - null bytes
     * - directory traversal sequences
     * - control characters
     * - unsafe whitespace (optional)
     *
     * It does NOT validate whether the path exists.
     *
     * @param string $value The filesystem path to validate.
     * @param bool $allowSpace Whether spaces are allowed in the path.
     * @return bool True if the path is considered safe.
     */
    public static function isSafeShellPath(string $value, bool $allowSpace = false): bool
    {
        if ($value === '' || str_contains($value, "\0")) {
            return false;
        }

        if (str_contains($value, '../') || str_contains($value, './')) {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            return false;
        }

        if (!$allowSpace && str_contains($value, ' ')) {
            return false;
        }

        return true;
    }

    /**
     * Checks if the terminal supports ANSI escape codes for color output.
     *
     * @param int $std The std resource to check for color support 
     *          (e.g, `Terminal::STD_OUT`, `Terminal::STD_ERR` or `Terminal::STD_IN`).
     * 
     * @return bool Returns true if color output is supported, false otherwise.
     */
    public static function isColorSupported(int $std = self::STD_OUT): bool
    {
        if((self::$isSupported['colors'][$std] ?? null) !== null){
            return self::$isSupported['colors'][$std];
        }

        if (!self::isColorDisabled()) {
            if (Runtime::isPlatform('windows')) {
                return self::$isSupported['colors'][$std] = getenv('WT_SESSION') || self::isWindowsTerminal($std);
            }

            return self::$isSupported['colors'][$std] = (int) trim(@self::exec('tput colors')) > 0;
        }

        return self::$isSupported['colors'][$std] = false;
    }

    /**
     * Checks if the terminal supports ANSI escape codes, including color and text formatting.
     *
     * @param int $std The std resource to check for ANSI support 
     *          (e.g, `Terminal::STD_OUT`, `Terminal::STD_ERR` or `Terminal::STD_IN`).
     * 
     * @return bool Returns true if ANSI escape codes are supported, false otherwise.
     */
    public static function isAnsiSupported(int $std = self::STD_OUT): bool
    {
        if ((self::$isSupported['ansi'][$std] ?? null) !== null) {
            return self::$isSupported['ansi'][$std];
        }

        self::$isSupported['ansi'][$std] = false;

        if (!self::isAnsiDisabled()) {
            self::$isSupported['ansi'][$std] = Runtime::isPlatform('windows') 
                ? getenv('ANSICON') === 'ON' || getenv('WT_SESSION') !== false
                :  self::isLinuxAnsi();
        }

        return self::$isSupported['ansi'][$std];
    }

    /**
     * Determines if PTY (Pseudo-Terminal) is supported on the current system.
     *
     * @return bool Return true if PTY is supported, false otherwise.
     */
    public static function isPtySupported(): bool
    {
        static $ptyResult;

        if (null !== $ptyResult) {
            return $ptyResult;
        }

        if ('\\' === DIRECTORY_SEPARATOR) {
            return $ptyResult = false;
        }

        return $ptyResult = (
            self::isStreamSupports('posix_isatty', self::STD_OUT) || 
            (bool) @proc_open('echo 1 >/dev/null', [['pty'], ['pty'], ['pty']], $pipes)
        );
    }

    /**
     * Checks if the current system supports TTY (Teletypewriter).
     *
     * @return bool Return true if TTY is supported, false otherwise.
     */
    public static function isTtySupported(): bool
    {
        static $ttyResult;
        return $ttyResult ??= (
            '/' === DIRECTORY_SEPARATOR 
            && self::isStreamSupports('stream_isatty', self::STD_OUT)
        );
    }

    /**
     * Checks whether the no color is available in environment.
     *
     * @return bool Return true if color is disabled, false otherwise.
     */
    public static function isColorDisabled(): bool
    {
        return (
            self::hasArgument('--no-color') || 
            isset($_SERVER['NO_COLOR']) || 
            getenv('NO_COLOR') !== false
        );
    }

    /**
     * Determines if ANSI escape codes are disabled explicitly.
     * 
     * @return bool Returns `true` if ANSI escape codes are disabled, `false` otherwise.
     */
    public static function isAnsiDisabled(): bool
    {
        return (
            self::hasArgument('--no-ansi') || 
            isset($_SERVER['DISABLE_ANSI']) || 
            getenv('DISABLE_ANSI') !== false
        );
    }

    /**
     * Determines if the current terminal is a supported macOS terminal.
     *
     * @return bool Return true if the terminal is a supported macOS terminal, false otherwise.
     */
    public static function isMacTerminal(): bool
    {
        static $macResult = null;

        if ($macResult !== null) {
            return $macResult;
        }

        $term = strtolower(getenv('TERM_PROGRAM') ?: (getenv('TERM') ?: ''));

        if ($term) {
            return $macResult = in_array($term, ['hyper', 'apple_terminal', 'xterm-256color']) 
            || (
                $term === 'iterm' 
                && version_compare((string) getenv('TERM_PROGRAM_VERSION'), '3.4', '>=')
            );
        }

        return $macResult = false;
    }

    /**
     * Determines if the current terminal is a supported Linux terminal.
     *
     * @return bool Return true if the terminal is a supported Linux terminal, false otherwise.
     */
    public static function isLinuxTerminal(): bool
    {
        static $unixResult = null;

        if ($unixResult !== null) {
            return $unixResult;
        }

        if (stripos(PHP_OS, 'Linux') === 0) {
            return $unixResult = true;
        }

        $term = getenv('TERM_PROGRAM') ?:  getenv('TERM');

        if($term !== false){
            return $unixResult = in_array(
                strtolower($term), 
                ['xterm', 'linux', 'xterm-256color', 'gnome-terminal', 'konsole', 'terminator']
            );
        }
        return $unixResult = false;
    }

    /**
     * Checks whether the stream resource on windows is terminal.
     *
     * @param resource|string|int $resource The resource type to check 
     *      (e.g. `Terminal::STD_*`, `STDIN`, `STDOUT`).
     * 
     * @return bool Return true if is windows terminal, false otherwise.
     */
    public static function isWindowsTerminal(mixed $resource = self::STD_IN): bool
    {
        return self::isStreamSupports('sapi_windows_vt100_support', $resource) ||
            isset($_SERVER['ANSICON']) || 
            getenv('ANSICON') !== false || 
            getenv('ConEmuANSI') === 'ON' || 
            getenv('TERM') === 'xterm';
    }

    /**
     * Checks whether the current stream resource supports or refers to a valid terminal type device.
     *
     * @param string $function Function name to check.
     * @param resource|string|int $resource Resource to handle (e.g. `Terminal::STD_*`, `STDIN`, `STDOUT`).
     * 
     * @return bool Return true if stream resource is supported, otherwise false.
     */
    public static function isStreamSupports(string $function, mixed $resource = self::STD_OUT): bool
    {
        if (!function_exists($function)) {
            return false;
        }

        if(ENVIRONMENT === 'testing'){
            return true;
        }

        return @$function(self::getStd($resource));
    }

    /**
     * Determine whether a PID process is still running.
     * 
     * @param int $pid Process ID.
     * 
     * @return bool Return true if process is running
     */
    public static function isProcessRunning(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (Runtime::isPlatform('windows')) {
            $output = [];

            exec(
                'tasklist /FI ' . escapeshellarg("PID eq $pid") . ' 2>NUL',
                $output,
                $code
            );

            return $code === 0 && count($output) > 1;
        }

        if (is_dir("/proc/$pid")) {
            return true;
        }

        return function_exists('posix_kill') && posix_kill($pid, 0);
    }

    /**
     * Check if command is help command.
     * 
     * @param string|array|null $command Command name to check or command array options.
     * 
     * @return bool Return true if command is help, false otherwise.
     */
    public static function isHelp(string|array|null $command = null): bool 
    {
        if(!$command){
            return self::hasArgument('--help') || self::hasArgument('-h');
        }

        $command = $command['options'] ?? $command;

        if(is_string($command)){
            return preg_match('/^(-h|--help)$/', $command) === 1;
        }

        foreach($command as $arg){
            $help = ltrim($arg, '-');

            if ($help === 'help' || $help === 'h') {
                return true;
            }
        }

        return false;
    }
    
    /**
     * Terminate a running process.
     * 
     * This method attempts to gracefully terminate the process first (SIGTERM), and if that fails 
     * or if `$force` is true, it will forcefully kill the process (SIGKILL).
     * 
     * @param int $pid Process ID.
     * @param bool $force Forcefully terminate the process.
     * 
     * @return bool Return true if termination was successful
     */
    public static function killProcess(int $pid, bool $force = false): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (!self::isProcessRunning($pid)) {
            return true;
        }

        if (Runtime::isPlatform('windows')) {
            $signal = $force ? ' /F' : '';

            exec(
                'taskkill' . $signal . ' /PID ' . $pid . ' >NUL 2>&1',
                $output,
                $returnCode
            );

            return $returnCode === 0;
        }

        if (!function_exists('posix_kill')) {
            return false;
        }

        return posix_kill($pid, $force ? SIGKILL : SIGTERM);
    }

    /**
     * Wait for a process to complete.
     * 
     * This method polls the process status at regular intervals until it exits or a timeout occurs.
     *
     * @param int $pid The process ID to wait.
     * @param int $timeout Timeout in seconds (0 = no timeout).
     * @param float $delay Poll delay in seconds (e.g. 0.1 = 100ms).
     *
     * @return int|null Returns exit code, or null on timeout/error.
     */
    public static function waitForProcess(
        int $pid,
        int $timeout = 0,
        float $delay = 0.1
    ): ?int 
    {
        if ($pid <= 0) {
            return 0;
        }

        $start = microtime(true);

        while (self::isProcessRunning($pid)) {
            if ($timeout > 0 && (microtime(true) - $start) >= $timeout) {
                return null;
            }

            uwait($delay);
        }

        if (!Runtime::isPlatform('windows') && function_exists('pcntl_waitpid')) {
            $status = 0;
            pcntl_waitpid($pid, $status, WNOHANG);

            if (pcntl_wifexited($status)) {
                return (int) pcntl_wexitstatus($status);
            }
        }

        return 0;
    }

    /**
     * Run any PHP file asynchronously in the background.
     *
     * Linux/macOS: returns the PID of the background process.  
     * Windows: launches detached; PID is not reliable (returns null).
     *
     * @param string      $phpFile        Full path to the PHP file to execute.
     * @param array       $arguments      Arguments to pass (key=value, JSON for arrays).
     * @param string|null $phpPath        Full path to the PHP CLI binary. Auto-detected if null.
     * @param string|null $cwd            Optional working directory for the PHP process.
     * @param string|null $stdout         Option stdout redirect file (default: `null`).
     * @param int|null    $processTimeout Optional timeout in seconds to wait for process completion.
     *
     * @return int|null Returns the background process PID on Unix, null on Windows or failure.
     * @throws RuntimeException If the PHP file does not exist or PHP CLI cannot be found.
     * 
     * @see self::async()
     *
     * **Notes:**
     * > - For web requests, avoid using `$processTimeout` as it will block the request.
     * >  Use logs or external monitoring to track process progress instead.
     * > - Arguments passed as arrays will be JSON-encoded automatically.
     * > - Logs capture both stdout and stderr.
     */
    public static function runPhpAsync(
        string $phpFile,
        array $arguments = [],
        ?string $phpPath = null,
        ?string $cwd = null,
        ?string $stdout = null,
        ?int $processTimeout = null
    ): ?int 
    {
        if (!is_file($phpFile)) {
            throw new RuntimeException(sprintf(
                'Invalid file: "%s" is not a valid PHP file',
                $phpFile
            ));
        }

        $phpPath ??= (self::whichPhp() ?? PHP_BINARY);

        if(!$phpPath){
            throw new RuntimeException('Unable to locate PHP CLI executable.');
        }

        $phpPath  = escapeshellarg($phpPath);
        $phpFile = escapeshellarg($phpFile);
        $pidPipe = null;
        
        if(Runtime::isPlatform('windows')){
            $pidPipe = Terminal::createTempPipePath('luminova_async_run_legacy');

            if ($pidPipe !== null) {
                $arguments['pid-pipe'] = $pidPipe;
            }
        }

        $arguments = self::escapeArguments($arguments);
        $command = "$phpPath -f $phpFile";
        
        if($arguments !== []){
            $command .= ' ' . implode(' ', $arguments);
        }

        $pid = self::async(
            $command,
            [
                'pid-pipe' => $pidPipe,
                'stdout'  => $stdout,
                'cwd'     => $cwd
            ]
        );

        if ($pid > 0 && $processTimeout > 0) {
            $exitCode = self::waitForProcess($pid, $processTimeout);

            if ($exitCode === null) {
                self::killProcess($pid, true);
            }
        }

        return $pid;
    }

    /**
     * Creates a temporary IPC pipe path for command communication.
     *
     * Attempts to use a Windows named pipe first, then falls back to a writable
     * file-based pipe. The returned path is escaped for safe shell usage.
     *
     * @param string|null $namespace Optional pipe namespace prefix.
     *
     * @return string|null Escaped pipe path or null when no pipe is available.
     */
    public static function createTempPipePath(?string $namespace = null): ?string
    {
        $namespace ??= 'luminova_system_command_';
        $id = bin2hex(random_bytes(6));

        $paths = [
            Runtime::isPlatform('windows')
                ? "\\\\.\\pipe\\{$namespace}{$id}"
                : null,
            Luminova::root("/writeable/.pipe/{$namespace}", "{$id}.txt"),
        ];

        foreach ($paths as $path) {
            if ($path === null) {
                continue;
            }

            $handle = @fopen($path, 'r+');

            if ($handle === false) {
                continue;
            }

            fclose($handle);

            return $path;
        }

        return null;
    }

    /**
     * Checks whether system controller has requested command and run the command.
     *
     * @param string $command Command name to check.
     * @param array $options Command compiled arguments.
     * 
     * @return bool Return true if command exist, false otherwise.
     * @internal Used in router to execute controller command.
     */
    public static function call(string $command, array $options): bool
    {
        static $input = null;

        if(Novakit::hasCommand($command, 'system')){
            if(!$input instanceof Input){
                $input = new Input($options);
            }else{
                $input->replace($options);
            }

            return Novakit::execute($input, $options, 'system') === STATUS_SUCCESS;
        }

        return false;
    }

    /**
     * Checks whether framework has the requested command.
     *
     * @param string $command Command name to check.
     * 
     * @return bool Return true if command exist, false otherwise.
     */
    public static function hasCommand(string $command): bool
    {
        return Novakit::has($command);
    }

    /**
     * Determines if a specific command argument is present.
     *
     * Supports both short (-f) and long (--flag) forms.
     *
     * @param string $name The command argument to search for (with or without leading dashes).
     *
     * @return bool Returns true if the argument exists, false otherwise.
     */
    public static function hasArgument(string $name): bool
    {
        $normalized = ltrim($name, '-');

        foreach ($_SERVER['argv'] ?? [] as $arg) {
            if ($name === $arg || ltrim($arg, '-') === $normalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retrieves key system and environment information in a structured array format.
     *
     * This method collects details about the PHP runtime, operating system,
     * terminal environment, and framework versions to provide a summary
     * suitable for diagnostics or display in CLI tools.
     *
     * @return array<int,array{Name:string,Value:string}> Return an associative array of system information.
     */
    public static function getSystemInfo(): array 
    {
        if(self::$session['metadata'] !== null){
            return self::$session['metadata'];
        }

        return self::$session['metadata'] = [
            ['Name' => 'PHP Version', 'Value' => PHP_VERSION],
            ['Name' => 'App Version', 'Value' => APP_VERSION],
            ['Name' => 'Framework Version', 'Value' => Luminova::VERSION],
            ['Name' => 'Novakit Version', 'Value' => Luminova::NOVAKIT_VERSION],
            ['Name' => 'OS Name', 'Value' => php_uname('s')],
            ['Name' => 'OS Version', 'Value' => php_uname('v')],
            ['Name' => 'OS Model', 'Value' => self::getSystemModel()],
            ['Name' => 'Machine Type', 'Value' => php_uname('m')],
            ['Name' => 'Host Name', 'Value' => php_uname('n')],
            ['Name' => 'MAC Address', 'Value' => IP::getMacAddress()],
            ['Name' => 'PID','Value' =>  self::getPid()],
            ['Name' => 'PPID','Value' =>  self::getParentPid()],
            ['Name' => 'PHP User', 'Value' => get_current_user()],
            ['Name' => 'User Home', 'Value' => self::userHome()],
            ['Name' => 'Whoami', 'Value' => self::whoami() ?: 'Unavailable'],
            ['Name' => 'Terminal Name','Value' =>  self::getTerminalName()],
            ['Name' => 'Terminal Width', 'Value' => self::getHeight()],
            ['Name' => 'Terminal Height', 'Value' => self::getWidth()],
            ['Name' => 'Color Supported', 'Value' => self::isColorSupported() ? 'Yes' : 'No'],
            ['Name' => 'ANSI Supported', 'Value' => self::isAnsiSupported() ? 'Likely Yes' : 'Unknown/No'],
            ['Name' => 'PHP Binary', 'Value' => self::whichPhp()],
            ['Name' => 'Shell', 'Value' => getenv('SHELL') ?: getenv('ComSpec') ?: 'Unknown'],
            ['Name' => 'TERM Variable', 'Value' => getenv('TERM') ?: 'Unknown']
        ];
    }

    /**
     * Generates a consistent and unique system identifier for CLI authentication.
     *
     * This method constructs a persistable identifier by hashing a combination of
     * machine-specific and user-specific data, including the MAC address and key 
     * environment/system values. The result is a unique hash that varies across
     * machines, users, or terminal sessions.
     *
     * @param string $prefix Optional prefix to prepend (default: '').
     * @param string $algo Hashing algorithm to use (default: 'sha256').
     * @param bool $binary Whether to return raw binary output (default: false).
     *
     * @return string Return a hashed system identifier based on the specified algorithm.
     */
    public static function getSystemId(
        string $prefix = '', 
        string $algo = 'sha256',  
        bool $binary = false
    ): string
    {
        if(self::$session['id'] !== null){
            return self::$session['id'];
        }

        $info = [
            php_uname('n'),
            php_uname('v'),
            php_uname('m'),
            Luminova::VERSION,
            Luminova::NOVAKIT_VERSION,
            IP::getMacAddress(),
            self::getSystemModel(),
            get_current_user() ?: self::whoami(),
            self::userHome(),
            getenv('SHELL') ?: getenv('ComSpec') ?: 'Unknown',
            getenv('TERM') ?: 'Unknown'
        ];

        return self::$session['id'] = $prefix . Luminova::hash(
            $algo, 
            implode('|', $info), 
            $binary,
            fallbackAlgo: null
        );
    }

    /**
     * Get the current process PID (validated).
     *
     * This always returns the PID of the running PHP process
     * and guarantees a positive integer.
     *
     * @return int Return current PID or 0 if unavailable.
     */
    public static function getPid(): int 
    {
        $pid = (int) getmypid();
        return $pid > 0 ? $pid : 0;
    }

    /**
     * Get the parent process ID (PPID) of the current process.
     *
     * Uses platform-native tools:
     * - Unix-like systems: `ps`
     * - Windows: `wmic`
     *
     * The value is cached per session.
     *
     * @return int Parent process ID, or 0 if unavailable.
     */
    public static function getParentPid(): int
    {
        if (self::$session['ppid'] !== null) {
            return self::$session['ppid'];
        }

        $ppid = 0;
        $pid  = getmypid();

        if (Runtime::isPlatform('windows')) {
            $output = self::exec(
                "wmic process where (ProcessId={$pid}) get ParentProcessId /value"
            );

            if ($output && preg_match('/ParentProcessId=(\d+)/', $output, $m)) {
                $ppid = (int) $m[1];
            }
        } else {
            $output = self::exec("ps -o ppid= -p {$pid}");

            if ($output !== null) {
                $ppid = (int) trim($output);
            }
        }

        return self::$session['ppid'] = max(0, $ppid);
    }

    /**
     * Retrieve the PID of a background Windows process from a pipe.
     * 
     * Supports two sources:
     * - Stream resource (named pipe / proc handle) — preferred
     * - Temporary PID file — fallback
     *
     * @param resource|string $source Pipe resource or pipe name.
     * @param float $timeout Maximum time in seconds to wait for the PID.
     *
     * @return int|null Return the PID if read successfully, null otherwise.
     */
    public static function readPidPipe(mixed $source, float $timeout = 2.0): ?int
    {
        if (is_string($source)) {
            $file = $source;
            $source = @fopen($source, 'rb');

            if ($source === false) {
                if (is_file($file)) {
                    return (int) trim(file_get_contents($file));
                }

                return null;
            }
        }

        if (!is_resource($source)) {
            return null;
        }

        stream_set_blocking($source, false);

        $start = microtime(true);
        $pid = null;

        while ((microtime(true) - $start) < $timeout) {
            $line = fgets($source);

            if ($line !== false) {
                $pid = (int) trim($line);
                break;
            }

            uwait(0.01);
        }

        fclose($source);
        return $pid ?: null;
    }

    /**
     * Retrieve the system's model name (e.g., MacBook Pro, Dell XPS).
     *
     * @return string Return model name or `Unknown` if not found.
     */
    public static function getSystemModel(): string
    {
        $model = null;

        if (PHP_OS_FAMILY === 'Darwin') {
            $model = self::exec("sysctl -n hw.model");
        }elseif (PHP_OS_FAMILY === 'Windows') {
            $output = self::exec('wmic computersystem get model /value');
            if (preg_match('/Model=(.*)/i', $output, $matches)) {
                $model = $matches[1];
            }
        }elseif (PHP_OS_FAMILY === 'Linux') {
            $model = @file_get_contents('/sys/devices/virtual/dmi/id/product_name');

            if (!$model) {
                $model = self::exec('dmidecode -s system-product-name');
            }
        }

        if(!$model){
            return self::$session['model'] = 'Unknown';
        }

        return self::$session['model'] = trim($model) ?: 'Unknown';
    }

    /**
     * Retrieves the name of the terminal in use.
     *
     * For Windows, it tries to detect PowerShell or Command Prompt.
     * On Unix-based systems, it returns the TTY device name.
     *
     * @return string Terminal name or 'N/A' if undetectable.
     */
    public static function getTerminalName(): string 
    {
        if (Runtime::isPlatform('windows')) {
            if (getenv('PSModulePath') !== false) {
                return self::$session['name'] = 'PowerShell';
            }

            $comSpec = getenv('ComSpec');
            return self::$session['name'] = ($comSpec ? basename($comSpec) : 'N/A');
        }

        return self::$session['name'] = trim(self::exec('tty') ?? 'N/A');
    }

    /**
     * Read input from STDIN, supporting single-line or EOF-based input.
     *
     * This is a convenience wrapper around {@see read()} for non-interactive use.
     * It is intended for piped input or bulk data, not user prompts.
     *
     * @param string $default Default value returned if input is empty or reading fails.
     * @param bool $eof Read until EOF if true, otherwise read a single line.
     * @param bool $newStream Open a new STDIN stream as a separate handle.
     *
     * @return string Returns trimmed input string or the default value.
     */
    public static function readInput(string $default = '', bool $eof = true, bool $newStream = false): string
    {
        return self::read($default, $eof, $newStream);
    }

    /**
     * Determine whether the given text ends with a newline.
     *
     * This checks for a trailing line break using `\n`, which also covers
     * Windows-style endings (`\r\n`) since they always terminate with `\n`.
     *
     * @param string $text The text to evaluate.
     *
     * @return bool True if the text ends with a newline, false otherwise.
     */
    private static function isNewline(string $text): bool 
    {
        return self::$isPrintedNewline = (
            $text !== '' 
            && str_ends_with($text, PHP_EOL)
        );
    }

    /**
     * Display an card-block message style in the console.
     *
     * @param string $text The message to display.
     * @param int $std The handler.
     * @param string|null $foreground Optional foreground color (default: blue).
     * @param string|null $background Optional background color (default: none).
     * @param int|null $width Optional width of the block (default: auto).
     *
     * @return void
     */
    private static function card(
        string $text, 
        int $std,
        ?string $foreground = 'blue', 
        ?string $background = null,
        ?int $width = null
    ): void
    {
        if(($foreground || $background) && !self::isColorSupported($std)){
            $foreground = $background = null;
        }

        self::fwrite(
            Text::block($text, Text::LEFT, 1, $foreground, $background, width: $width),
            $std
        );
    }

    /**
     * Escapes command arguments for safe shell execution.
     *
     * Positional arguments are escaped as values. Associative arguments are
     * converted to `key=value` pairs before being escaped.
     *
     * Only scalar values are supported. A non-scalar value will throw an exception.
     *
     * @param array<int|string,mixed> $arguments Command arguments.
     *
     * @return array<int,string> Escaped shell arguments.
     *
     * @throws InvalidArgumentException If an argument value is not scalar.
     */
    public static function escapeArguments(array $arguments): array
    {
        $escaped = [];

        foreach ($arguments as $key => $value) {
            if ($value !== null && !is_scalar($value) && !is_array($value)) {
                throw new InvalidArgumentException(sprintf(
                    'Invalid command argument "%s", type "%s".',
                    $key,
                    gettype($value)
                ));
            }

            $value = is_array($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_BIGINT_AS_STRING)
                : (string) $value;

            $escaped[] = is_int($key)
                ? escapeshellarg($value)
                : escapeshellarg($key . '=' . $value);
        }

        return $escaped;
    }

    /**
     * Add help information.
     * 
     * @param array $options Help line options.
     * @param string $key Help line key.
     * @param string $leftPadding
     * 
     * @return void
     */
    private static function printHelp(array $options, string $key, string $leftPadding): void 
    {
        if($options === []){
            return;
        }
        
        $color = self::isColorSupported() 
            ? (($key === 'usages') ? 'cyan' : (($key === 'usages') ? 'lightYellow' : 'lightGreen'))
            : null;
        self::writeln(ucfirst($key) . ':', 'lightYellow');

        $largest = 0;

        if($key === 'options'){
            foreach(array_keys($options) as $option){
                $length = strlen($option);

                if($length > $largest){
                    $largest = $length;
                }
            }
        }

        $rightPadding = Text::padding('', 9, Text::RIGHT);
        
        foreach($options as $info => $value){
            $value = trim($value);
            
            if($key === 'options'){
                $label = is_string($info) ? Color::style($info, $color) : '';
                $spacing = Text::padding('', ($largest + 6) - strlen($info), Text::RIGHT);

                self::writeln("{$leftPadding}{$label}{$spacing}{$value}");
            }else{
                if(is_string($info)){ 
                    $info  = ($color === null) ? $info : Color::style($info, $color);

                    self::writeln($leftPadding . $info);
                    self::writeln($rightPadding . $value);
                }else{
                    self::writeln($leftPadding . $value, ($key === 'usages') ? $color : null);
                }
            }
        }
    }

    /**
     * Safely apply ANSI formatting acknowledging `--no-ansi` flag.
     * 
     * @param string $text The text to be formatted.
     * @param string $format The format to be used.
     * 
     * @return string Return the formatted text.
     */
    private static function applyAnsi(string $text, string $format): string 
    {
        if(!self::isAnsiSupported()){
            return $text;
        }

        return "\033[{$format}{$text}\033[0m";
    }

    /**
     * Get table corners.
     * 
     * @param string $position The corner position.
     * 
     * @return string Return the table corner based on position.
     */
    private static function getTableCorner(string $position): string
    {
        return match($position){
            'topLeft' => Text::corners('topLeft'),
            'topRight' => Text::corners('topRight'),
            'bottomLeft' => Text::corners('bottomLeft'),
            'bottomRight' => Text::corners('bottomRight'),
            'topConnector' => Text::corners('topConnector'),
            'bottomConnector' => Text::corners('bottomConnector'),
            'rightConnector' => Text::corners('rightConnector'),
            'leftConnector' => Text::corners('leftConnector'),
            'horizontal' => Text::corners('horizontal'),
            'crossings' => Text::corners('crossings'),
            'vertical' => Text::corners('vertical'),
            default => ''
        };
    }

    /**
     * Calculate the maximum width for each column header based on the header name
     * and the content in each row. The width is determined by the largest visual
     * length of any value in that column.
     *
     * @param string[] $headers The list of column headers.
     * @param array<int,array<string,string>> $rows The rows of table data, where each row is an associative array.
     *
     * @return array An array of maximum widths for each header, in the same order as $headers.
     */
    private static function getTableHeaderWidths(array $headers, array $rows): array 
    {
        $widths = [];

        foreach ($headers as $header) {
            $width = Text::largest((string) $header)[1];

            foreach ($rows as $row) {
                $width = max($width, Text::largest((string) ($row[$header] ?? ''))[1]);
            }

            $widths[] = $width;
        }

        return $widths;
    }

    /**
     * Calculate the maximum height (number of lines) needed for each row in the table,
     * based on wrapped content width and whether line breaks should be retained.
     *
     * @param array $headers The list of column headers.
     * @param array $rows The rows of table data.
     * @param array $widths The calculated widths for each column.
     * @param bool $isRetainNewline Whether to keep existing newlines when wrapping text.
     *
     * @return array An array of heights (line counts) for each row.
     */
    private static function getTableHeaderHeights(
        array $headers,
        array $rows,
        array $widths,
        bool $isRetainNewline
    ): array 
    {
        $heights = [];

        foreach ($rows as $row) {
            $height = 0;

            foreach ($headers as $index => $header) {
                $value = (string) ($row[$header] ?? '');

                if ($isRetainNewline) {
                    $value = Text::wrap($value, $widths[$index]);
                }

                $height = max($height, Text::height($value));
            }

            $heights[] = $height;
        }

        return $heights;
    }

    /**
     * Generates a horizontal border line for the table based on column widths.
     *
     * @param array $widths Array of column widths.
     * @param string $left Character used for the left corner of the border line.
     * @param string $connector Character used to connect columns within the border line.
     * @param string $right Character used for the right corner of the border line.
     * @param ?string $color Optional color to apply to the border line.
     * 
     * @return string Return formatted string representing the horizontal border line.
     */
    private static function tBorder(
        array $widths, 
        string $left, 
        string $connector, 
        string $right, 
        ?string $color
    ): string
    {
        $border = self::getTableCorner($left);
        foreach ($widths as $i => $width) {
            $border .= str_repeat(self::getTableCorner('horizontal'), $width + 2);
            $border .= $i < count($widths) - 1 
                ? self::getTableCorner($connector)
                : self::getTableCorner($right);
        }

        return Color::style($border, $color) . PHP_EOL;
    }
    
    /**
     * Generates a table row with formatted cell values or headers.
     *
     * @param array $row Array of cell values for each column in the row.
     * @param array $widths Array of column widths, matching the indices of $row.
     * @param ?string $foreground Optional color to apply to the cell content.
     * @param bool $isHeader Flag indicating if the row is a header row; applies bold styling if true.
     * 
     * @return string Return formatted string representing the row with each cell padded to its column width.
     */
    private static function trow(
        array $row, 
        array $widths, 
        ?string $foreground, 
        string $verticalBorder,
        bool $isHeader = false
    ): string
    {
        $tCell = $verticalBorder;

        foreach ($row as $i => $cell) {
            $tCell .= ' ' . Color::apply(
                str_pad($cell, $widths[$i]), 
                $isHeader ? Text::FONT_BOLD : Text::NO_FONT, 
                $foreground
            );
            $tCell .= ' ' . $verticalBorder;
        }

        return $tCell . PHP_EOL;
    }

     /**
     * Get user multiple selected options from input.
     * 
     * @param array $input The user input array.
     * @param array $options The prompted options.
     * 
     * @return array<string|int,mixed> $options The selected array keys and values.
     */
    private static function getInputValues(array $input, array $options): array
    {
        $result = [];
        foreach ($input as $value) {
            if (isset($options[$value]['key'], $options[$value]['value'])) {
                $result[$options[$value]['key']] = $options[$value]['value'];
            }
        }

        return $result;
    }

    /**
     * Display select options with key index as an identifier.
     * 
     * @param array<string,mixed> $options The options to display.
     * @param int $max The maximum padding end to apply.
     * 
     * @return void 
     */
    private static function writeOptions(array $options, int $max): void
    {
        $isColor = self::isColorSupported();

        foreach ($options as $key => $value) {
            $name = Text::padding('  [' . $key . ']  ', $max, Text::LEFT);
            $name = ($isColor ? Color::style($name, 'green') : $name);

            self::writeln($name . Text::wrap($value['value'], 125, $max));
        }
    }

    /**
     * Generates and returns the formatted menu list with the selected option highlighted.
     *
     * @param array $options The list of options to display.
     * @param int $index The current selected index.
     * @param string $foreground The foreground color for the highlighted selection.
     * @param string|null $background The optional background color for the highlighted selection.
     * @param string|null $placeholder Optional placeholder text to display above the list (default: `null`).
     * 
     * @return string Return the formatted list output.
     */
    private static function tablistUpdate(
        array $options, 
        int $index,
        string $foreground = 'green', 
        ?string $background = null,
        ?string $placeholder = null
    ): string
    {
        self::clear();
        self::writeln(
            $placeholder ?: 'Use Arrow(↑/↓) or Tab to navigate, Enter to select:'
        );
        self::newLine();
        $list = '';

        foreach ($options as $i => $option) {
            $list .= ($i === $index) 
                ? Color::style("> {$option}", $foreground, $background) . "\n"
                : "  {$option}\n"
            ;
        }

        return $list;
    }

    /**
     * Checks if command is executing from the list of supports ANSI terminals.
     *
     * @return bool Return true if terminal is in list of ANSI supported, false otherwise.
     */
    private static function isLinuxAnsi(): bool
    {
        $term = getenv('TERM');
        if ($term !== false) {
            $supported = ['xterm', 'xterm-color', 'screen', 'screen-256color', 'tmux', 'linux'];
            foreach ($supported as $terminal) {
                if (str_contains($term, $terminal)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Force enables the specified feature (e.g., 'colors', 'ansi') for all standard streams 
     * (STDOUT, STDERR, STDIN) without checking for terminal support.
     * 
     * @param string $type The feature type to enable (e.g., 'colors', 'ansi').
     * 
     * @return void
     */
    private static function forceEnableSupport(string $type): void 
    {
        self::$isSupported[$type][self::STD_OUT] = true;
        self::$isSupported[$type][self::STD_ERR] = true;
        self::$isSupported[$type][self::STD_IN] = true;
    }

    /**
     * Validate process binary path.
     *
     * @param string $bin
     * @return array|null
     */
    private static function validateBinary(string $bin): ?array
    {
        if (!self::isSafeBinaryPath($bin)) {
            return [
                113,
                "Unsafe binary path/name: '{$bin}'"
            ];
        }

        if (!self::binExists($bin)) {
            return [
                127,
                "Command: '{$bin}' not found"
            ];
        }

        return null;
    }

    /**
     * Run process command.
     *
     * @param mixed $process
     * @param array $pipes
     * @param string $command
     * @param array $args
     * @param array{
     *     async?: bool,
     *     blocking?: bool,
     *     mergeStderr?: bool,
     *     timeout?: int,
     *     cwd?: string|null,
     *     env?: array|null,
     *     options?: array|null,
     *     throwOnError?: bool
     * } $options
     * @param float $startTime
     * @param int $exitCode
     * @param string $output
     * @param string $error
     * 
     * @return Result
     */
    private static function handleProcessResult(
        mixed $process,
        array &$pipes,
        string $command,
        array $args,
        array $options,
        float $startTime,
        int $exitCode,
        string $output,
        string $error
    ): Result 
    {
        $isAsync = (bool) ($options['async'] ?? false);
        $blocking = (bool) ($options['blocking'] ?? true);
        $mergeStderr = (bool) ($options['mergeStderr'] ?? false);
        $throwOnError = (bool) ($options['throwOnError'] ?? false);
        $timeout = (int) ($options['timeout'] ?? 0);

        $exitCode = -1;
        $status = proc_get_status($process);
        $pid = $status['pid'] ?? null;

        if (!empty($pipes[0])) {
            fclose($pipes[0]);
        }

        $status['end'] = null;

        if (!$isAsync) {
            foreach ($pipes as $idx => $pipe) {
                if ($idx === 0 || !is_resource($pipe)) {
                    continue;
                }

                stream_set_blocking($pipe, $blocking);

                if ($timeout > 0) {
                    stream_set_timeout($pipe, $timeout);
                }
            }

            do {
                $status = proc_get_status($process);

                if (!$status['running']) {
                    break;
                }

                if ($timeout > 0 && (microtime(true) - $startTime) >= $timeout) {
                    proc_terminate($process);

                    $hasError = true;
                    $exitCode = 124;
                    $output = "Process timeout after '{$timeout}' seconds";

                    break;
                }

                uwait(0.01);

            } while ($status['running']);

            $exitCode = $status['exitcode'] ?? -1;
            $status['end'] = microtime(true);

            if (!isset($hasError) || !$hasError) {
                if (isset($pipes[1])) {
                    $output = stream_get_contents($pipes[1]);
                }
            }

            $error = isset($pipes[2]) ? stream_get_contents($pipes[2]) : '';

            if ($exitCode === -1) {
                $finalStatus = proc_get_status($process);
                $exitCode = $finalStatus['exitcode'] ?? -1;
            }

            if ($exitCode === -1) {
                $exitCode = proc_close($process);
            } else {
                proc_close($process);
            }

            if ($exitCode !== 0 && empty($hasError)) {
                $hasError = true;
                $output .= "\nCommand failed: {$command}";
            }

            $process = null;
        }

        if ($mergeStderr) {
            $output = "{$output}\n{$error}";
        }

        $output = trim($output);

        if ($throwOnError && !empty($hasError)) {
            throw new RuntimeException($output, $exitCode);
        }

        $status['start'] = $startTime;

        return new Result(
            exitCode: $exitCode,
            output: $output,
            pid: $pid,
            hasError: !empty($hasError),
            async: $isAsync,
            args: $args,
            options: $options,
            status: $status
        );
    }

    /**
     * Cleanup process.
     *
     * @param mixed $process
     * @param array $pipes
     * 
     * @return void
     */
    private static function cleanupProcess(mixed &$process, array &$pipes): void
    {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        if ($process && is_resource($process)) {
            proc_close($process);
            $process = null;
        }
    }

    /**
     * Starts a detached background process on Unix-like systems.
     *
     * The process runs independently of the current request. Standard output and
     * standard error may be redirected separately. If no output files are
     * specified, both streams are discarded.
     *
     * If a PID pipe is provided, the process ID is written to it; otherwise, the
     * PID is returned through the shell output.
     *
     * @param string $command Command to execute.
     * @param string|null $pidPipe Optional file to store the process ID.
     * @param string|null $stdout Optional file to receive standard output.
     * @param string|null $stderr Optional file to receive standard error.
     *
     * @return int|null The process ID, or null if the process could not be started.
     */
    private static function asyncLinux(
        string $command,
        ?string $pidPipe = null,
        ?string $stdout = null,
        ?string $stderr = null
    ): ?int
    {
        $redirect = '';

        if ($stdout !== null) {
            $redirect .= ' 1> ' . escapeshellarg($stdout);
        }

        if ($stderr !== null) {
            $redirect .= ' 2> ' . escapeshellarg($stderr);
        }

        if ($stdout === null && $stderr === null) {
            $redirect = ' > /dev/null 2>&1';
        }

        $pid = $pidPipe
            ? ' echo $! > ' . escapeshellarg($pidPipe)
            : ' echo $!';

        $cmd = sprintf('%s%s &%s', $command, $redirect, $pid);

        $output = null;
        $code = null;

        exec($cmd, $output, $code);

        if ($code !== 0) {
            return null;
        }

        if (!empty($output) && is_numeric($output[0])) {
            return (int) $output[0];
        }

        return null;
    }

    /**
     * Starts a detached background process on Windows.
     *
     * The process is launched using `start /B`. Standard output and standard error
     * may be redirected independently. If neither stream is redirected, the
     * process inherits the default console handles.
     *
     * @param string $command Command to execute.
     * @param string|null $stdout Optional file to receive standard output.
     * @param string|null $stderr Optional file to receive standard error.
     *
     * @return int Always returns 0. The child process is responsible for recording
     *             its own PID when needed.
     */
    private static function asyncWindows(
        string $command,
        ?string $stdout = null,
        ?string $stderr = null
    ): ?int
    {
        $escaped = str_replace('"', '\"', $command);

        $redirect = '';

        if ($stdout !== null) {
            $redirect .= ' 1> ' . escapeshellarg($stdout);
        }

        if ($stderr !== null) {
            $redirect .= ' 2> ' . escapeshellarg($stderr);
        }

        $cmd = sprintf(
            'start "Async" /B cmd /c "%s%s"',
            $escaped,
            $redirect
        );

        $handle = popen($cmd, 'r');

        if ($handle) {
            pclose($handle);
        }

        return 0;
    }

    /**
     * Prompts the user to input a hidden password in a Unix-based terminal.
     *
     * @param string $message The message to display to the user prompting for the password.
     * @param int $timeout The maximum time in seconds to wait for user input before timing out.
     * @param bool $invisible Indicates whether password visibility is visible and prompt user if they wish to continue.
     *
     * @return string Return the entered password, or an empty string if no password was provided or an error occurred.
    */
    private static function getLinuxHiddenPassword(string $message, int $timeout, bool $invisible): string
    {
        $password = '';
        $command = "/usr/bin/env bash -c 'echo OK'";
        $continue = self::exec($command, true);
        $continue = ($continue === false || $continue === null) ? 'ERR' : trim($continue);

        if ($continue !== 'OK') {
            $continue = 'yes';

            if (!$invisible && self::visibility(false) === false) {
                $continue = self::prompt('
                    Your password may be visible while typing, do you wish to continue?', 
                    ['yes', 'no'], 
                    'required|in_array([yes,no])'
                );
            }
        }

        if ($continue !== 'no') {
            self::fwrite($message . ': ');

            if ($continue === 'yes') {
                self::visibility(false);
            }

            if ($timeout > 0) {
                $result = self::timeout(static function() {
                    self::newLine();
                    self::error("Error: Timeout exceeded. No input provided.");
                }, $timeout);

                if ($result) {
                    if ($continue === 'yes') {
                        self::visibility(true);
                    }
                    
                    return '';
                }
            }

            if ($continue === 'yes') {
                $password = self::input();
                self::visibility(true);

                return $password;
            }
            
            if ($continue === 'OK') {
                $command = "/usr/bin/env bash -c 'read -s inputPassword && echo \$inputPassword'";
                $password = self::exec($command, true);
                return !$password ? '' : trim($password);
            }
        }

        return $password;
    }

    /**
     * Retrieves potential executable paths for a given binary name by scanning the system PATH
     * and common installation directories.
     *
     * @param string $bin The name of the binary to search for (without extension).
     * @param array $sources Optional reference variable to 
     *          capture the original source paths found in the system PATH.
     *
     * @return array An array of unique directory paths where the binary may be located.
     */
    private static function getExecutablePaths(string $bin, array &$sources = []): array
    {
        $dirs = [];
        $sources = [];
        $paths = getenv('PATH');
        $isWindows = Runtime::isPlatform('windows');

        if($paths){
            $dirs = $isWindows
                ? explode(';', $paths)
                : explode(':', $paths);
        }

        $upper = ucfirst($bin);
        $cmd = shell_exec($isWindows
            ? "where {$bin} 2>nul"
            : "command -v {$bin} 2>/dev/null");

        if($cmd && ($cmdPath = trim($cmd)) !== ''){
            $sources = explode("\n", $cmdPath);

            foreach ($sources as $source) {
                $dirs[] = dirname(trim($source));
            }
        }

        if ($isWindows) {
            $dirs[] = "C:\\{$bin}";
            $dirs[] = "C:\\{$bin}\\bin";
            $dirs[] = "C:\\{$upper}";
            $dirs[] = "C:\\{$upper}\\bin";
            $dirs[] = "C:\\Program Files\\{$upper}";
            $dirs[] = "C:\\Program Files (x86)\\{$upper}";
            $dirs[] = "C:\\ProgramData\\{$bin}\\bin";
            $dirs[] = "C:\\ProgramData\\{$upper}\\bin";
            $dirs[] = 'C:\\ProgramData\\chocolatey\\bin';
            $dirs[] = getenv('SystemRoot') ? getenv('SystemRoot') . '\\System32' : null;
        } else{
            $dirs[] = '/usr/bin';
            $dirs[] = '/usr/local';
            $dirs[] = '/usr/local/bin';
            $dirs[] = "/usr/local/{$bin}/bin";
            $dirs[] = defined('PHP_BINDIR') ? PHP_BINDIR : null;

            if(!Runtime::isProduction()){
                $dirs[] = '/opt/homebrew/bin';
            }
        }

        if($bin === 'php'){
            $dirs[] = (defined('PHP_BINARY') && PHP_BINARY) ? dirname(PHP_BINARY) : null;

            if(!Runtime::isProduction()){
                if ($isWindows) {
                    $dirs[] = getenv('PHP_PATH');
                    $dirs[] = 'C:\\xampp\\php';
                    $dirs[] = 'C:\\wamp\\bin\\php';
                    $dirs[] = 'C:\\wamp64\\bin\\php';
                }else{
                    $dirs[] = '/Applications/XAMPP/xamppfiles/bin';
                }
            }
        }

        if($bin === 'composer'){
            $dirs[] = $isWindows 
                ? 'C:\\ProgramData\\ComposerSetup\\bin'
                : '/usr/local/php/bin';
        }

        $home = self::userHome();
        if($home){
            $dirs[] = $home;
            $dirs[] = $home . DIRECTORY_SEPARATOR . 'bin';

            if($isWindows){
                $dirs[] = "{$home}\\AppData\\Local\\{$bin}\\bin";
                $dirs[] = "{$home}\\AppData\\Roaming\\{$bin}\\vendor\\bin";
                $dirs[] = "{$home}\\AppData\\Local\\{$upper}\\bin";
                $dirs[] = "{$home}\\AppData\\Roaming\\{$upper}\\vendor\\bin";
                $dirs[] = "{$home}\\scoop\\shims";
            }else{
                $dirs[] = "{$home}/.{$bin}/vendor/bin";
                $dirs[] = "{$home}/.local/bin";
                $dirs[] = "{$home}/.config/{$bin}/bin";
                $dirs[] = "{$home}/.config/{$bin}/vendor/bin";
                $dirs[] = "{$home}/.{$bin}/bin";
                $dirs[] = "{$home}/.{$bin}";
            }
        }

        return self::normalizeCandidates($dirs);
    }

    /**
     * Scans the system PATH for executable candidates matching the given binary name.
     *
     * @param string $bin The name of the binary to search for (without extension).
     *
     * @return array An array of candidate executables, each containing 'path', 'version', and 'score'.
     */
    private static function scanPathCandidates(string $bin, ?string $version = null): array
    {
        $sources = [];
        $dirs = self::getExecutablePaths($bin, $sources);
        $extensions = Runtime::isPlatform('windows')
            ? (explode(';', getenv('PATHEXT') ?: '.exe;.bat;.cmd'))
            : ['', '.sh', '.bin', '.run'];

        if($bin === 'composer'){
            $extensions[] = '.phar';
        }

        $candidates = self::scanCandidates($dirs, $bin, $extensions, $version);

        if (!$version && $candidates === [] && $sources !== []) {
            foreach ($sources as $source) {
                $source = trim($source);

                if($source === ''){
                    continue;
                }

                $version = self::getBinaryVersion($source);
                $candidates[] = [
                    'path' => $source,
                    'version' => $version,
                    'score' => self::getBinaryVersionScore($version),
                ];
            }
        }

        return $candidates;
    }

    /**
     * Normalize and filter candidate directories by trimming, removing quotes, normalizing slashes,
     * and ensuring they exist as directories.
     *
     * @param array $dirs List of directory paths to normalize.
     *
     * @return array An array of normalized and valid directory paths.
     */
    private static function normalizeCandidates(array $dirs): array
    {
        $normalized = [];

        foreach ($dirs as $dir) {
            if (!$dir) {
                continue;
            }

            $dir = trim($dir);

            // remove wrapping quotes (Windows PATH sometimes does this)
            $dir = trim($dir, "\"'");

            // normalize slashes
            $dir = str_replace('\\', '/', $dir);

            // remove trailing slash
            $dir = rtrim($dir, '/');

            if($dir === '' || !is_dir($dir)){
                continue;
            }

            $normalized[$dir] = $dir;
        };

        return $normalized;
    }

    /**
     * Scans the specified directories for executable files matching the binary name and optional extensions.
     *
     * @param array $dirs List of directories to scan for candidates.
     * @param string $bin The base name of the binary to search for (without extension).
     * @param array $extensions Optional list of allowed file extensions (e.g., ['.exe', '.bat'] on Windows).
     * @param ?string $findVersion The version of the binary to search for.
     *
     * @return array An array of candidate executables, each containing 'path', 'version', and 'score'.
     */
    private static function scanCandidates(
        array $dirs, 
        string $bin, 
        array $extensions, 
        ?string $findVersion
    ): array
    {
        $candidates = [];

        foreach ($dirs as $dir) {
            if (!$dir) {
                continue;
            }

            $files = glob($dir . DIRECTORY_SEPARATOR . $bin . '*');

            if (!$files) {
                continue;
            }

            $pattern = preg_quote($bin, '/');

            foreach ($files as $file) {
                $info = pathinfo($file);
                $name = $info['filename'];
                $ext  = $info['extension'] ?? '';

                if (!preg_match('/^' . $pattern . '(?:[-._]?[0-9.]+)?$/i', $name)) {
                    continue;
                }

                if ($extensions) {
                    $entryExt = ($ext && preg_match('/^[a-zA-Z]{1,5}$/', $ext)) ? '.' . strtolower($ext) : '';

                    if (!in_array($entryExt, $extensions, true)) {
                        continue;
                    }
                }

                if (!is_file($file) || !is_executable($file)) {
                    continue;
                }

                $version = self::getBinaryVersion($file);
                $score = self::getBinaryVersionScore($version);

                if ($findVersion) {
                    $versionScore = self::getBinaryVersionScore($findVersion);

                    if ($score !== $versionScore) {
                        continue;
                    }
                }

                $candidates[] = [
                    'path'    => $file,
                    'version' => $version,
                    'score'   => $score,
                ];
            }
        }

        return $candidates;
    }

    /**
     * Resolves the best candidate executable from a list of candidates based on version and selection criteria.
     *
     * @param array $candidates List of candidate executables, each containing 'path', 'version', and 'score'.
     * @param bool $multiple Whether to return multiple candidates or just one.
     * @param bool $latest Whether to prioritize the latest version over the first found.
     *
     * @return array|string|null Return the resolved path(s) of the candidate(s), 
     *  or null if no candidates are available.
     */
    private static function resolveFromCandidates(array $candidates, bool $multiple, bool $latest): array|string|null
    {
        if ($candidates === []) {
            return null;
        }

        if ($multiple && !$latest) {
            return array_column($candidates, 'path');
        }

        if (!$multiple && !$latest) {
            return $candidates[0]['path'];
        }

        usort($candidates, static fn($a, $b) => $b['score'] <=> $a['score']);

        if ($multiple) {
            return array_column($candidates, 'path');
        }

        return $candidates[0]['path'];
    }

    /**
     * Calculate a version score for a given version string in the format "X.Y.Z".
     *
     * The score is calculated as (X * 10000) + (Y * 100) + Z, allowing for easy
     * comparison of versions where higher scores indicate newer versions.
     *
     * @param string|null $version The version string to evaluate, or null if unavailable.
     *
     * @return int Return the calculated version score, or 0 if the version is null or invalid.
     */
    private static function getBinaryVersionScore(?string $version): int
    {
        if (!$version) {
            return 0;
        }

        $parts = array_map('intval', explode('.', $version));

        return ($parts[0] ?? 0) * 10000
            + ($parts[1] ?? 0) * 100
            + ($parts[2] ?? 0);
    }

    /**
     * Extracts the version number from a binary file path using a regular expression.
     *
     * The method looks for patterns in the filename that match common version formats
     * such as "X.Y" or "X.Y.Z" and returns the first match found.
     *
     * @param string $path The file path of the binary to analyze.
     *
     * @return string|null Return the extracted version string if found, or null if no version pattern is detected.
     */
    private static function getBinaryVersion(string $path): ?string
    {
        if (preg_match('/(\d+\.\d+(\.\d+)?)/', basename($path), $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Scans the Windows registry for executable paths associated with a given binary name.
     *
     * The method checks both the local machine and current user registry keys under
     * "App Paths" for the specified binary, looking for entries that point to an executable file.
     *
     * @param string $bin The name of the binary to search for (without extension).
     * @param string|null $version Optional version string to match against found executables.
     *
     * @return string|null Return the path to the executable if found, or null if not found or on error.
     */
    private static function scanWindowsRegistry(string $bin, ?string $version = null): ?string
    {
        $keys = [
            'HKEY_LOCAL_MACHINE\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\\' . $bin . '.exe',
            'HKEY_CURRENT_USER\SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\\' . $bin . '.exe',
        ];

        foreach ($keys as $key) {
            $cmd = "reg query \"{$key}\" /ve";

            $output = shell_exec($cmd);
            if (!$output) {
                continue;
            }

            if (preg_match('/REG_SZ\s+(.+)/', $output, $m)) {
                $path = trim($m[1]);

                if (is_file($path)) {
                    return $path;

                    // if(!$version){
                    //    return $path;
                    // }
                    // 
                    // $detected = self::getBinaryVersion($path);

                    // if(!$detected){
                    //     continue;
                    // }

                    // if (str_contains($detected, $version)) {
                    //     return $path;
                    // }
                }
            }
        }

        return null;
    }

    /**
     * Open command pipe process.
     *
     * @param string $command
     * @param array{
     *     async?: bool,
     *     blocking?: bool,
     *     mergeStderr?: bool,
     *     timeout?: int,
     *     cwd?: string|null,
     *     env?: array|null,
     *     options?: array|null,
     *     throwOnError?: bool
     * } $options
     * @param bool $throwOnError
     * @param array $pipes
     * 
     * @return array
     */
    private static function openPipeProcess(
        string $command, 
        array $options, 
        bool $throwOnError, 
        array &$pipes
    ): array 
    {
        $process = null;
        
        try{
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $process = proc_open(
                $command,
                $descriptors,
                $pipes,
                !empty($options['cwd']) ? (array) $options['cwd'] : null,
                !empty($options['env']) ? (array) $options['env'] : null,
                !empty($options['options']) ? (array) $options['options'] : null
            );

            if (!is_resource($process)) {
                return [null, true, 126, 'Failed to execute command'];
            }
        } catch(Throwable $e){
            if($throwOnError){
                throw $e;
            }

            return [true, 2, $e->getMessage()];
        }

        return [$process, false, -1, ''];
    }

    /**
     * Read a single line from STDIN.
     *
     * Internal helper used by input readers to fetch one line from STDIN,
     * optionally using a separate stream handle.
     *
     * @param bool $newStream Open a new STDIN stream as a separate handle.
     *
     * @return string|null Trimmed input line, or null if reading fails or input is empty.
     */
    private static function readFromInput(bool $newStream): ?string 
    {
        $handle = $newStream ? @fopen(self::STDPATH['STDIN'], 'rb') : STDIN;

        if (!$handle) {
            return null;
        }

        $line = fgets($handle);
        if ($newStream && is_resource($handle)) {
            fclose($handle);
        }

        if ($line !== false && $line !== '') {
            return trim($line);
        }

        return null;
    }

    /**
     * Prompts the user to input a hidden password using a Windows dialog box, 
     * which utilizes a temporary VBScript file to create an input box for password entry.
     *
     * @param string $message The message to display to the user prompting for the password.
     * @param int $timeout The maximum time in seconds to wait for user input before timing out.
     *
     * @return string Return the entered password, or an empty string 
     *          if no password was provided or an error occurred.
     * @ignore
     */
    private static function getWindowsHiddenPassword(string $message, int $timeout): string
    {
        $password = null;

        if ($timeout > 0) {
            $result = self::timeout(static function() {
                self::newLine();
                self::error("Error: Timeout exceeded. No input provided.");
            }, $timeout);

            if ($result === true) {
                return '';
            }
        }

        $vbscript = get_temp_file('input_pwd', 'vbs');
        $inputBox = 'wscript.echo(InputBox("'. addslashes($message) . '", "", ""))';

        try{
            if (
                $vbscript !== null 
                && file_put_contents($vbscript, $inputBox) !== false
            ) {
                $password = self::exec("cscript //nologo " . escapeshellarg($vbscript), true);
            }

            if ($password === '' || $password === null) {
                $password = self::exec(
                    'powershell -Command "Read-Host -AsSecureString | ConvertFrom-SecureString"',
                    true
                );
            }

            return ($password === '' || $password === null) 
                ? '
                ' : trim($password);
        } finally {
            if($vbscript !== null){
                unlink($vbscript);
            }
        }
    }

    /**
     * Calculate the visible CLI window width and height.
     *
     * @return void
     * @ignore
     */
    private static function getVisibleWindow(): void
    {
        if (self::$windowHeight !== null && self::$windowWidth !== null) {
            return;
        }

        $height = 0;
        $width = 0;

        if (Runtime::isPlatform('windows')) {
            // Use PowerShell to get console size on Windows
            $size = self::exec(
                'powershell -command "Get-Host | ForEach-Object { $_.UI.RawUI.WindowSize.Height; $_.UI.RawUI.WindowSize.Width }"',
                true
            );

            if ($size) {
                $dimensions = explode("\n", trim($size));
                $height = isset($dimensions[0]) ? (int)$dimensions[0] : 0;
                $width  = isset($dimensions[1]) ? (int)$dimensions[1] : 0;
            }else{
                $size = self::exec('mode con');
                preg_match('/Columns:\s+(\d+)/i', $size, $col);
                preg_match('/Lines:\s+(\d+)/i', $size, $row);

                $height = isset($row[1]) ? (int)$row[1] : 0;
                $width  = isset($col[1]) ? (int)$col[1] : 0;
            }
        } else {
            // Fallback for Unix-like systems
            $size = self::exec('stty size');
            if ($size && preg_match('/(\d+)\s+(\d+)/', $size, $matches)) {
                $height = isset($matches[1]) ? (int)$matches[1] : 0;
                $width  = isset($matches[2]) ? (int)$matches[2] : 0;
            }
        }

        self::$windowHeight = ($height === 0) ? (int) self::exec('tput lines') : $height;
        self::$windowWidth  = ($width === 0) ? (int) self::exec('tput cols') : $width;
    }
}