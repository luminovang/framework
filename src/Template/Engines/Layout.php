<?php 
declare(strict_types=1);
/**
 * Luminova Framework PHP template Layout engine.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Template\Engines;

use \Throwable;
use \Stringable;
use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Template\View;
use Luminova\Exceptions\RuntimeException;
use Luminova\Exceptions\BadMethodCallException;

/**
 * PHP template Layout engine.
 *
 * Responsible for layout composition: sections, nesting, template selection and rendering.
 * 
 * @property self $layout Instance layout object, to allow access to protected methods.
 * @property \Luminova\Foundation\Core\AbstractApplication $app Instance of Application class object (e.g, $this->app->appMethod()).
 * 
 * @mixin \Luminova\Template\View Instance of view class object (e.g, $this->getOptions()).
 * @mixin \Luminova\Foundation\Core\AbstractApplication Instance of Application class object (e.g, $this->app->appMethod()).
 *
 * @see https://luminova.ng/docs/0.0.0/templates/php-template-layout-engine
 */
final class Layout implements Stringable
{
    /** 
     * Captured section contents keyed by section name.
     * 
     * @var array<string,string> $sections
     * 
     */
    private array $sections = [];

    /**
     * Stack of active section names for proper nesting. 
     * 
     *  @var string[] $keys
     * 
     */
    private array $keys = [];

    /** 
     * Whether this instance is currently executing a layout template.
     * 
     * @var bool $process
     */
    private bool $process = false;

    /** 
     * Path to the selected layout file (absolute).
     * 
     * @var string $file
     */
    private string $file = '';

    /** 
     * Base folder relative to the views root where templates are located.
     * 
     * @var string $base
     */
    private string $base = '';

    /**
     * Root views folder (absolute).
     * 
     * @var string $root
     */
    private string $root = '';

    /** 
     * Whether the selected template’s sections have been collected successfully.
     * 
     * @var bool $rendered
     */
    private bool $rendered = false;

    /** 
     * Full resolved contents.
     * 
     * @var string|null $contents
     */
    private ?string $contents = null;

    /** 
     * @var array<string,string> $defaults 
     */
    private array $defaults = [];

    /** 
     * Short names for nested sections.
     * 
     * @var array<string,string> $aliases
     */
    private array $aliases = [];

    /**
     * Output-buffer level at entry to the current render.
     * 
     * @var int $bufferLevel
     */
    private int $bufferLevel = 0;

    /**
     * When true, only sections are collected; top-level output is discarded.
     * 
     * @var bool $collector
     */
    private bool $collector = true;

    /**
     * Template isolation.
     *
     * @var bool $isolation
     */
    private bool $isolation = false;

    /**
     * Create a new Layout instance.
     *
     * @param string|null $base Optional base folder under the views root (e.g. 'layouts').
     * @param string|null $module Optional module name (when HMVC is enabled).
     * @param View|null $view Optional View instance for accessing view properties.
     * 
     * @throws RuntimeException If the module or base directory is invalid or unavailable.
     *
     * @example - Example:
     * ```php
     * $layout = new Layout('layouts', view: $view);
     * 
     * $layout->template('/scaffolding');
     * echo $layout->extend('section');
     * ```
     */
    public function __construct(
        ?string $base = null, 
        ?string $module = null, 
        private ?View $view = null
    )
    {
        $this->root = Luminova::root('/resources/Views/');

        if ($module !== null) {
            $this->module($module);
        }

        if($base){
            $this->base($base);
        }
    }

    /**
     * Create an independent Layout instance for the supplied view and configuration.
     *
     * @param string|null $base Optional base folder under the views root.
     * @param string|null $module Optional module name when HMVC is enabled.
     * @param View|null $view Optional View instance for accessing view properties.
     *
     * @return self Returns a Layout instance configured for the provided base/module/view.
     * @throws RuntimeException If the module or base directory is invalid or unavailable.
     * 
     * @example - Example:
     * ```php
     * $layout = Layout::of('layouts', 'Blog', $this);
     * 
     * echo $layout->template('/scaffolding')
     *      ->extend('section');
     * ```
     */
    public static function of(
        ?string $base = null,
        ?string $module = null,
        ?View $view = null
    ): self 
    {
        return new self($base, $module, $view);
    }

