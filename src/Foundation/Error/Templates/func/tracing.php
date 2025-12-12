<?php
declare(strict_types=1);
/**
 * Luminova Framework error tracing.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */

use Luminova\Runtime;
use Luminova\Debugger\Tracer;

if (!function_exists('__error_get_debug_tracing')) {
    /**
     * @param array $trace
     * @param string|null $file
     * 
     * @return void
     */
    function __error_get_debug_tracing(array $trace, ?string $file = null): void {
        $hiddenTrace = 0;
        krsort($trace);
?>
    <h3>BACKTRACE</h3>
    <ol class="trace">
        <?php foreach($trace as $index => $row): ?>
            <?php if(isset($row['function']) && $row['function'] === 'display'): ?>
                <?php if(isset($row['args']) && is_file($row['args'][0]->getFile())): ?>
                <li>
                    <p>
                        <?= htmlspecialchars($row['args'][0]->getFile() . ' : ' . $row['args'][0]->getLine(), ENT_QUOTES);?>
                    </p>
                    <div class="source">
                        <?= (Runtime::isProduction() && !Runtime::isStaging())
                            ? '{application code hidden}' 
                            : Tracer::highlight($row['args'][0]->getFile(), $row['args'][0]->getLine());?>
                    </div>
                </li>
                <?php endif; ?>
                <?php continue; ?>
            <?php endif; ?>

            <?php if(isset($row['file'])): ?>
                <?php 
                    $hideEntry = (
                        $file !== null
                        && !str_ends_with($row['file'], 'index.php') 
                        && !str_ends_with($row['file'], $file)
                    ); 

                    $hiddenTrace += (int) $hideEntry;
                ?>

                <li class="<?= $hideEntry ? 'hidden-trace' : ''; ?>">
                    <p>
                        <?php if (is_file($row['file'])) : ?>
                            <?php if (isset($row['function']) && in_array($row['function'], ['include', 'include_once', 'require', 'require_once'], true)): ?>
                                <?= htmlspecialchars($row['function'] . ' ' . trim($row['file']), ENT_QUOTES);?>
                            <?php else: ?>
                                <?= htmlspecialchars(trim($row['file']) . ' : ' . $row['line'], ENT_QUOTES);?>
                            <?php endif;?>
                        <?php else: ?>
                            {PHP internal code}
                        <?php endif; ?>

                        <?php if(isset($row['class'])): ?>
                            &nbsp;&nbsp;&mdash;&nbsp;&nbsp;<?= htmlspecialchars(
                                $row['class'] . ($row['type'] ?? '') . ($row['function'] ?? ''), 
                                ENT_QUOTES
                            ); 
                            ?>
                            <?php if(!empty($row['args'])): ?>
                                <?php 
                                $argsId = uniqid("error-{$index}-", true);
                                $params = [];

                                if (!str_ends_with($row['function'] ?? '', '}')) {
                                    $params = (new ReflectionMethod($row['class'], $row['function'] ?? null))  ->getParameters();
                                }
                                ?>

                                ( <a href="#" onclick="return toggle('<?= $argsId ?>');">arguments</a> )
                                <div style="display:none;" id="<?= $argsId ?>">
                                    <table cellspacing="0">
                                    <?php foreach($row['args'] as $key => $value): ?>
                                        <tr>
                                            <td><code><?= htmlspecialchars(isset($params[$key]) 
                                                ? '$' . $params[$key]->name 
                                                : "#{$key}", 
                                                ENT_QUOTES); ?></code></td>
                                            <td><pre><?= print_r($value, true) ?></pre></td>
                                        </tr>
                                    <?php endforeach ?>
                                    </table>
                                </div>
                            <?php else: ?>
                                ()
                            <?php endif; ?>
                        <?php elseif(isset($row['function'])): ?>
                            &nbsp;&nbsp;&mdash;&nbsp;&nbsp;<?= htmlspecialchars(
                                $row['function'],
                                ENT_QUOTES
                            ); ?>()
                        <?php endif; ?>
                    </p>
                    <div class="source">
                        <?= (Runtime::isProduction() && !Runtime::isStaging()) 
                            ? '{application code hidden}' 
                            : Tracer::highlight($row['file'], $row['line']);?>
                    </div>
                </li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ol>
    <?php if($hiddenTrace > 0): ?>
        <p class="trace-note">
            <em>
                Note: <?= $hiddenTrace ?> trace entries are hidden. <button id="toggle-hidden-traces" onclick="return toggleHiddenTraces();">View all entries.</button>
            </em>
        </p>
        <script>
            function toggleHiddenTraces() {
                const toggleButton = document.getElementById('toggle-hidden-traces');
                const hiddenTraces = document.querySelectorAll('.hidden-trace');
                hiddenTraces.forEach(trace => {
                    
                    if(trace.classList.contains('shown')){
                        trace.classList.remove('shown');
                        toggleButton.textContent = 'View all entries.';
                    } else {
                        trace.classList.toggle('shown');
                        toggleButton.textContent = 'Hide hidden entries.';
                    }
                });
                return false;
            }
        </script>
    <?php endif; ?>
<?php } 
} ?>