<?php

use App\Models\PageVisit;

test('the app link files are not served until the app is configured', function () {
    config(['services.mobile_app.ios_app_ids' => [], 'services.mobile_app.android_package' => null, 'services.mobile_app.android_sha256_fingerprints' => []]);

    $this->get('/.well-known/apple-app-site-association')->assertNotFound();
    $this->get('/.well-known/assetlinks.json')->assertNotFound();
});

test('iOS gets the app IDs and the paths the app opens', function () {
    config(['services.mobile_app.ios_app_ids' => ['ABCDE12345.com.example.app']]);

    $this->get('/.well-known/apple-app-site-association')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([
            'applinks' => [
                'details' => [[
                    'appIDs' => ['ABCDE12345.com.example.app'],
                    'components' => [['/' => '/reset-password/*']],
                ]],
            ],
        ]);
});

test('Android gets the package and its signing fingerprints', function () {
    config([
        'services.mobile_app.android_package' => 'com.example.app',
        'services.mobile_app.android_sha256_fingerprints' => ['AB:CD:EF', '12:34:56'],
    ]);

    $this->get('/.well-known/assetlinks.json')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => 'com.example.app',
                'sha256_cert_fingerprints' => ['AB:CD:EF', '12:34:56'],
            ],
        ]]);
});

test('Android needs both the package and a fingerprint', function () {
    config(['services.mobile_app.android_package' => 'com.example.app', 'services.mobile_app.android_sha256_fingerprints' => []]);

    $this->get('/.well-known/assetlinks.json')->assertNotFound();
});

test('the files set no cookies and are not counted as page visits', function () {
    config(['services.mobile_app.ios_app_ids' => ['ABCDE12345.com.example.app']]);

    $response = $this->get('/.well-known/apple-app-site-association', ['User-Agent' => 'swcd (unknown version) CFNetwork/1410 Darwin/22.6.0'])
        ->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and(PageVisit::count())->toBe(0);
});

test('android fingerprints are upper-cased', function () {
    putenv('ANDROID_SHA256_FINGERPRINTS=ab:cd:ef , 12:34:5f');
    $config = require config_path('services.php');
    putenv('ANDROID_SHA256_FINGERPRINTS');

    expect($config['mobile_app']['android_sha256_fingerprints'])->toBe(['AB:CD:EF', '12:34:5F']);
});
