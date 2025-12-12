<?php
declare(strict_types=1);
/**
 * Luminova Framework SEO schema definition and generator.
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Components\Seo;  

use Luminova\Luminova;
use Luminova\Time\Time;
use Luminova\Http\Request;
use Luminova\Interface\LazyObjectInterface;
use function Luminova\Funcs\kebab_case;

/**
 * Structured Data and Schema Objects Generator for Webpages 
 * 
 * @link https://luminova.ng/docs/0.0.0/application-configurations/structured-data
 * @link https://luminova.ng/docs/0.0.0/url-audits-seo-tools/embedding-structured-data
 */
final class Schema implements LazyObjectInterface
{
    /**
     * Application URL link.
     * 
     * @var string $url
     */
    private static string $url = '';

    /**
     * Meta object json.
     * 
     * @var array<string,mixed> $default
     */
    private static ?array $default = null;

    /**
     * Default configuration.
     * 
     * @var array $extends
     */
    private static array $extends = [];

    /**
     * Class static singleton instance.
     * 
     * @var ?self $instance
     */
    private static ?Schema $instance = null;

    /**
     * Creates a Schema instance with default configuration.
     *
     * Loads schema defaults from your app config, sets the base URL for the
     * current page, and prepares value filters used to remove empty entries
     * from structured data.
     *
     * @param array<mixed>|null $filterValues Values to treat as empty and remove
     *   from schema data. If null, the (default: `["", 0, null, [], [""]]`).
     * 
     * @see /app/Config/Schema.php Application schema configuration.
     * @link https://luminova.ng/docs/0.0.0/application-configurations/structured-data Schema configuration guide.
     */
    public function __construct(private ?array $filterValues = null)
    {
        $this->filterValues ??= ['', 0, null, [], ['']];
        
        self::$url = APP_URL;
        self::$default ??= Luminova::import(
            'app:Config/Schema.php', 
            useRequire: false, 
            throw: false
        ) ?? [];
        
        self::intExtendsForWebpage();
    }

