<?php
declare(strict_types=1);
/**
 * Luminova Framework Sitemap Generator
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Command\Consoles;

use Luminova\Command\Terminal;
use Luminova\Components\Seo\Sitemap;
use Luminova\Base\Cli\AbstractConsole;

class Sitemaps extends AbstractConsole 
{
    /**
     * {@inheritdoc}
     */
    protected string $group = 'sitemap';

    /**
     * {@inheritdoc}
     */
    protected string $name = 'Sitemap';

    /**
     * {@inheritdoc}
     */
    protected string|array $usages  = [
        'php novakit sitemap --help',
        'php novakit sitemap',
    ];

    /**
     * {@inheritdoc}
     */
    public function run(?array $options = []): int
    {
        $name = trim($this->input->getName());

        if ($name !== 'sitemap') {
            return Terminal::oops($name);
        } 

        return $this->__generate();
    }

    /**
     * {@inheritdoc}
     */
    public function help(array $helps): int
    {
        return STATUS_ERROR;
    }

    /**
     * Generates sitemap 
     * 
     * @return int Status code 
     */
    private function __generate(): int 
    {
        $config = new \App\Config\Sitemap();
        
        $config->maxScan = (int) $this->input->getAnyOption('limit', 'l', $config->maxScan);
        $config->scanSpeed = (int) $this->input->getAnyOption('delay', 'd', $config->scanSpeed);
        $config->scanUrlPrefix = (string) $this->input->getAnyOption('prefix', 'p', $config->scanUrlPrefix);

        $change = $this->input->getAnyOption('change', 'c', $config->changeFrequently);

        $config->changeFrequently = is_bool($change) 
            ? $config->changeFrequently 
            : $change;

        $config->maxExecutionTime = (int) $this->input->getAnyOption('max-execution', 'e', $config->maxExecutionTime);
        $config->includeStaticHtml = (bool) $this->input->getAnyOption('html', 's', $config->includeStaticHtml);

        $xPath = $this->input->getAnyOption('desc-xpath', 'dx', $config->linkTreeDescriptionSelector);

        $config->linkTreeDescriptionSelector = is_bool($xPath) 
            ? $config->linkTreeDescriptionSelector 
            : $xPath;

        $url = $this->input->getAnyOption('url', 'u', null);
        $url = is_bool($url) ? null : $url;

        $basename = $this->input->getAnyOption('basename', 'f', 'sitemap.xml');
        $basename = is_bool($basename) 
            ? 'sitemap.xml' 
            : $basename;

        $format = $this->input->getOption('format', null);

        $options = [
            'mode' => match(true) {
                $this->input->hasOption('broken', 'b') =>
                    Sitemap::GENERATE_BROKEN_LINKS,
                $this->input->hasOption('link-tree', 't') => 
                    Sitemap::GENERATE_LINK_TREE,
                default => Sitemap::GENERATE_SITEMAP
            },
            'treeTemplate' => (is_bool($format) || empty($format)) ? null : $format, 
            'verbose' => $this->input->getVerbose(default: 3),
            'isDryRun' => $this->input->hasOption('dry-run', 'n'),
            'ignoreAssets' => $this->input->hasOption('ignore-assets', 'a')
                || $this->input->hasOption('ignore-asset')
        ];

        if(Sitemap::generate($url, $basename, $config, $options)){
            return STATUS_SUCCESS;
        }

        Terminal::beeps();
        Terminal::newLine();
        Terminal::error('Sitemap creation failed');
    
        return STATUS_ERROR;
    }
}