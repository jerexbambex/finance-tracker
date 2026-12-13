<?php

use App\Models\PageVisit;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;

test('the app link files are not served until the app is configured', function () {
    config(['services.mobile_app.ios_app_ids' => [], 'services.mobile_app.android_package' => null, 'services.mobile_app.android_sha256_fingerprints' => []]);

    $this->get(route('app-links.apple'))->assertNotFound();
    $this->get(route('app-links.android'))->assertNotFound();
});

test('iOS gets the app IDs, the paths the app opens and password sharing', function () {
    config(['services.mobile_app.ios_app_ids' => ['ABCDE12345.com.example.app']]);

    $this->get(route('app-links.apple'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([
            'applinks' => [
                'details' => [[
                    'appIDs' => ['ABCDE12345.com.example.app'],
                    'components' => [
                        ['/' => '/reset-password/*'],
                        ['/' => '/email/verify/*'],
                        ['/' => '/dashboard'],
                        ['/' => '/budgets'],
                        ['/' => '/reminders'],
                    ],
                ]],
            ],
            'webcredentials' => ['apps' => ['ABCDE12345.com.example.app']],
        ]);
});

test('the app opens the links the emails send', function () {
    $user = User::factory()->unverified()->create();
    $emailed = [
        (new VerifyEmail)->toMail($user)->actionUrl,
        route('password.reset', ['token' => 'abc', 'email' => $user->email]),
        url('/dashboard'),
        url('/budgets'),
        url('/reminders'),
    ];
    $patterns = array_map(
        fn (string $path) => '#^'.str_replace('\\*', '.+', preg_quote($path, '#')).'$#',
        config('services.mobile_app.paths'),
    );

    foreach ($emailed as $link) {
        $path = parse_url($link, PHP_URL_PATH);
        expect(collect($patterns)->contains(fn (string $pattern) => preg_match($pattern, $path) === 1))
            ->toBeTrue("{$path} is not opened by the app");
    }
});

test('Android gets the package and its signing fingerprints', function () {
    config([
        'services.mobile_app.android_package' => 'com.example.app',
        'services.mobile_app.android_sha256_fingerprints' => ['AB:CD:EF', '12:34:56'],
    ]);

    $this->get(route('app-links.android'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([[
            'relation' => ['delegate_permission/common.handle_all_urls', 'delegate_permission/common.get_login_creds'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => 'com.example.app',
                'sha256_cert_fingerprints' => ['AB:CD:EF', '12:34:56'],
            ],
        ]]);
});

test('Android needs both the package and a fingerprint', function () {
    config(['services.mobile_app.android_package' => 'com.example.app', 'services.mobile_app.android_sha256_fingerprints' => []]);

    $this->get(route('app-links.android'))->assertNotFound();
});

test('the files set no cookies and are not counted as page visits', function () {
    config(['services.mobile_app.ios_app_ids' => ['ABCDE12345.com.example.app']]);

    $response = $this->get(route('app-links.apple'), ['User-Agent' => 'swcd (unknown version) CFNetwork/1410 Darwin/22.6.0'])
        ->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and(PageVisit::count())->toBe(0);
});

test('android fingerprints are upper-cased', function () {
    config([
        'services.mobile_app.android_package' => 'com.example.app',
        'services.mobile_app.android_sha256_fingerprints' => ['ab:cd:ef', '12:34:5f'],
    ]);

    $this->get(route('app-links.android'))
        ->assertOk()
        ->assertJsonPath('0.target.sha256_cert_fingerprints', ['AB:CD:EF', '12:34:5F']);
});

test('the files are at the paths iOS and Android fetch', function () {
    expect(route('app-links.apple', absolute: false))->toBe('/.well-known/apple-app-site-association')
        ->and(route('app-links.android', absolute: false))->toBe('/.well-known/assetlinks.json');
});
