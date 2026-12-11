<?php

use App\Support\Docs\ApiDocs;
use App\Support\Docs\CodeBlockRenderer;
use App\Support\Docs\RequestSnippets;
use Illuminate\Support\Facades\Route;

test('every page in the sidebar renders', function (string $slug) {
    $this->get(route('docs.api', $slug))
        ->assertOk()
        ->assertSee('<h1>'.e(ApiDocs::title($slug)).'</h1>', false)
        ->assertSee('noindex');
})->with(fn () => ApiDocs::order());

test('the docs open on the introduction', function () {
    $this->get('/docs/api')->assertOk()->assertSee('Base URL');
});

test('an unknown page is not found', function () {
    $this->get('/docs/api/nope')->assertNotFound();
});

test('endpoint headings get a method badge and an anchor', function () {
    $this->get(route('docs.api', 'authentication'))
        ->assertSee('<h3 id="post-auth-login" class="endpoint">', false)
        ->assertSee('<span class="method method-POST">POST</span><span class="endpoint-path">/auth/login</span>', false)
        ->assertSee('href="#post-auth-login"', false);
});

test('callouts are styled', function () {
    $this->get(route('docs.api', 'accounts'))->assertSee('class="callout callout-Warning"', false);
});

test('every API route is documented', function () {
    $documented = collect(glob(resource_path('docs/api/*.md')))
        ->flatMap(fn (string $file) => preg_match_all('~^### (GET|POST|PUT|PATCH|DELETE) (/\S+)~m', file_get_contents($file), $m) ? array_map(null, $m[1], $m[2]) : [])
        ->map(fn (array $endpoint) => $endpoint[0].' '.preg_replace('/\{[^}]+\}/', '{}', $endpoint[1]))
        ->all();

    $missing = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/') && $route->uri() !== 'api/v1/health')
        ->reject(function ($route) use ($documented) {
            $path = preg_replace('/\{[^}]+\}/', '{}', substr($route->uri(), strlen('api/v1')));

            return collect($route->methods())->contains(fn ($method) => in_array($method.' '.$path, $documented, true));
        })
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

test('code samples are labelled as request, response or object', function () {
    $this->get(route('docs.api', 'transfers'))
        ->assertSee('<div class="code code-request code-sample"><div class="code-head"><span class="code-role">Request</span>', false)
        ->assertSee('<span class="code-role">Response</span><span class="code-status code-status-2xx">201</span>', false);
});

test('every json and bash sample says whether it is a request, a response or an object', function () {
    $unlabelled = collect(glob(resource_path('docs/api/*.md')))
        ->flatMap(function (string $file) {
            preg_match_all('/^```(json|bash)(?: (\w+))?.*$/m', file_get_contents($file), $matches, PREG_SET_ORDER);

            return collect($matches)
                ->reject(fn (array $match) => in_array($match[2] ?? null, CodeBlockRenderer::ROLES, true))
                ->map(fn (array $match) => basename($file).': '.$match[0]);
        })
        ->values()
        ->all();

    expect($unlabelled)->toBe([]);
});

test('every endpoint shows its request', function (string $slug) {
    $sections = preg_split('#(?=<h[23] )#', ApiDocs::render($slug)['html']);

    $missing = collect($sections)
        ->filter(fn (string $section) => str_contains(strtok($section, "\n"), 'class="endpoint"'))
        ->reject(fn (string $section) => str_contains($section, 'class="code code-request'))
        ->map(fn (string $section) => strip_tags(strtok($section, "\n")))
        ->values()
        ->all();

    expect($missing)->toBe([]);
})->with(fn () => ApiDocs::order());

test('request samples have a tab for every language', function () {
    $response = $this->get(route('docs.api', 'transfers'));

    foreach (RequestSnippets::LANGUAGES as $language => $label) {
        $response->assertSee('data-lang="'.$language.'"', false)->assertSee('>'.$label.'</button>', false);
    }

    $response->assertSee(e('curl -X POST "https://penniepal.com/api/v1/transfers"'), false)
        ->assertSee(e('"fromAccountId": "c0b1…"'), false);
});

test('only endpoints behind a token send one', function () {
    $login = ApiDocs::render('authentication')['html'];
    $login = substr($login, strpos($login, 'id="post-auth-login"'));
    $login = substr($login, 0, strpos($login, '<h3 ', 10));

    expect($login)->toContain('code-sample')->not->toContain('Authorization');

    expect(ApiDocs::render('transfers')['html'])->toContain('Authorization: Bearer &lt;access-token&gt;');
});

test('the route decides whether a request needs a token', function () {
    expect(ApiDocs::requiresAuth('POST', '/auth/login'))->toBeFalse()
        ->and(ApiDocs::requiresAuth('POST', '/auth/refresh'))->toBeFalse()
        ->and(ApiDocs::requiresAuth('GET', '/accounts'))->toBeTrue()
        ->and(ApiDocs::requiresAuth('DELETE', '/accounts/{id}'))->toBeTrue();
});

test('request blocks outside endpoints get language tabs too', function () {
    $intro = ApiDocs::render('introduction')['html'];

    expect(substr_count($intro, 'code-sample'))->toBe(2)
        ->and($intro)->toContain(e('curl "https://penniepal.com/api/v1/health"'))
        ->and($intro)->toContain(e('curl "https://penniepal.com/api/v1/accounts" \\'));
});

test('a request block can upload a file, carry a query string or use a full URL', function () {
    expect(ApiDocs::render('statements')['html'])->toContain(e('-F "file=@gtbank-november.csv"'))
        ->and(ApiDocs::render('responses')['html'])->toContain(e('"https://penniepal.com/api/v1/transactions?page=2&perPage=50"'))
        ->and(ApiDocs::render('assistant')['html'])->toContain(e("fetch('https://penniepal.com/converse/assistant/mobile'"));
});

test('no request is left as plain code', function (string $slug) {
    expect(ApiDocs::render($slug)['html'])->not->toContain('class="code code-request"');
})->with(fn () => ApiDocs::order());
