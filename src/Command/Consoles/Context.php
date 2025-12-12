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

use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Config\Env;
use Luminova\Command\Terminal;
use Luminova\Storage\Filesystem;
use Luminova\Base\Cli\AbstractConsole;
use Luminova\Attributes\Internal\Compiler;
use function Luminova\Funcs\{
    camel_case,
    make_dir,
    has_uppercase
};

class Context extends AbstractConsole 
{
    /**
     * {@inheritdoc}
     */
    protected string $group = 'context';

    /**
     * {@inheritdoc}
     */
    protected string $name = 'Context';

    /**
     * {@inheritdoc}
     */
    protected array|string $usages = [
        'php novakit context --help'
    ];

    /**
     * {@inheritdoc}
     */
    public function run(?array $options = []): int
    {
        $name = trim($this->input->getName());
        $noError = $this->input->hasOption('no-error', 'n');
        $isExport = $this->input->hasOption('export-attr', 'e');
        $isClear = $this->input->hasOption('clear-attr', 'c');

        $runCommand = match($name){
            'context' => ($isExport ? $this->buildAttributes() : (
                $isClear 
                    ? $this->clearAttributes() 
                    : $this->installContext($this->input->getArgument(0), $noError)
            )),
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
     * Install the router context.
     *
     * @param mixed $name Context name.
     * @param bool $noError No error handler.
     * 
     * @return int Status code
     */
    private function installContext(mixed $name, bool $noError = false): int 
    {
        if(empty($name)){
            Terminal::error('Route prefix name is required');
            Terminal::beeps();

            return STATUS_ERROR;
        }

        $camelCase = camel_case('on' . $name) . 'Error';
        $controller = ucfirst($name) . 'Controller::index';
        $onError = ($noError ? '' : ', ' . "[AppError::class, '$camelCase']");
        $index = Luminova::root('/public/', 'index.php');
        $indexContent = Filesystem::contents($index);

        $handler = <<<PHP
        <?php 
        use Luminova\Routing\Router;
        /** @var \Luminova\Foundation\Core\AbstractApplication \$app */
        
        Router::get('/', '$controller');
        PHP;

        $newPrefix = <<<PHP
            new Prefix('$name', $onError)
        PHP;

        $position = strpos($indexContent, 'Boot::http()->router->context(') + strlen('Boot::http()->router->context(');
        $content = substr_replace($indexContent, "\n$newPrefix,", $position, 0);

        if (strpos($name, ' ') !== false) {
            Terminal::writeln('Your context name contains space characters', 'red');

            return STATUS_ERROR;
        }

        if (has_uppercase($name)) {
            Terminal::beeps();
            $input = Terminal::prompt(
                'Your context name contains uppercase character, are you sure you want to continue?', 
                ['yes', 'no'], 
                'required|in_array(yes,no)'
            );

            if($input === 'yes'){
                if(Filesystem::write($index, $content)){
                    Filesystem::write(Luminova::root('/routes/', $name . '.php'), $handler);
                    Terminal::writeln("Route context installed: {$name}", 'green');

                    return STATUS_SUCCESS;
                }
            }

            Terminal::writeln('No changes was made');
            
            return STATUS_ERROR;
        }else{
            if(Filesystem::write($index, $content)){
                Filesystem::write(Luminova::root('/routes/', $name . '.php'), $handler);
                Terminal::writeln("Route context installed: {$name}", 'green');

                return STATUS_SUCCESS;
            }
        }

        Terminal::writeln("Unable to install router context {$name}", 'red');
        return STATUS_ERROR;
    }

    /**
     * Clear cached attribute.
     * 
     * @return int Return status code.
     */
    private function clearAttributes(): int 
    {
        $backup = Luminova::root('/writeable/caches/routes/');
        
        $deleted = Filesystem::delete($backup, false);
        
        if ($deleted > 0) {
            Terminal::writeln(
                "Success: '{$deleted}' cached attribute(s) was cleared.", 
                'white', 
                'green'
            );
            return STATUS_SUCCESS;
        }

        Terminal::writeln("Error: No cached attributes to clear.", 'white', 'red');
        return STATUS_ERROR;
    }

    /**
     * Build routes from attribute.
     * 
     * @return int Return status code.
     */
    private function buildAttributes(): int
    {
        $isHmvc = Runtime::isHmvc();
        $apiPrefix = Luminova::apiPrefix();
        $collector = (new Compiler(isHmvc: $isHmvc))
            ->export($isHmvc ? 'app/Modules' : 'app/Controllers');

        $head = "<?php\nuse Luminova\Routing\Router;\n/** @var \Luminova\Routing\Router \$router */\n/** @var \Luminova\Foundation\Core\AbstractApplication \$app */\n\n";
        $httpContents = '';
        $apiContents = '';
        $cliContents = '';
        $cliHeader = '';
        $newPrefix = '';

        $path = Luminova::root('/routes/');
        make_dir($path);

        foreach($collector->getRoutes() as $ctx => $modules){
            foreach($modules as $module => $groups){
                $httpContents = '';
                $apiContents = '';
                $cliContents = '';

                foreach($groups as $group => $values){
                    $hasGroup = ($ctx !== 'cli' && $group !== '/' && count($values) > 1);

                    if($hasGroup){
                        $hasGroup = true;
                        if($ctx === 'http'){
                            $httpContents .= "\nRouter::bind('/{$group}', static function(Router \$router){\n";
                        }elseif($ctx === 'api' || $ctx === $apiPrefix){
                            $apiContents .= "\nRouter::bind('/{$group}', static function(Router \$router){\n";
                        }
                    }elseif($ctx === 'cli'){
                        $cliContents .= "\nRouter::group('{$group}', static function(Router \$router){\n";
                    }

                    foreach($values as $line){
                        if($ctx === 'http'){
                            
                            $pattern = $hasGroup ? substr($line['pattern'], strlen('/' . $group)) : $line['pattern'];
                            $pattern = '/' . trim($pattern, '/');
                            $httpContents .= ($hasGroup ? '   ' : '');

                            if($line['middleware'] !== null){
                                $methods = implode('|', $line['methods']);
                                $httpContents .= "Router::middleware('{$methods}', '{$pattern}', '{$line['callback']}');\n";
                            }else{
                                $method = $this->getMethodType($line['methods']);
                                $httpContents .= "Router::{$method}'{$pattern}', '{$line['callback']}');\n";
                            }
                        }elseif($ctx === 'api' || $ctx === $apiPrefix){
                            $pattern = substr(
                                $line['pattern'],
                                strlen($hasGroup ? "/{$apiPrefix}/{$group}" : "/{$apiPrefix}")
                            );
                            $pattern = '/' . trim($pattern, '/');
                            $apiContents .= ($hasGroup ? '   ' : '');

                            if($line['middleware'] !== null){
                                $methods = implode('|', $line['methods']);
                                $apiContents .= "Router::middleware('{$methods}', '{$pattern}', '{$line['callback']}');\n";
                            }else{
                                $method = $this->getMethodType($line['methods']);
                                $apiContents .= "Router::{$method}'{$pattern}', '{$line['callback']}');\n";
                            }
                        }elseif($ctx === 'cli'){
                            if($line['middleware'] !== null){
                                if($line['middleware'] === 'global'){
                                    $cliHeader .= "Router::before('global', '{$line['callback']}');\n";
                                }else{
                                    $cliContents .= "   Router::before('{$group}', '{$line['callback']}');\n";
                                }
                            }else{
                                $cliContents .= "   Router::command('{$line['pattern']}', '{$line['callback']}');\n";
                            }
                        }
                    }

                    if($hasGroup){
                        if($ctx === 'http'){
                            $httpContents .= "});\n\n";
                            
                        }elseif($ctx === 'api' || $ctx === $apiPrefix){
                            $apiContents .= "});\n\n";
                        }
                    }elseif($ctx === 'cli'){
                        $cliContents .= "});\n\n";
                    }
                }

                $webContext = ($module === 'Controllers') ? 'web.php' : $module . '.php';
                $apiContext = ($module === 'Controllers') ? 'api.php' : $module . '.php';
                $webContextName = ($module === 'Controllers') 
                    ? '\\Luminova\\Routing\\Prefix::WEB' 
                    : var_export($module, true);
                $apiContextName = ($module === 'Controllers') 
                    ? '\\Luminova\\Routing\\Prefix::API' 
                    : var_export($module, true);

                if ($httpContents !== '' && Filesystem::write($path . $webContext, $head . $httpContents)) {
                    $newPrefix .= "    \\Luminova\\Routing\\Prefix::with($webContextName, [\\App\\Errors\\Controllers\\AppError::class, 'onTrigger']),\n";
                }

                if (
                    $apiContents !== '' 
                    && Filesystem::write($path . $apiContext, $head . $apiContents)
                ) {
                    $newPrefix .= "    \\Luminova\\Routing\\Prefix::with($apiContextName, [\\App\\Errors\\Controllers\\AppError::class, 'onTrigger']),\n";
                }

                if (
                    $cliContents !== '' 
                    && Filesystem::write($path . 'cli.php', $head . $cliHeader . $cliContents)
                ) {
                    $newPrefix .= "    \\Luminova\\Routing\\Prefix::with(\\Luminova\\Routing\\Prefix::CLI),\n";
                }
            }
        }

        if ($newPrefix !== '') {
            $index = Luminova::root('/public/', 'index.php');
            $indexContent = Filesystem::contents($index);
            $search = "Boot::http()->router->context(";
            $startPos = strrpos($indexContent, $search);

            if ($startPos !== false) {
                $startPos += strlen($search);
                $endPos = strpos($indexContent, ")->run();", $startPos);

                if ($endPos !== false) {
                    // Extract the part before and after the context
                    $beforeContext = substr($indexContent, 0, $startPos);
                    $afterContext = substr($indexContent, $endPos);

                    // Construct the new content
                    $newPrefixContent = "[\n{$newPrefix}]";
                    $newIndexContent = $beforeContext . $newPrefixContent . $afterContext;
                    
                    if(Filesystem::write($index, $newIndexContent)){
                        Terminal::writeln("Routes exported successfully.", 'green');
                        Env::set('feature.route.attributes', 'disable', true);

                        return STATUS_SUCCESS;
                    }
                }
            }
        }

        Terminal::writeln("Failed: Unable to create route from attribute.", 'red');
        return STATUS_ERROR;
    }

    /**
     * Get Route method.
     * 
     * @param array|null $methods The attribute methods,
     * 
     * @return string class method name.
     */
    private function getMethodType(?array $methods): string 
    {
        if($methods === null){
            return 'get(';
        }
        
        if(count($methods) >= 6){
            return "any(";
        }

        if(count($methods) > 1){
            $methods = implode('|', $methods);
            return "capture('{$methods}', ";
        }

        $methods = strtolower($methods[0]);
        return "$methods(";
    }
}