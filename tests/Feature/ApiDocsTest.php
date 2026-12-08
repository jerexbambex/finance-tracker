<?php

use App\Support\Docs\ApiDocs;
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