    /**
     * Import a layout file quickly (convenience wrapper).
     *
     * The new instance inherits the current views root, attached View, and isolation setting.
     * Providing a module selects its views root when HMVC is enabled.
     *
     * @param string $layout Template path relative to the selected module's views root.
     * @param string|null $module Optional module name when HMVC is enabled.
     *
     * @return self Returns a prepared Layout instance with the template selected.
     * @throws RuntimeException If the template is missing or resolves outside its allowed directory.
     *
     * @example - Example:
     * ```php
     * // Render the imported layout
     * 
     * echo $this->layout->import('/layouts/card')->render();
     * 
     * // resources/Views/layouts/card.php
     * ```
     * @example - HMVC Example:
     * ```php
     * echo $this->layout->import('/layouts/card', 'Admin')->render();
     * 
     * // app/Modules/Admin/Views/layouts/card.php
     * ```
     * 
     * > **Note:**
     * Import paths are relative to the active module's views root unless a module is provided.
     */
    public function import(string $layout, ?string $module = null): self
    {
        $import = new self(
            view: $this->view
        );
        
        $import->templateIsolation($this->isolation);

        $import->root = $this->root;

        if ($module !== null) {
            $import->module($module);
        }

        return $import->template($layout);
    }

    /**
     * Select the template file to render.
     *
     * The filepath may end with ".php" or not. The method resolves the absolute file path
     * using the configured root and base. Selecting a template clears previously
     * rendered output, captured sections, and section defaults.
     *
     * @param string $layout Template path relative to base 
     *              (e.g. '/layouts/scaffolding' or 'layouts/scaffolding.php').
     *
     * @return self Returns this Layout instance.
     * @throws RuntimeException If the template is missing or resolves outside its allowed directory.
     *
     * @example - Example:
     * ```php
     * $this->layout->template('/scaffolding')->extend('head');
     * ```
     * 
     * @example - Custom Example:
     * ```php
     * $layout = new Layout('layouts', null, $view);
     * 
     * $layout->template('/scaffolding');
     * 
     * echo $layout->extend('head');
     * ```
     */
    public function template(string $layout): self
    {
        $layout = trim($layout, TRIM_DS);
        $filename = $this->root . $this->base
            . (str_ends_with($layout, '.php') 
                ? $layout 
                : "{$layout}.php");
                
        $directory = $this->root . $this->base;
        $resolved = realpath($filename);

        if (
            $resolved === false
            || !$this->isWithin($resolved, $directory)
            || !$this->isWithin($resolved, $this->root)
            || !is_file($resolved)
        ) {
            throw new RuntimeException(sprintf(
                'Layout not found: %s',
                Luminova::toDisplayPath($filename)
            ));
        }

        $this->file = $resolved;
        $this->rendered = false;
        $this->contents = null;
        $this->sections = [];
        $this->defaults = [];
        $this->aliases = [];

        return $this;
    }