    /**
     * Returns the shared singleton instance of this class.
     *
     * Creates a new instance on first call and reuses the same instance 
     * for subsequent calls.
     *
     * @return self Return a shared singleton instance.
     */
    public static function getInstance(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * Marks the current schema as an article.
     *
     * @param bool $article Whether this schema represents an article (default: true).
     * @return self Returns the current Schema instance.
     */
    public function isArticle(bool $article = true): self
    {
        self::$extends['isArticle'] = $article;
        return $this;
    }

    /**
     * Marks the current schema as a product.
     *
     * @param bool $product Whether this schema represents a product (default: true).
     * @return self Returns the current Schema instance.
     */
    public function isProduct(bool $product = true): self
    {
        self::$extends['isProduct'] = $product;
        return $this;
    }

    /**
     * Sets the URL for the current schema.
     *
     * Use to link the schema object to a specific page or resource.
     *
     * @param string $url Base URL (e.g. `https://example.com`).
     * @param string $uri Optional path to append to the base URL.
     * @return self Returns the current Schema instance.
     */
    public function setUrl(string $url, string $uri = ''): self
    {
        self::$extends['url'] = $uri 
            ? rtrim($url, '/') . '/' . ltrim($uri, '/')
            : $url;

        return $this;
    }

    /**
     * Merges custom schema data into the current page object.
     *
     * Use this when you want to populate or override schema properties
     * for the current page using an associative array. By default, 
     * empty values in the array are ignored, but you can choose to retain them.
     *
     * @param array<string,mixed> $object Key-value pairs representing schema properties 
     *                               (e.g., `['article' => ['headline' => 'My Page']`).
     * @param bool $keepEmpty Whether to retain empty values (default: false).
     * 
     * @return self Return the instance of schema.
     * @see setValue() To set a single property.
     * 
     * @link https://luminova.ng/docs/0.0.0/application-configurations/structured-data
     */
    public function setObject(array $object, bool $keepEmpty = false): self
    {
        self::$extends = array_replace(
            self::$extends, 
            $keepEmpty ? $object : array_filter($object)
        );

        return $this;
    }

    /**
     * Sets or overrides a single schema property for the current page.
     *
     * Use this when you need to update a specific schema value 
     * without replacing the entire configuration array.
     *
     * @param string $key The schema property name (e.g., `'product' => []`).
     * @param mixed  $value The value to assign to this property.
     * 
     * @return self Return the instance of schema.
     * @see setObject() To set multiple properties at once.
     * 
     * @link https://luminova.ng/docs/0.0.0/application-configurations/structured-data
     */
    public function setValue(string $key, mixed $value): self
    {
        self::$extends[$key] = $value;
        return $this;
    }

    /**
     * Sets the current page title with automatic site branding.
     *
     * Appends the application name to the title if it's not already included.
     * Useful for consistent SEO page titles across your application.
     *
     * @param string $title The base title of the page (without app name).
     * 
     * @return self Return the instance of schema.
     */
    public function setTitle(string $title): self
    {
        self::$extends['title'] = str_contains($title, APP_NAME) 
            ? $title 
            : "{$title} | " . APP_NAME;
            
        return $this;
    }

    /**
     * Sets the current page description for schema object.
     *
     * Adds or updates the meta description that search engines display 
     * in search results. Keep this concise (around 150–160 characters).
     *
     * @param string $description The meta description for the page.
     * 
     * @return self Return the instance of schema.
     */
    public function setDescription(string $description): self
    {
        self::$extends['description'] = $description;
        return $this;
    }

    /**
     * Sets article page headline for SEO and structured data.
     *
     * The headline is often used by search engines and schema.org markup
     * to summarize the content. It should be short and clear.
     *
     * @param string $headline The headline text for the page.
     * 
     * @return self Return the instance of schema.
     */
    public function setHeadline(string $headline): self
    {
        self::$extends['article']['headline'] = $headline;
        return $this;
    }

    /**
     * Adds a canonical URL to avoid duplicate content issues.
     *
     * Canonical URLs tell search engines which version of a page is 
     * authoritative. You may add multiple canonicals if necessary 
     * (e.g., for multilingual pages).
     *
     * @param string $url The base canonical URL (e.g., `https://example.com`).
     * 
     * @return self Return the instance of schema.
     *
     * @note If multiple canonicals are added, ensure they are all valid 
     *       and relevant to avoid conflicting signals to search engines.
     */
    public function setCanonical(string $url): self
    {
        self::$extends['canonicals'][] = $url;
        return $this;
    }

    /**
     * Retrieve a schema configuration value by key with optional query string processing.
     *
     * Looks up a value from the both default and dynamic schema configuration.  
     * If the value is an array, it is returned as-is.  
     * If the value is a link or canonical, it may have query parameters appended.
     *
     * @param string $key The configuration key to retrieve.
     * @param mixed  $default Default value to return if the key is not found (default: `null`).
     * 
     * @return mixed Return the resolved configuration value, or $default if not found.
     */
    public function getObject(string $key, mixed $default = null): mixed
    {
        return self::getObjectValue($key, $default);
    }

    /**
     * Get the current page title set in the schema.
     *
     * Uses the internal schema data to fetch the 'title' key.  
     * Returns an empty string if not set.
     *
     * @return string Return the current page title.
     */
    public function getTitle(): string
    {
        return self::getObjectValue('title', '');
    }

    /**
     * Get the current page link (URL) set in the schema.
     *
     * Uses the internal schema data to fetch the 'url' key.  
     * Returns an empty string if not set.
     *
     * @return string Return the current page link URL.
     */
    public function getUrl(): string
    {
        return self::getObjectValue('url', '');
    }

    /**
     * Get the JSON-LD representation of the schema.
     *
     * Converts the current schema data to a JSON string, using unescaped slashes 
     * and pretty-print formatting for readability.
     *
     * @return string Return the schema as a JSON-LD string.
     */
    public function getJsonLdString(): string 
    {
        return json_encode($this->toJsonLd(), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * Get the JSON-LD schema as an HTML <script> tag.
     *
     * Useful for embedding structured data in a web page.  
     * Should be called once per page to output the schema object 
     * inside an application/ld+json script tag.
     *
     * @param string|null $id Optional ID attribute for the <script> tag.
     * 
     * @return string Return the HTML <script> element containing the schema.
     */
    public function getJsonLdScript(?string $id = null): string 
    {
        return '<script type="application/ld+json" ' 
            . ($id ? ' id="' . $id . '"' : '') 
            . '>' . $this->getJsonLdString() . '</script>';
    }

    /**
     * Generates SEO header tags including standard, Open Graph, and Twitter data.
     *
     * Combines keywords, description, canonical URLs, social metadata and custom tags
     * into properly formatted HTML `<meta>` or `<link>` tags. Should be called once per 
     * page to embed SEO information. 
     *
     * @return string Return the generated HTML meta tags.
     */
    public function getHeadTags(): string 
    {
        $meta = '<meta name="keywords" content="' . self::escape(implode(', ', (array) self::getObjectValue('keywords', []))) . '" />'
            . '<meta name="description" content="' . self::escape(self::getObjectValue('description', '')) . '" />';

        foreach ((array) self::getObjectValue('canonicals', []) as $canonical) {
            $meta .= '<link rel="canonical" href="' . self::escape(
                self::toQueryParams((string) $canonical, 'canonicals')
            ) . '" />';
        }

        if (self::getObjectValue('isArticle') && ($article = self::getObjectValue('article', []))) {
            $author = $article['author'] ?? [];

            if(($author['name'] ?? null)){
                $meta .= '<meta name="author" content="' . $author['name'] . '">';
            }

            $publisher = $article['publisher'] 
                ?? (self::getObjectValue('organization', [])['name'] ?? '');
            $readingTime = $article['reading_time'] ?? null;

            if($publisher){
                $meta .= '<meta property="article:publisher" content="' 
                    . self::escape($publisher) . '" />';
            }

            if($readingTime){
                $meta .= '<meta name="reading-time" content="' . self::escape($readingTime) . '" />';
            }

            $meta .= '<meta property="article:published_time" content="' . self::toDate(
                $article['published_date'] ?? ''
            ) . '" />';
            $meta .= '<meta property="article:modified_time" content="' . self::toDate(
                $article['modified_date'] ?? ''
            ) . '" />';
        }

        $meta .= self::addOpenGraph('og', (array) self::getObjectValue('facebook', []));
        $meta .= self::addOpenGraph('twitter', (array) self::getObjectValue('twitter', []));

        if (($tags = (array) self::getObjectValue('tags', []))) {
            $meta .= self::buildHeaderTags($tags);
        }

        //return preg_replace('/<meta\b[^>]*\bcontent\s*=\s*(["\'])\s*(?:@)?\s*\1[^>]*>/i','', $meta);
        return $meta;
    }

    /**
     * Build the final JSON-LD graph structure for the current request.
     *
     * This method composes all structured data blocks (organization, website,
     * webpage, article, product, breadcrumbs, etc.) into a valid Schema.org
     * graph. It normalizes IDs, links related entities, injects defaults,
     * and merges extended properties such as keywords.
     *
     * The output is a fully connected `@graph` ready for JSON-LD rendering.
     *
     * @return array{'@context': string, '@graph': list<array<string, mixed>>} The JSON-LD structure with @context and @graph.
     */
    public function toJsonLd(): array
    {
        $breadcrumbs = (array) self::getObjectValue('breadcrumbs', []);
        $image = self::getObjectValue('image', []);
        $organization = self::getObjectValue('organization', []);
        $webpage = self::getObjectValue('webpage.entities', []) ?? [];
        $description = self::escape(self::getObjectValue('description', ''));
        $orgDescription = self::escape($organization['description'] ?? '');
        $defaultImage = self::toImageUrl(
            $image['url'] ?? $image['thumbnail'] ?? ''
        );

        // Request URL
        $url = self::getObjectValue('url');
        $language = self::getDefault('language', 'en');
        $title = self::getObjectValue('title', '');

        // Default ID
        $id = rtrim(self::getDefault('id', APP_URL), '/');
        $urlId = rtrim($url, '/');
        $orgLogoId = "{$id}/#organizationLogo";
        $orgImageId = "{$id}/#organizationImage";
        $primaryImageId = "{$urlId}/#primaryimage";
        $webpageImageId = "{$urlId}/#webpageImage";

        $schema = [];

        // Ensure home and current page in breadcrumbs
        if($breadcrumbs && rtrim(self::$url, '/') !== $urlId){
            array_unshift($breadcrumbs, [
                'url' => self::$url,
                'home' => true,
                'name' => 'Home Page',
                'description' => $orgDescription,
            ]);
        }

        // Ensure current page is last in breadcrumbs
        $breadcrumbs[] = [
            'url' => $url,
            'name' => $title,
            'description' => $description,
        ];

        $schema['primaryImage'] = self::toImageObject(
            $image ?: null,
            $primaryImageId,
            $language,
            defaultId: $primaryImageId
        );

        $schema['organization'] = [
            '@type' => 'Organization',
            '@id' => $id. '/#organization',
            'name' => $organization['name'] ?? '',
            'url' => self::$url,
            'brand' => (array) ($organization['brands'] ?? []),
            'duns' => $organization['duns'] ?? null,
            'email' => $organization['email'] ?? null,
            'sameAs' => (array) ($organization['links'] ?? []),
            'logo' => self::toImageObject(
                $organization['logo'] ?? null, 
                $orgLogoId, 
                $language,
                defaultId: $primaryImageId
            ),
            'image' => self::toImageObject(
                $organization['image'] ?? null, 
                $orgImageId, 
                $language,
                defaultId: $primaryImageId
            ),
            ...self::parseItemObject($organization['entities'] ?? [])
        ];

        $address = $organization['address'] ?? null;
        if(!empty($address)){
            $schema['organization']['address'] = [
                '@type' => 'PostalAddress',
                'addressLocality' => $address['locality'] ?? null,
                'addressCountry' => $address['country'] ?? null,
                'postalCode' => $address['postcode'] ?? null,
                'streetAddress' => $address['street'] ?? null,
            ];
        }

        $actions = self::getObjectValue('actions') 
            ?? self::getObjectValue('potentialAction');

        if(!$actions){
            $search = self::getObjectValue('search');
            $actions = [
                'type'  => 'SearchAction',
                'name'  => 'Search',
                'query' => ($search['query'] ?? '/search?q={search_term_string}'),
                'input' => ($search['input'] ?? 'search_term_string')
            ];
        }

        $schema['website'] = [
            '@type' => 'WebSite',
            '@id' => $id . '/#website',
            'url' => self::$url,
            'name' => self::getObjectValue('name', $title),
            'description' => $orgDescription,
            'publisher' => ['@id' => $id . '/#organization'],
            'potentialAction' => self::parsePotentialAction($actions),
            'image' => ['@id' => $primaryImageId],
            'inLanguage' => $language,
            ...self::parseItemObject(self::getObjectValue('website.entities', []) ?? [])
        ];

        $schema['webpage'] = [
            '@type' => 'WebPage',
            '@id' => $urlId . '/#webpage',
            'url' => $url,
            'name' => $title,
            'thumbnailUrl' => self::toImageUrl(
                $webpage['thumbnail'] 
                    ?? $defaultImage
            ),
            'image' => self::toImageObject(
                $webpage ?: null, 
                $webpageImageId,
                $language,
                defaultId: $primaryImageId
            ),
            'description' => $description,
            'inLanguage' => $language,
            'potentialAction' => self::parsePotentialAction(
                $webpage['actions'] ?? $webpage['potentialAction'] ?? [
                    'type'  => 'ReadAction',
                    'name'  => 'Read',
                    'target' => [$url]
                ]
            ),
            'about' => ['@id' => $urlId . '/#about'],
            'isPartOf' => ['@id' => $id . '/#website'],
            'breadcrumb' => ['@id' => $urlId . '/#breadcrumb'],
            'primaryImageOfPage' => ['@id' => $primaryImageId],
            ...self::parseItemObject($webpage)
        ];

        if (self::getObjectValue('isArticle')) {
            $schema['article'] = self::buildArticleSchema(
                $id,
                $urlId,
                $url,
                $language,
                $title,
                $description ?? $orgDescription,
                $defaultImage
            );
        }

        if (self::getObjectValue('isProduct')) {
            $schema['product'] = self::buildProductSchema(
                $urlId,
                $url,
                $title,
                $description ?? $orgDescription, 
                $defaultImage
            );
        }

        $schema['global'] = self::parseItemObject(
            self::getObjectValue('global.entities', [])
        );

        $schema['breadcrumb'] = [
            '@type' => 'BreadcrumbList',
            '@id' => $urlId . '/#breadcrumb',
            'itemListElement' => self::breadcrumbs($breadcrumbs, $orgDescription)
        ];

        return [
            '@context' => 'https://schema.org',
            '@graph' => self::filter($schema, $this->filterValues)
        ];
    }

    /**
     * Undocumented function
     *
     * @param string $key
     * @param mixed $default
     * 
     * @return mixed
     */
    private static function getObjectValue(string $key, mixed $default = null): mixed
    {
        $value = self::$extends[$key] ?? null;

        if ($value === null) {
            return $default;
        }

        if (is_array($value)) {
            return $value;
        }

        return rtrim(self::toQueryParams((string) $value, $key), '/');
    }

    /**
     * Parse potential actions into Schema.org structured array.
     *
     * Converts raw action definitions into standard Schema.org format, including:
     * - SearchAction (default) or custom type
     * - EntryPoint with URL template
     * - query-input normalization
     *
     * @param array<int,array<string,mixed>> $actions List of potential action definitions
     * @return array<int,array<string,mixed>> Parsed Schema.org actions
     */
    private static function parsePotentialAction(array $actions): array
    {
        $schema = [];
        $actions = array_is_list($actions) ? $actions : [$actions];

        foreach ($actions as $action) {
            $id = $action['id'] ?? null;
            $name = $action['name'] ?? null;

            $template = $action['urlTemplate'] 
                ?? $action['template'] 
                ?? self::$url . ($action['query'] ?? '/search?q={search_term_string}');

            $queryInput = $action['query-input'] 
                ?? $action['queryInput'] 
                ?? 'required name=' . ($action['input'] ?? 'search_term_string');

            $item = [
                '@type' => $action['type'] ?? 'SearchAction',
                'target' => $action['target'] ?? [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $template
                ],
                'query-input' => $queryInput
            ];

            if ($id) {
                $item['@id'] = $id;
            }

            if ($name) {
                $item['name'] = $name;
            }

            $schema[] = $item;
        }

        return $schema;
    }

    /**
     * Build a normalized Schema.org Article object.
     *
     * This method composes a complete Article schema using:
     * - default object config (`getObject('article')`)
     * - runtime overrides (method arguments)
     * - recursive entity parsing (`parseItemObject`)
     *
     * It ensures:
     * - ISO date formatting
     * - keyword normalization and merging
     * - valid author structure (Person or fallback Organization)
     * - consistent image handling with fallback reference
     *
     * @param string      $id        Base entity ID (used for publisher/author references)
     * @param string      $urlId     Canonical page URL (used to build @id references)
     * @param array|string|null $url The request URL.
     * @param string      $language  ISO language code (e.g. "en", "ms")
     * @param string|null $title     Fallback title if not defined in config
     * @param string|null $description Fallback description if not defined
     *
     * @return array<string,mixed>   Structured Article schema
     */
    public static function buildArticleSchema(
        string $id, 
        string $urlId, 
        array|string|null $url, 
        string $language, 
        ?string $title, 
        ?string $description,
        ?string $imageUrl
    ): array
    {
        $article = self::getObjectValue('article', []);
        $description = self::escape($article['description'] ?? $description);
        $keywords = self::addKeywords($article['keywords'] ?? []);
        $author = $article['author'] ?? [];
        $thumbnail = $article['thumbnail'] 
            ?? $imageUrl
            ?? null;

        $words = $article['word_count'] ?? $article['wordCount'] ?? null;
        $comments = $article['comment_count'] ?? $article['commentCount'] ?? null;
        $language = $article['language'] ?? $language;
        $type = $article['type'] ?? 'Article';

        $schema = [
            '@type' => $type,
            '@id' => "{$urlId}/#{$type}",
            'headline' => $article['headline'] ?? $description,
            'description' => $description,
            'name' => $article['title'] ?? $title,
            'url' => $url,
            'datePublished' => self::toDate($article['published_date'] ?? ''),
            'dateModified' => self::toDate($article['modified_date'] ??  ''),
            'keywords' => $keywords,
            'articleSection' => (array) ($article['section'] ??  []),
            'inLanguage' => $language,
            'image' => self::toImageObject(
                $article['image'] ?? null, 
                "{$urlId}/#{$type}Image", 
                $language,
                true,
                "{$urlId}/#primaryimage"
            ),
            'potentialAction' => self::parsePotentialAction(
                $article['actions'] ?? $article['potentialAction'] ?? [
                    'type' => 'CommentAction',
                    'name' => 'Comment',
                    'target' => [$urlId . '/#respond']
                ]
            ),
            'copyrightYear' => self::toYear($article['published_date'] ?? null),
            'isPartOf' => ['@id' => $urlId . '/#webpage'],
            'mainEntityOfPage' => ['@id' => $urlId . '/#webpage'],
            'publisher' => ['@id' => $id . '/#organization'],
            'author' => ['@id' => $id . '/#organization'],
            'copyrightHolder' => ['@id' => $id . '/#organization'],
            'citation' => $article['citation'] ?? null,
            'license' => $article['license'] ?? null,
            ...self::parseItemObject($article['entities'] ?? [])
        ];

        if($thumbnail){
            $schema['thumbnailUrl'] = self::toImageUrl($thumbnail ?? '');
        }

        if($words !== null){
            $schema['wordCount'] = (int) $words;
        }

        if($comments !== null){
            $schema['commentCount'] = (int) $comments;
        }

        if(!empty($author)){
            $authorId = kebab_case($author['id'] ?? $author['name'] ?? '');
            $image = $author['image'] ?? null;
    
            $schema['author'] = [
                '@type' => 'Person',
                '@id' => $id . '#/person/' . $authorId,
                'name' => $author['name'] ?? $author['id'] ?? '',
                'url' => $author['url'] ?? (self::$url . "/author/{$authorId}"),
                ...self::parseItemObject($author['entities'] ?? [])
            ];

            if($image){
                $schema['author']['image'] = self::toImageObject(
                    $image, 
                    "{$id}/person/{$authorId}/#personlogo",
                    $language
                );
            }

        }

        return $schema;
    }

    /**
     * Build a normalized Schema.org Product object.
     *
     * This method constructs a Product schema with:
     * - structured Offer data (price, currency, availability)
     * - normalized keyword aggregation
     * - consistent image and brand handling
     *
     * Supports flexible input where offer data may be partially defined.
     *
     * @param string            $urlId       Canonical product URL (used for @id)
     * @param string|array|null $url         The request product URL override.
     * @param string|null       $title       Fallback product name
     * @param string|null       $description Fallback description
     *
     * @return array<string,mixed>           Structured Product schema
     */
    public static function buildProductSchema(
        string $urlId, 
        array|string|null $url, 
        ?string $title, 
        ?string $description,
        ?string $imageUrl
    ): array
    {
        $product = self::getObjectValue('product', []);
        $description = self::escape($product['description'] ?? $description);
        $keywords = self::addKeywords($product['keywords'] ?? []);
        $offers = $product['offers'] ?? [];
        $thumbnail = $product['thumbnail'] ?? $imageUrl ?? null;
        $brand = $product['brand'] ?? [];
        $type = $product['type'] ?? 'Product';

        $schema = [
            '@type' => $type,
            '@id' => "{$urlId}/#{$type}",
            'name' => $product['name'] ?? $title,
            'description' => $description,
            'category' => $product['category'] ?? '',
            'url' => $url,
            'sku' => $product['sku'] ?? null,
            'image' => self::toImageObject(
                $product['image'] ?? null, 
                "{$urlId}/#{$type}Image",
                null,
                true,
                "{$urlId}/#primaryimage"
            ),
            'keywords' => $keywords,
            ...self::parseItemObject($product['entities'] ?? [])
        ];

        if($thumbnail){
            $schema['thumbnailUrl'] = self::toImageUrl($thumbnail ?? '');
        }

        if($brand){
            $schema['brand'] = [
                '@type' => 'Brand',
                ...self::parseItemObject($brand)
            ];
        }

        if($offers){
            $schema['offers'] = self::parseOffers($offers);
        }

        return $schema;
    }

    /**
     * Normalize a Schema.org enum value into a full URL.
     *
     * Accepts either:
     * - short form (e.g. "InStock")
     * - full URL (e.g. "https://schema.org/InStock")
     *
     * @param string $value
     * @return string
     */
    private static function toSchemeUrl(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return str_contains($value, 'schema.org')
            ? $value
            : "https://schema.org/{$value}";
    }

    /**
     * Merge and normalize keywords into a unique, lowercase list.
     *
     * Accepts both comma-separated string and array formats. Ensures
     * consistent formatting for SEO and prevents duplication across
     * schema nodes.
     *
     * @param array|string $keywords
     * @return array<int,string> Return array list of keywords.
     */
    private static function addKeywords(array|string $keywords): array
    {
        if($keywords === '' || $keywords === []){
            return self::$extends['keywords'] ?? [];
        }

        if (is_string($keywords)) {
            $keywords = preg_split('/\s*,\s*/', $keywords, -1, PREG_SPLIT_NO_EMPTY);
        }

        $keywords = array_merge(
            self::$extends['keywords'] ?? [],
            $keywords
        );

        $values = [];

        foreach($keywords as $keyword){
            $keyword = strtolower(trim((string) $keyword));

            if($keyword === ''){
                continue;
            }
            
            $values[$keyword] = $keyword;
        }

        return self::$extends['keywords'] = array_values($values);
    }


    /**
     * Parse product offers into Schema.org JSON-LD format.
     *
     * Converts a single offer or a list of offers into an array of structured
     * `Offer` objects, including price, currency, availability, condition, seller,
     * eligible quantity, validity date, and optional external URLs.
     *
     * Supports:
     * - Single offer as associative array
     * - Multiple offers as a list of arrays
     * - Optional external links via `url` (string or array)
     *
     * @param array|object|null $offers Single offer or list of offers
     *
     * @return array An array of offers formatted for JSON-LD consumption
     */
    private static function parseOffers($offers): array
    {
        if(!$offers){
            return [];
        }

        $offers = array_is_list($offers) ? $offers : [$offers];
        $schema = [];

        foreach($offers as $offer){
            $eligible = $offer['eligibleQuantity'] ?? $offer['eligible'] ?? [];
            $function = $offer['function'] ?? $offer['businessFunction'] ?? null;
            $pricing = $offer['price'] ?? null;
            $condition = $offer['condition'] ?? null;
            $price = null;
            $currency = null;
            $until = null;

            if($pricing && is_array($pricing)){
                $price = $pricing['price'] ?? null;
                $until = $pricing['validUntil'] ?? null;
                $currency = $pricing['currency'] ?? $pricing['priceCurrency'] ?? null;
            }

            $price    ??= ($offer['price'] ?? 0.0);
            $until    ??= ($offer['validUntil'] ?? null);
            $currency ??= ($offer['currency'] ?? $offer['priceCurrency'] ?? 'USD');

            $item = [
                '@type' => 'Offer',
                'price' => (string) $price,
                'priceCurrency' => $currency,
                'availability' => self::toSchemeUrl($offer['availability'] ?? 'InStock')
            ];

            if($until){
                $item['priceValidUntil'] = self::toDate($until);
            }

            if($condition){
                $item['itemCondition'] = self::toSchemeUrl($condition);
            }

            if($function){
                $item['businessFunction'] = self::toSchemeUrl($function);
            }

            if($eligible){
                $item['eligibleQuantity'] = $eligible;
            }

            if (!empty($offer['seller'])) {
                $item['seller'] = $offer['seller'];
            }

            if (!empty($offer['url'])) {
                $item['url'] = array_is_list($offer['url']) 
                    ? $offer['url'] 
                    : [$offer['url']];
            }
            
            $schema[] = array_merge($item, self::parseItemObject($offer['entities'] ?? []));
        }

        return $schema;
    }

    /**
     * Normalize schema object structure by:
     * - Converting reserved keys (type → @type, id → @id)
     * - Recursively parsing nested objects
     * - Handling image-like fields
     * - Merging keywords into global context
     *
     * @param array<string,mixed>|null $items
     * @return array<string,mixed>
     */
    private static function parseItemObject(?array $items): array 
    {
        if(!$items){
            return [];
        }

        $data = [];
        $type = null;
        $id = null;

        foreach ($items as $property => $item) {

            $key = match ($property) {
                'type' => '@type',
                'id'   => '@id',
                default => $property,
            };

            if ($key === 'keywords') {
                $data['keywords'] = self::addKeywords($item);
                continue;
            }

            if (is_array($item)) {
                $type = null;
                $id = null;

                if (array_is_list($item)) {
                    foreach ($item as $name => $value) {
                        $item[$name] = is_array($value)
                            ? self::parseItemObject($value)
                            : $value;
                    }

                } else {
                    if (in_array($property, ['image', 'logo', 'photo'], true)) {
                        $item = self::toImageObject($item, $id, null, true);
                    } else {
                        $item = self::parseItemObject($item);
                    }
                }
            }else{
                $type ??= ($property === 'type') ? $item : null;
                if($property === 'id'){
                    $item = "{$item}/#{$type}";
                    $id ??= "{$item}/#{$type}";
                }
            }

            if($item === null || $item === ''){
                continue;
            }

            $data[$key] = $item;
        }

        return $data;
    }

    /**
     * Filters schema data by removing keys with unwanted values and dropping empty items.
     *
     * Iterates through each schema block and removes any values that match
     * the predefined filter list stored in $this->filterValues. 
     * Empty arrays are skipped entirely to prevent adding invalid or useless data 
     * to the resulting @graph structure.
     *
     * @param array $schema Input schema data to be cleaned.
     * @return array Cleaned schema data, ready for inclusion in the structured data graph.
     */
    private static function filter(array $schema, array $filters): array 
    {
        $graph = [];
        foreach ($schema as $item) {
            if($item === []){
                continue;
            }

            $clean = array_filter(
                $item, 
                fn(mixed $v) => !in_array($v, $filters, true)
            );

            if ($clean !== []) {
                $graph[] = $clean;
            }
        }

        return $graph;
    }

    /**
     * Safely escape a string for HTML output.
     *
     * Converts special characters to HTML entities to prevent XSS attacks
     * when rendering dynamic content in HTML.
     *
     * @param string|float|int|bool|null $input The raw input string.
     * 
     * @return string Return the escaped string safe for HTML output.
     */
    private static function escape(string|float|int|bool|null $input): string 
    {
        return ($input && is_string($input))
            ? htmlspecialchars($input, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false)
            : (string) $input;
    }

    /**
     * Convert an image value into a URL string, ImageObject, or a list of ImageObjects.
     *
     * Accepts either a string (direct image URL), an associative array (structured image data),
     * or a list of image URLs/objects if `$allowList` is enabled.
     *
     * @param string|array|null $image     The image data (URL, array, or list of images).
     * @param string $urlId
     * @param string|null $language
     * @param bool              $allowList Allow array lists for multiple images.
     *
     * @return string|array|null Returns a single URL string, an ImageObject array, 
     *                           a list of ImageObjects, or null if no image is provided.
     */
    private static function toImageObject(
        string|array|null $image, 
        ?string $urlId = null,
        ?string $language = null,
        bool $allowList = false,
        ?string $defaultId = null
    ): string|array|null
    {
        if(!$image){
            if(!$allowList && $defaultId){
                return ['@id' => $defaultId];
            }
            
            return $allowList ? null : [];
        }

        if(is_string($image)){
            return self::toImageUrl($image);
        }

        if($allowList && array_is_list($image)){
            $list = [];

            foreach($image as $url){
                $list[] = self::toImage($url);
            }

            return $list;
        }

        $image = self::toImage($image);

        if(!$image){
            if(!$allowList && $defaultId){
                return ['@id' => $defaultId];
            }

            return $allowList ? null : [];
        }

        $data = [
            '@type' => 'ImageObject',
            ...$image
        ];

        if($urlId && empty($data['@id'])){
            $data['@id'] = $urlId;
        }

        if($language && empty($data['inLanguage'])){
            $data['inLanguage'] = $language;
        }

        return $data;
    }

    /**
     * Normalize a single image value into an ImageObject.
     *
     * Builds a structured ImageObject array from a URL string or associative array.
     * Adds optional caption, height, width, and merges custom entity properties.
     *
     * @param array|string|null $item Image URL or structured image array.
     *
     * @return array|string|null Returns an ImageObject array or URL string, 
     *                           or null if no valid image is found.
     */
    private static function toImage(array|string|null $item): mixed
    {
        $image = $item['url'] ?? null;

        if(!$image){
            return self::toImageUrl($item);
        }

        $url = isset($item['url']) ? self::toImageUrl($item['url']) : self::toImageUrl($item);

        if (!$url) {
            return null;
        }

        $object = [
            'url' => $url,
            'contentUrl' => $url,
            ...($image['entities'] ?? [])
        ];

        foreach($item as $name => $value) {
            if(!$value || $name === 'entities'){
                continue;
            }

            $object[$name] = $value;
        }

        return $object;
    }

    /**
     * Build valid <meta> and <link> tags from a schema config.
     *
     * @param array $items Array of tag definitions.
     * 
     * @return string HTML string with head tags only.
     */
    private static function buildHeaderTags(array $items): string 
    {
        $allowed = ['meta', 'link'];
        $html = '';

        foreach ($items as $item) {
            if (!isset($item['@type'], $item['attributes']) || !is_array($item['attributes'])) {
                continue; 
            }

            $tag = strtolower(trim($item['@type']));

            if (!in_array($tag, $allowed, true)) {
                continue;
            }

            $attr = '';
            foreach ($item['attributes'] as $key => $value) {
                if ($value === false || $value === null){
                    continue;
                }

                $attr .= self::escape($key) . '="';

                if ($value === true) {
                    $attr .=  self::escape($key) . '" ';
                } else {
                    $attr .= self::escape((string) $value) . '" ';
                }
            }

            $html .= "<{$tag} {$attr}/>\n";
        }

        return $html;
    }

    /**
     * Build OpenGraph or Twitter meta tags.
     *
     * @param string $graph      Either 'og' or 'twitter'
     * @param array  $properties Key/value pairs of graph data
     * @return string HTML meta tags string
     */
    private static function addOpenGraph(string $graph, array $properties): string 
    {
        $tag = '';
        $properties += [
            'title' => self::getObjectValue("title", ''),
            'description' => self::getObjectValue("description", '')
        ]; 

        if($graph === 'og'){
            $properties['url'] ??= self::getObjectValue('url', '');
            $properties['locale'] ??= self::getDefault('locale', 'en');
            $properties['site_name'] ??= self::getObjectValue("name", '');
        }

        if(!isset($properties['image']['url']) && ($image = self::getObjectValue('image', []))){
            $properties['image'] = $image;
        }

        foreach($properties as $property => $content){
            if($content !== 0 && empty($content)){
                continue;
            }

            $isArray = is_array($content);

            if($property === 'image' && $isArray){
                foreach($content as $key => $value){
                    $value = self::escape(is_array($value) 
                        ? implode(', ', $value) 
                        : $value
                    );

                    $idx = ":$key" ;

                    if($key === 'url'){
                        $idx = '';
                        $value = self::toImageUrl($value);
                    }
      
                    $tag .= '<meta property="' . $graph . ':image' . $idx .'" content="'. $value .'" />';
                }

                continue;
            }

            if($graph === 'twitter' && ($property === 'site' || $property === 'creator')){
                $content = '@' . ltrim($content, '@');
            }

            $key = "$graph:$property";

            if($graph === 'og' && $property === 'pages'){
                $key = "fb:pages";
            }

            $value = self::escape($isArray ? implode(', ', $content) : $content);

            $tag .= '<meta property="' . $key .'" content="'. $value .'" />';
        }

        return $tag;
    }

    /**
     * Retrieve an absolute image URL for schema or meta tags.
     *
     * If the given key contains an absolute URL (http/https), it is returned as-is.  
     *
     * @param string|null $image Image url or name.
     * 
     * @return string Return the full image URL or an empty string if unavailable.
     */
    private static function toImageUrl(?string $image): string 
    {
        if(empty($image)){
            return '';
        }

        if ((str_starts_with($image, 'http://') || str_starts_with($image, 'https://'))) {
            return $image;
        }

        $imageObject = self::getObjectValue('image', []);

        if($imageObject === []){
            return $image;
        }

        $assets = rtrim((string) ($imageObject['assets'] ?? ''), '/');

        return ($assets === '') 
            ? $image 
            : $assets . '/' . ltrim($image, '/');
    }

    /**
     * Converts a date string to ISO 8601 format.
     *
     * @param string|null $date The key to convert it's value to date.
     * 
     * @return string Return the date in ISO 8601 format.
     */
    private static function toDate(?string $date): string
    {
        if($date === null || trim($date) === ''){
            return '';
        }

        try{
            return Time::parse($date)->format('Y-m-d\TH:i:sP');
        }catch(\Throwable){}

        return $date;
    }

    /**
     * Get year from publish or modified date.
     * 
     * @param string $date The date to get the year from.
     * 
     * @return string Return year from publish or modified date.
     */
    private static function toYear(?string $date): string 
    {
        return ($date === null || trim($date) === '') 
            ? '' 
            : date('Y', strtotime($date));
    }

    /**
     * Create and return breadcrumb list array.
     * 
     * @param array $breadcrumbs The current page breadcrumbs.
     * 
     * @return array<int,mixed> Return the breadcrumb list.
     */
    private static function breadcrumbs(array $breadcrumbs, ?string $orgDescription): array
    {
        $listItem = [];

        foreach ($breadcrumbs as $index => $page) {
            $position = $index + 1;
            $item = [
                '@type' => 'ListItem',
                'position' => $position,
            ];

            $previous = ($index > 0) ? $breadcrumbs[$index - 1] : false;
            $next = ($index < count($breadcrumbs) - 1) ? $breadcrumbs[$position] : false;

            if($next){
                $item['nextItem'] = rtrim($next['url'], '/') . '/#listItem';
            }

            if($previous){
                $item['previousItem'] = rtrim($previous['url'], '/') . '/#listItem';
            }

            $description = $page['description'] ?? null;

            if(!$description){
                $item['name'] = $page['name'] ?? '';
                $item['item'] = $page['url'] ?? '';
                $listItem[] = $item;
                continue;
            }
            
            $item['item'] = [
                '@type' => 'WebPage',
                '@id' => rtrim($page['url'] ?? '', '/') . '/#webpage',
                'name' => $page['name'] ?? '',
                'description' => self::escape($page['description'] ?? $orgDescription ?? ''),
                'url' => $page['url'] ?? ''
            ];

            $listItem[] = $item;
        }

        return $listItem;
    }

    /**
     * Loads the default configuration values for SEO meta data.
     *
     * @return void
     */
    private static function intExtendsForWebpage(): void
    {
        self::$extends = [
            'id' => self::getDefault('id', APP_URL),
            'name' => self::getDefault('name', APP_NAME),
            'url' => self::getDefault('url'),
            'language' => self::getDefault('language', 'en-US'),
            'locale' => self::getDefault('locale', 'en'),
            'title' => self::getDefault('title'),
            'image' => self::getDefault('image', []),
            'keywords' => self::getDefault('keywords', []),
            'isArticle' => false,
            'isProduct' => false,
            'article' => [],
            'product' => [],
            'canonicals' => [],
            'breadcrumbs' => [],
            'global.entities' => [],
            'website.entities' => [],
            'webpage.entities' => [],
            'organization' => self::getDefault('organization', []),
            'description' => self::getDefault('description'),
            'facebook' => self::getDefault('facebook', []),
            'twitter' => self::getDefault('twitter', []),
            'search' => self::getDefault('search', []),
        ];
    }

    /**
     * Get item from manifest.
     * 
     * @param string $key The key to return it's value.
     * @param mixed $default The default value (default: null).
     * 
     * @return mixed Return the values of the provided key.
     */
    private static function getDefault(string $key, mixed $default = null): mixed
    {
        return self::$default[$key] ?? $default;
    }
    
    /**
     * Add URL query parameters if any.
     *
     * @param string $url The URL to add.
     * @param string $key The Key to validate.
     * 
     * @return string Return URL with query param.
     */
    private static function toQueryParams(string $url, string $key): string 
    {
        $query = Request::capture()->getQueryString();

        if(empty($query) || !in_array($key, ['url', 'canonicals'])){
            return $url;
        }

        $url = trim($url, '&');

        return str_contains($url, '?') ? "{$url}&{$query}" : "{$url}?{$query}";
    }
}