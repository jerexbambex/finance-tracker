<?php

namespace App\Support\Docs;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * The mobile API reference served at /docs/api: one markdown file per page
 * in resources/docs/api, grouped in the sidebar by NAV.
 *
 * Writing conventions the renderer understands:
 * - "## " and "### " headings get anchors and appear under "On this page".
 * - A "### GET /path" style heading becomes an endpoint title with a method badge.
 * - A blockquote starting with **Note** or **Warning** becomes a callout.
 * - A code fence names its role after the language: ```json request,
 *   ```json response 201, ```json object. See CodeBlockRenderer.
 */
class ApiDocs
{
    public const NAV = [
        'Getting started' => [
            'introduction' => 'Introduction',
            'authentication' => 'Authentication',
            'account' => 'Account & security',
            'responses' => 'Responses & errors',
        ],
        'Money' => [
            'accounts' => 'Accounts',
            'categories' => 'Categories',
            'transactions' => 'Transactions',
            'transfers' => 'Transfers',
            'income' => 'Income',
            'statements' => 'Statement import',
            'receipts' => 'Receipt scanning',
        ],
        'Planning' => [
            'budgets' => 'Budgets',
            'goals' => 'Goals',
            'recurring-transactions' => 'Recurring transactions',
            'reminders' => 'Reminders',
        ],
        'Overview' => [
            'dashboard' => 'Dashboard',
            'net-worth' => 'Net worth & cash flow',
            'assistant' => 'AI assistant',
            'insights' => 'Insights',
            'plan' => 'Plan & usage',
            'notifications' => 'Notifications',
            'reports' => 'Reports & exports',
            'wrap' => 'Year wrap',
            'search' => 'Search & saved filters',
        ],
    ];

    private const METHODS = 'GET|POST|PUT|PATCH|DELETE';

    /** Bump when the renderer changes, so cached pages are rebuilt. */
    private const RENDER_VERSION = 3;

    public static function exists(string $slug): bool
    {
        return self::title($slug) !== null && is_file(self::path($slug));
    }

    public static function title(string $slug): ?string
    {
        foreach (self::NAV as $pages) {
            if (isset($pages[$slug])) {
                return $pages[$slug];
            }
        }

        return null;
    }

    public static function section(string $slug): ?string
    {
        foreach (self::NAV as $section => $pages) {
            if (isset($pages[$slug])) {
                return $section;
            }
        }

        return null;
    }

    /**
     * The pages in reading order, for previous/next links.
     *
     * @return list<string>
     */
    public static function order(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::NAV)));
    }

    /**
     * @return array{html: string, toc: list<array{id: string, text: string, level: int}>}
     */
    public static function render(string $slug): array
    {
        $file = self::path($slug);

        return Cache::remember('api-docs:'.self::RENDER_VERSION.':'.$slug.':'.filemtime($file), now()->addDay(), function () use ($file) {
            $html = self::converter()->convert(file_get_contents($file))->getContent();

            $toc = [];
            $used = [];
            $html = preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function (array $match) use (&$toc, &$used) {
                $text = trim(strip_tags(html_entity_decode($match[2])));
                $id = Str::slug(str_replace('/', ' ', $text));
                $id = isset($used[$id]) ? $id.'-'.(++$used[$id]) : $id;
                $used[$id] ??= 1;
                $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $match[1]];

                $inner = preg_replace('#^('.self::METHODS.')\s+(?:<code>)?(/\S*?)(?:</code>)?$#', '<span class="method method-$1">$1</span><span class="endpoint-path">$2</span>', trim($match[2]), 1, $isEndpoint);
                $class = $isEndpoint ? ' class="endpoint"' : '';

                return "<h{$match[1]} id=\"{$id}\"{$class}><a class=\"anchor\" href=\"#{$id}\" aria-hidden=\"true\">#</a>{$inner}</h{$match[1]}>";
            }, $html);

            $html = preg_replace('#<blockquote>\s*<p><strong>(Note|Warning|Tip)</strong>:?\s*#', '<blockquote class="callout callout-$1"><p><strong>$1</strong> ', $html);

            return ['html' => $html, 'toc' => $toc];
        });
    }

    /**
     * Every page and heading, for the search box.
     *
     * @return list<array{title: string, page: string, section: string, url: string}>
     */
    public static function searchIndex(): array
    {
        $index = [];

        foreach (self::order() as $slug) {
            if (! self::exists($slug)) {
                continue;
            }

            $url = route('docs.api', $slug);
            $index[] = ['title' => self::title($slug), 'page' => self::title($slug), 'section' => self::section($slug), 'url' => $url];

            foreach (self::render($slug)['toc'] as $heading) {
                $index[] = ['title' => $heading['text'], 'page' => self::title($slug), 'section' => self::section($slug), 'url' => $url.'#'.$heading['id']];
            }
        }

        return $index;
    }

    private static function converter(): MarkdownConverter
    {
        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addRenderer(FencedCode::class, new CodeBlockRenderer, 10);
        $environment->addRenderer(RequestSample::class, new RequestSampleRenderer);
        $environment->addEventListener(DocumentParsedEvent::class, new AttachRequestSamples(self::requiresAuth(...)));

        return new MarkdownConverter($environment);
    }

    /**
     * Whether the API route behind a documented endpoint needs an access token.
     * A path the router doesn't know is assumed to need one.
     */
    public static function requiresAuth(string $method, string $path): bool
    {
        static $public = null;

        $public ??= collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->reject(fn ($route) => in_array('auth:sanctum', $route->gatherMiddleware(), true))
            ->flatMap(fn ($route) => array_map(fn ($verb) => $verb.' '.self::normalize('/'.substr($route->uri(), strlen('api/v1/'))), $route->methods()))
            ->flip()
            ->all();

        return ! isset($public[$method.' '.self::normalize($path)]);
    }

    private static function normalize(string $path): string
    {
        return preg_replace('/\{[^}]+\}/', '{}', rtrim($path, '/'));
    }

    private static function path(string $slug): string
    {
        return resource_path('docs/api/'.$slug.'.md');
    }
}