    /**
     * Check whether a canonical path is the directory itself or a descendant.
     *
     * @param string $path Canonical path returned by realpath().
     * @param string $directory Directory to resolve and use as the boundary.
     *
     * @return bool True if the directory resolves and contains the path.
     */
    private function isWithin(string $path, string $directory): bool
    {
        $root = realpath($directory);

        return $root !== false
            && ($path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR));
    }

    /**
     * Enable or disable template isolation.
     * 
     * Whether to expose the attached View as `$self`. 
     * The layout itself is always available as `$this`.
     *
     * @param boolean $isolation Isolation enabled (default: `true`).
     * 
     * @return self Returns Layout instance.
     */
    public function templateIsolation(bool $isolation = true): self 
    {
        $this->isolation = $isolation;
        return $this;
    }

    /**
     * Set the base folder under the views root.
     * 
     * This method defines which directory under your view root should be treated as the layout container.
     *
     * @param string $base Directory relative to the views root. An empty string selects the root.
     *
     * @return self Returns this Layout instance.
     * @throws RuntimeException If the base directory is missing or resolves outside the views root.
     *
     * @example - Example:
     * ```php
     * $this->layout->base('layouts');
     * 
     * // MVC → /resources/Views/layouts/
     * // HMVC → /app/Modules/<Module>/Views/layouts/
     * ```
     */
    public function base(string $base = '/'): self
    {
        $base = trim($base, TRIM_DS);
        $basepath = realpath($this->root . $base);

        if (
            $basepath === false 
            || !is_dir($basepath) 
            || !$this->isWithin($basepath, $this->root)
        ) {
            throw new RuntimeException(sprintf(
                'Layout base: %s not found in: %s',
                $base,
                Luminova::toDisplayPath($this->root)
            ));
        }

        $this->base = ($base === '') ? '' : $base . '/';
        return $this;
    }

    /**
     * Configure module-specific views root when HMVC is enabled.
     *
     * This method switches the Layout system to load templates from a specific module.
     * If HMVC is disabled, the method does nothing and simply returns the current instance.
     *
     * @param string $module Module name such as `Admin`. An empty string or `/` selects the shared module views root.
     *
     * @return self Returns this Layout instance.
     * @throws RuntimeException If the module name or its views root is invalid.
     *
     * @example - Example:
     * ```php
     * $this->layout->module('Admin')
     *      ->template('/layouts/scaffolding');
     * ```
     */
    public function module(string $module = '/'): self
    {
        if (!Runtime::isHmvc()) {
            return $this;
        }

        $module = trim($module, ' /');

        if (
            $module !== '' 
            && !View::isModule($module)
        ) {
            throw new RuntimeException(sprintf(
                'Invalid module name: %s. 
                Module names cannot contain path separators.', 
                $module
            ));
        }

        $ctx = ($module === '') ? '' : "{$module}/"; 
        $root = Luminova::root("/app/Modules/{$ctx}Views/");

        $resolved = realpath($root);
        if (
            $resolved === false 
            || !is_dir($resolved) 
            || !$this->isWithin($resolved, Luminova::root('/app/Modules/'))
        ) {
            throw new RuntimeException(sprintf(
                'Layout base module: %s not found: %s', 
                $module, 
                $root
            ));
        }

        $this->root = $root;
        return $this;
    }

    /**
     * Begin capturing a layout section.
     *
     * During section collection, starts an output buffer for the named section.
     * During full rendering, records the name so end() can validate the section pair.
     *
     * @param string $name Section name. Surrounding whitespace is trimmed.
     *
     * @throws RuntimeException If the name is empty or the section buffer cannot be started.
     * 
     * @see self::end() Used to close the section and store its output.
     *
     * @example - In Layout:
     * ```php
     * <?php $this->layout->begin('content'); ?>
     *  <p>Hi</p>
     * <?php $this->layout->end(); ?>
     * ```
     */
    protected function begin(string $name): void
    {
        if (!$this->process) {
            return;
        }

        $name = trim($name);

        if($name === ''){
            throw new RuntimeException(
                'Section name must not be empty.'
            );
        }

        if ($this->collector && !ob_start()) {
            throw new RuntimeException(
                'Unable to start layout section buffer.'
            );
        }

        $this->keys[] = $name;
    }

    /**
     * Close the current layout section and store its buffered output.
     *
     * This method ends the most recently opened section. Sections must close
     * in the same order they were opened. If `$name` is provided, it must match
     * the section currently being closed. This helps catch mistakes in large
     * templates where nested sections can be hard to track.
     *
     * Captured nested sections use dotted names such as `footer.social`.
     * Their output is stored separately from the parent section.
     *
     * @param string|null $name Expected section name for validation, or null to skip name checks.
     *
     * @throws RuntimeException If the section is missing, the name mismatches, or the buffer level is unexpected.
     * 
     * @see begin() Use to start a section capturing.
     *
     * @example - In Layout:
     * ```php
     * <?php $this->layout->begin('title'); ?>
     *     <title>My Page</title>
     * <?php $this->layout->end('title'); ?>
     * ```
     */
    protected function end(?string $name = null): void
    {
        if (!$this->process) {
            return;
        }

        if ($this->keys === []) {
            throw new RuntimeException(
                'No active layout section to end'
            );
        }

        $current = end($this->keys);

        if ($name !== null && $name !== $current) {
            throw new RuntimeException(sprintf(
                'Mismatched end() call. Expected section "%s", got "%s".', 
                $current,
                $name
            ));
        }

        if ($this->collector) {
            if (ob_get_level() !== $this->bufferLevel + count($this->keys) + 1) {
                throw new RuntimeException(
                    'Unexpected output buffer level while closing a layout section.'
                );
            }

            $section = implode('.', $this->keys);
            $output = ob_get_clean();

            $this->sections[$section] = ($output === false) ? '' : $output;

            if ($section !== $current) {
                $this->aliases[$current] = $section;
            }
        }

        array_pop($this->keys);
    }

    /**
     * Get the content of a specific layout section.
     *
     * Collects sections on the first successful call for the selected template.
     * Automatic placeholder replacement applies only to the returned string.
     *
     * @param string $section Section name or dotted path such as `footer.social`.
     * @param array<string,mixed> $options Template variables for the first collection and placeholder values for this call.
     * @param bool $autoDelimiter Whether to automatically replace all `{{ key }}`
     *                            placeholders within the section output.
     *
     * @return string Returns the content of the requested section, or an empty string if not found.
     * @throws RuntimeException If the template file cannot be loaded or resolved.
     *
     * @example - Example:
     * ```php
     * // Render template and get the 'footer' section
     * echo $this->layout->extend('footer', ['year' => 2025]);
     * ```
     * Options from the attached View take precedence during placeholder replacement.
     */
    public function extend(string $section, array $options = [], bool $autoDelimiter = true): string
    {
        $this->compile($options);
        $content = $this->sections[$this->toSectionKey($section)] ?? '';

        return $autoDelimiter 
            ? $this->applyDelimiters($content, $options) 
            : $content;
    }

    /**
     * Collect and return the selected template’s sections.
     *
     * Automatic replacement applies to the returned map and preserves the captured content.
     * 
     * @param array<string,mixed> $options Template variables for the first collection and placeholder values for this call.
     * @param bool $autoDelimiter Whether to automatically replace all `{{ key }}`
     *                            placeholders within the section output.
     *
     * @return array<string,string> Section names mapped to their output, including dotted names and available short aliases.
     * @throws RuntimeException When the template file cannot be loaded.
     * 
     * Options from the attached View take precedence during placeholder replacement.
     */
    public function sections(array $options = [], bool $autoDelimiter = true): array
    {
        $this->compile($options);
        $sections = $this->sections;
        foreach ($this->aliases as $name => $section) {
            $sections[$name] ??= $sections[$section];
        }

        if (!$autoDelimiter) {
            return $sections;
        }

        $replacements = array_merge($options, $this->view?->getOptions() ?? []);
        return array_map(
            static fn (string $content): string => self::substitute($content, $replacements),
            $sections
        );
    }

    /**
     * Render the selected layout template and return its full output.
     *
     * This method renders the layout file and returns the final combined output.
     * Each call executes the template and captures its full output. The result is
     * stored for later string conversion.
     *
     * @param array<string,mixed> $options Optional data passed into the template scope.
     * @param bool $autoDelimiter Whether to automatically replace all `{{ key }}`
     *                            placeholders in the full rendered output.
     *
     * @return string Returns the rendered layout output.
     * @throws RuntimeException If the template file cannot be loaded or resolved.
     * 
     * @see self::extend() Use to extract a portion of named section.
     * @see self::resolve() Performs resolve **without** placeholder replacement.
     *
     * @example - Example:
     * ```php
     * // Direct render
     * $this->layout->template('/layouts/scaffolding')->render();
     *
     * // Using import
     * $this->layout->import('/layouts/scaffolding')->render();
     *
     * // String casting
     * echo $this->layout->template('/layouts/scaffolding');
     * echo $this->layout->import('/layouts/scaffolding');
     * ```
     * Template options from the attached View take precedence when replacing placeholders.
     */
    public function render(array $options = [], bool $autoDelimiter = true): string
    {
        $this->resolve($options);

        if ($autoDelimiter) {
            $this->contents = $this->applyDelimiters($this->contents, $options);
        }

        return $this->contents;
    }

    /**
     * Resolve the layout without performing placeholder replacement.
     *
     * This method renders the full layout without collecting sections. It does **not**
     * apply automatic placeholder replacement. Call replace() or replaceAll()
     * to update the stored output, then cast the instance to a string.
     *
     * @param array<string,mixed> $options Optional data passed into the layout scope.
     *
     * @return self Returns the Layout instance.
     * @throws RuntimeException If the template file cannot be loaded or resolved.
     *
     * @see self::render() Performs resolve **with** placeholder replacement.
     */
    public function resolve(array $options = []): self
    {
        $this->contents = $this->compiler(
            $options, 
            collect: false
        );

        return $this;
    }

    /**
     * Check if a named section exists in the layout.
     *
     * This method determines whether the given section has been defined and captured.
     * If the section has not been resolved yet, it attempts to render the layout to populate sections.
     *
     * @param string $section The name of the section to check.
     *
     * @return bool True if the section exists, including registered fallback content. False if the section is missing or collection fails.
     *
     * @example - Example:
     * ```php
     * if ($this->layout->exists('footer')) {
     *     echo $this->layout->extend('footer');
     * }
     * ```
     */
    public function exists(string $section): bool
    {
        try {
            $this->compile();
        } catch (Throwable) {
            return false;
        }

        return isset($this->sections[$this->toSectionKey($section)]);
    }

    /**
     * Prepend content to a section.
     *
     * @param string $section Section name to prepend content.
     * @param string $content The content to prepend.
     *
     * @return self Returns the Layout instance.
     * @throws RuntimeException When the template file cannot be loaded.
     */
    public function prepend(string $section, string $content): self
    {
        return $this->concat($section, $content);
    }

    /**
     * Append content to a section.
     *
     * @param string $section Section name to append content.
     * @param string $content The content to append.
     *
     * @return self Returns the Layout instance.
     * @throws RuntimeException When the template file cannot be loaded.
     */
    public function append(string $section, string $content): self
    {
        return $this->concat($section, $content, 'end');
    }

    /**
     * Replace a placeholder in stored output, captured sections, or registered defaults.
     *
     * Named placeholders are defined with double curly braces, e.g. `{{placeholder}}`.
     * Optional spaces around the placeholder name are allowed (`{{ name }}`).
     *
     * @param string $name Placeholder name without curly braces.
     * @param string $value Replacement content.
     * @param string|null $section Optional specific section to apply the replacement. 
     *          If null, also updates the stored full output.
     *
     * @return self Returns the Layout instance.
     *
     * @example - Example:
     * ```php
     * // Replace in all sections:
     * $this->replace('data', 'World');
     *
     * // Replace in a specific section:
     * $this->replace('title', 'My Page', 'head');
     * ```
     */
    public function replace(string $name, string $value, ?string $section = null): self
    {
        return $this->replaceAll([$name => $value], $section);
    }

    /**
     * Replace placeholders in stored output, captured sections, or registered defaults.
     *
     * Replacements are inserted literally. Collect sections or resolve the full
     * layout before replacing placeholders in their output.
     *
     * @param array<string,mixed> $replacements Placeholder names mapped to scalar, Stringable, or null values. Other values are skipped.
     * @param string|null $section Optional section to update. If null, also updates the stored full output.
     *
     * @return self Returns the Layout instance.
     *
     * @example - Example:
     * ```php
     * // Replace multiple placeholders
     * $this->replaceAll([
     *     'title' => 'My Page',
     *     'content' => 'Hello World'
     * ]);
     * ```
     */
    public function replaceAll(array $replacements, ?string $section = null): self
    {
        if ($section !== null) {
            if (isset($this->defaults[$section])) {
                $this->defaults[$section] = self::substitute(
                    $this->defaults[$section], 
                    $replacements
                );
            }

            $key = $this->toSectionKey($section);
            
            if (isset($this->sections[$key])) {
                $this->sections[$key] = self::substitute(
                    $this->sections[$key], 
                    $replacements
                );
            }

            return $this;
        }

        if ($this->contents !== null) {
            $this->contents = self::substitute(
                $this->contents, 
                $replacements
            );
        }

        $replace = static fn (string $content): string => self::substitute(
            $content,
            $replacements
        );

        $this->sections = array_map($replace, $this->sections);
        $this->defaults = array_map($replace, $this->defaults);

        return $this;
    }

    /**
     * Register fallback content for a missing or empty section.
     *
     * Before collection, the fallback is held until the template has had a chance
     * to provide its own section content.
     *
     * @param string $section The section name to set default template.
     * @param string $content The default section content.
     *
     * @return self Returns the Layout instance.
     */
    public function setDefault(string $section, string $content): self
    {
        if ($section === '') {
            return $this;
        }

        $key = $this->toSectionKey($section);

        if ($this->rendered) {
            if (($this->sections[$key] ?? '') === '') {
                $this->sections[$key] = $content;
            }
        } else {
            if (($this->defaults[$section] ?? '') === '') {
                $this->defaults[$section] = $content;
            }
        }

        return $this;
    }

    /**
     * Collect sections once and apply defaults after successful template execution.
     *
     * @param array<string,mixed> $options Variables available to the template on its first successful collection.
     *
     * @throws Throwable If template execution or section collection fails.
     */
    private function compile(array $options = []): void
    {
        if ($this->rendered) {
            return;
        }

        if ($this->file !== '' || $this->defaults === []) {
            try {
                $this->compiler($options, collect: true);
            } catch (Throwable $exception) {
                $this->sections = [];
                $this->aliases = [];
                throw $exception;
            }
        }

        foreach ($this->defaults as $section => $content) {
            $key = $this->toSectionKey($section);

            if (($this->sections[$key] ?? '') === '') {
                $this->sections[$key] = $content;
            }
        }

        $this->defaults = [];
        $this->rendered = true;
    }

    /**
     * Execute the selected template and clean up its output buffers.
     *
     * @param array<string,mixed> $options Variables to extract into the template scope.
     * @param bool $collect Whether to capture named sections and discard top-level output.
     *
     * @return string Full output in render mode or an empty string in collection mode.
     * @throws RuntimeException If the template is unavailable, rendering is reentrant, or sections or buffers are unbalanced.
     * @throws Throwable If the included template throws.
     */
    private function compiler(array $options, bool $collect): string
    {
        if ($this->process) {
            throw new RuntimeException(
                'Cannot render an already active layout instance. 
                Use import() for nested layouts.'
            );
        }

        if ($this->file === '' || !is_file($this->file)) {
            throw new RuntimeException(
                'Layout file not available for render.'
            );
        }

        $this->bufferLevel = ob_get_level();
        $this->collector = $collect;
        $this->process = true;

        try {
            if (!ob_start()) {
                throw new RuntimeException(
                    'Unable to start layout output buffer.'
                );
            }

            $this->includeTemplate($options);

            if ($this->keys !== []) {
                throw new RuntimeException(
                    'Unclosed layout section: ' 
                        . implode('.', $this->keys)
                );
            }

            if (ob_get_level() !== $this->bufferLevel + 1) {
                throw new RuntimeException(
                    'Unexpected output buffer level after rendering the layout.'
                );
            }

            $output = ob_get_clean();
            return $collect || $output === false ? '' : $output;
        } finally {
            while (ob_get_level() > $this->bufferLevel && @ob_end_clean()) {
                // Discard only buffers opened while rendering this layout.
            }

            $this->keys = [];
            $this->process = false;
        }
    }

    /**
     * Include the selected file in the layout scope.
     *
     * Extracts options without overwriting local variables, including the
     * reserved `$self` variable used to expose the View in isolation mode.
     *
     * @param array<string,mixed> $options Variables to expose to the template.
     *
     * @throws Throwable If the included template throws.
     */
    private function includeTemplate(array $options): void
    {
        $self = $this->isolation 
            ? $this->view 
            : null;

        extract($options, EXTR_SKIP);
        
        require $this->file;
    }

    /**
     * Resolve a short section alias while giving exact section names precedence.
     *
     * @param string $section Section name or dotted path to resolve.
     *
     * @return string Canonical section key or the supplied name when no alias exists.
     */
    private function toSectionKey(string $section): string
    {
        return isset($this->sections[$section]) 
            ? $section 
            : ($this->aliases[$section] ?? $section);
    }

    /**
     * Replace placeholders using call options and the attached View's options.
     *
     * @param string $content Output to process.
     * @param array<string,mixed> $options Call options. Matching View options take precedence.
     *
     * @return string Output with matching placeholders replaced.
     */
    private function applyDelimiters(string $content, array $options): string
    {
        return self::substitute(
            $content,
            array_merge(
                $options, 
                $this->view?->getOptions() ?? []
            )
        );
    }

    /**
     * Substitute matching placeholders with literal values in a single pass.
     *
     * @param string $content Output containing optional double-brace placeholders.
     * @param array<string,mixed> $replacements Values keyed by placeholder name. Supports scalar, Stringable, and null values.
     *
     * @return string Processed output with unmatched placeholders preserved.
     */
    private static function substitute(string $content, array $replacements): string
    {
        if ($replacements === [] || !str_contains($content, '{{')) {
            return $content;
        }

        $values = [];
        foreach ($replacements as $name => $value) {
            if ($value === null || is_scalar($value) || $value instanceof Stringable) {
                $values[trim((string) $name, " {}")] = (string) $value;
            }
        }

        return preg_replace_callback(
            '/\{\{\s*([^{}]+?)\s*\}\}/',
            static fn (array $match): string => $values[trim($match[1])] ?? $match[0],
            $content
        ) ?? $content;
    }

    /**
     * Concatenate content to a layout section.
     *
     * This method adds content to a named section either at the beginning or the end.
     * Collects the template sections if needed and creates the named section if it is missing.
     *
     * @param string $section The section name to which the content will be added.
     * @param string $content The content to add to the section.
     * @param string $position Position to insert content: 
     *              `'start'` (prepend) or `'end'` (append). Default is `'start'`.
     *
     * @return self Returns the Layout instance.
     * @throws RuntimeException When the template file cannot be loaded.
     *
     * @example - Example:
     * ```php
     * $this->concat('header', '<meta name="robots" content="noindex">', 'start');
     * $this->concat('footer', '<script src="/js/footer.js"></script>', 'end');
     * ```
     */
    protected function concat(
        string $section, 
        string $content, 
        string $position = 'start'
    ): self
    {
        $this->compile();
        $section = $this->toSectionKey($section);
        $this->sections[$section] ??= '';

        if($position === 'start'){
            $this->sections[$section] = $content 
                . $this->sections[$section];
        }else{
            $this->sections[$section] = $this->sections[$section] 
                . $content;
        }

        return $this;
    }

    /**
     * Magic getter to forward property access to the associated View instance when available.
     *
     * If property is 'layout' returns this instance. If View is not set returns null.
     *
     * @param string $property Property name.
     *
     * @return mixed Returns the requested property from the View or this Layout when property is 'layout'.
     *
     * @example - Allows:
     * ```php
     * echo $this->title;
     * 
     * // Or
     * echo $this->layout->title;
     * ```
     */
    public function __get(string $property): mixed
    {
        if ($property === 'layout') {
            return $this;
        }

        if (!$this->view instanceof View) {
            return null;
        }

        if ($property === 'app') {
            return $this->view->app;
        }

        $result = $this->view->getProperty(
            $property, 
            true, 
            false
        );

        if($result === View::KEY_NOT_FOUND){
            return $this->view->__log($property);
        }

        return $result;
    }

    /**
     * Forward unknown instance method calls to the attached View instance.
     *
     * @param string $method Method name.
     * @param array $arguments Call arguments.
     *
     * @return mixed Returns the forwarded method result.
     * @throws BadMethodCallException When View is not attached or method cannot be resolved.
     * @throws Throwable When the underlying call throws.
     *
     * @example - Allows:
     * ```php
     * echo $this->asset('/css/style.css');
     * 
     * // Or
     * echo $this->layout->asset('/css/style.css');
     * ```
     */
    public function __call(string $method, array $arguments): mixed
    {
        if (!$this->view instanceof View) {
            throw new BadMethodCallException(sprintf(
                'Unable to call "%s": no View instance attached.', 
                $method
            ));
        }

        try {
            return $this->view->call($method, $arguments, true);
        } catch(BadMethodCallException $e){
            if(method_exists($this->view, $method)){
                return $this->view->{$method}(...$arguments);
            }

            throw $e;
        } catch(Throwable $e){
            throw $e;
        }
    }

    /**
     * Get the full stored layout output 
     * or render the selected template on demand.
     *
     * @return string Return the layout output.
     */
    public function toString(): string 
    {
        return $this->contents 
            ?? $this->render();
    }

    /**
     * Return the rendered layout output.
     *
     * @return string Full layout output.
     */
    public function __toString(): string 
    {
        return $this->toString();
    }
}