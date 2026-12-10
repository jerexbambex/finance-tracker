<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * The files iOS and Android fetch to let the mobile app open penniepal.com
 * links itself (Universal Links, App Links), such as the password reset link,
 * which the app finishes with POST /api/v1/auth/reset-password.
 *
 * Built from config('services.mobile_app'); each answers 404 until its
 * platform is configured, so links keep opening the website.
 */
class AppLinksController extends Controller
{
    /** Served at /.well-known/apple-app-site-association. */
    public function apple(): JsonResponse
    {
        $appIds = config('services.mobile_app.ios_app_ids');
        abort_if(empty($appIds), 404);

        return $this->json([
            'applinks' => [
                'details' => [[
                    'appIDs' => $appIds,
                    'components' => array_map(fn (string $path) => ['/' => $path], config('services.mobile_app.paths')),
                ]],
            ],
        ]);
    }

    /** Served at /.well-known/assetlinks.json. */
    public function android(): JsonResponse
    {
        $package = config('services.mobile_app.android_package');
        // Upper-cased: the form Digital Asset Links documents.
        $fingerprints = array_map(strtoupper(...), config('services.mobile_app.android_sha256_fingerprints'));
        abort_if(empty($package) || empty($fingerprints), 404);

        return $this->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $package,
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]]);
    }

    /** Plain JSON, cacheable for an hour: Apple's CDN and Android re-fetch these on their own schedule. */
    private function json(array $data): JsonResponse
    {
        return response()->json($data, options: JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
