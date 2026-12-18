<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'anthropic' => [
        // Reads PDF bank statements on the import page.
        // "anthropic" calls the Claude API with ANTHROPIC_API_KEY; "bedrock"
        // goes through Amazon Bedrock with the server's AWS credentials.
        'driver' => env('STATEMENT_AI_DRIVER', 'anthropic'),
        'key' => env('ANTHROPIC_API_KEY'),
        // Reads PDF statements. Haiku matched Opus to the cent on a real statement
        // at about a fortieth of the cost; when a read's transactions don't add
        // up to the statement's balances, the fallback model reads it again.
        'statement_model' => env('STATEMENT_AI_MODEL', 'claude-haiku-5-5'),
        'statement_fallback_model' => env('STATEMENT_AI_FALLBACK_MODEL', 'claude-sonnet-5-5'),
        'aws_region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
        // The finance assistant in /chat. Haiku keeps a message well under a cent.
        'chat_model' => env('CHAT_AI_MODEL', 'claude-haiku-5-5'),
        // Reads receipt photos into a transaction draft: about a tenth of a cent each on Haiku.
        'receipt_model' => env('RECEIPT_AI_MODEL', 'claude-haiku-5-5'),
        // Reads a receipt again when the first read's total is missing, blurred
        // or doesn't add up to its items and tax. Empty = never re-read.
        'receipt_fallback_model' => env('RECEIPT_AI_FALLBACK_MODEL', 'claude-sonnet-5-5'),
        // US dollars per million tokens [input, output], for spending caps.
        // A model not listed is costed at the most expensive rate.
        'prices' => [
            'claude-opus-5-5' => [4.00, 20.00],
            'claude-sonnet-5-5' => [2.00, 10.00],
            'claude-haiku-5-5' => [0.10, 0.50],
        ],
        // Models that charge more for a whole request once its prompt (cached
        // tokens included) is over a size: [tokens, input price, output price].
        // Long PDF statements are read in parts to stay under it (PdfSplitter).
        'long_prompt_prices' => [
            'claude-haiku-5-5' => [100_000, 0.50, 2.50],
        ],
        // Ceiling on what PDF reading can cost across all users per calendar
        // month, in US dollars; reads pause when it's reached. Empty = no ceiling.
        'monthly_budget_usd' => env('STATEMENT_AI_MONTHLY_BUDGET_USD'),
    ],

    'exchange_rates' => [
        // Defaults to open.er-api.com: free, keyless, updated daily, USD-based.
        // Swap for a paid provider's URL (+ its own key baked into the URL or
        // added in ExchangeRateProvider) without touching the rest of the app.
        'url' => env('EXCHANGE_RATE_API_URL', 'https://open.er-api.com/v6/latest/USD'),
    ],

    // Texts: the codes that add a phone number to an account. termii sends
    // them, log writes them to the log (local development). Unset, nothing is
    // sent and the app and website don't offer phone numbers.
    'sms' => [
        'driver' => env('SMS_DRIVER'),
        // Countries numbers can be added in (ISO codes, comma-separated):
        // texts elsewhere cost more and invite fraud, so only Nigeria unless set.
        'countries' => env('SMS_COUNTRIES', 'NG'),
    ],

    // https://developer.termii.com/messaging-api. The sender ID must be one
    // Termii approved; base_url is the one on the account's dashboard. The
    // dnd channel reaches numbers on Do Not Disturb, which one-time codes need.
    'termii' => [
        'api_key' => env('TERMII_API_KEY'),
        'sender_id' => env('TERMII_SENDER_ID'),
        'base_url' => env('TERMII_BASE_URL', 'https://api.ng.termii.com'),
        'channel' => env('TERMII_CHANNEL', 'dnd'),
    ],

    // The mobile app's identity, for the files that let it open penniepal.com
    // links instead of the browser. Set only in the env: until a platform's
    // values are set, its file answers 404 and links open the website.
    'mobile_app' => [
        // "TEAMID.bundle.id", comma-separated for more than one app.
        'ios_app_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('IOS_APP_IDS', ''))))),
        'android_package' => env('ANDROID_PACKAGE_NAME'),
        // SHA-256 signing certificate fingerprints ("AB:CD:…"), comma-separated:
        // the upload key and Play App Signing's key both, when Play re-signs.
        'android_sha256_fingerprints' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDROID_SHA256_FINGERPRINTS', ''))))),
        // The pages the app opens: each one it has a screen for, landing on the
        // same place in it. iOS reads them here (a trailing * matches anything
        // under the section); Android's are in the app's manifest, and the app
        // routes them in lib/app/router.dart. Keep the three in step. Single
        // pages are exact, so /reports/pdf and /insights/ai/status (a download
        // and JSON) stay on the website. So does billing: app store rules keep
        // payments on the web, and Stripe returns to /settings/billing.
        'paths' => [
            // The emailed links: password reset and email verification.
            '/reset-password/*', '/email/verify/*',
            // Sections: the list, and each item's pages (show, edit, create).
            '/accounts', '/accounts/*',
            '/transactions', '/transactions/*',
            '/budgets', '/budgets/*',
            '/goals', '/goals/*',
            '/categories', '/categories/*',
            '/recurring-transactions', '/recurring-transactions/*',
            '/reminders', '/reminders/*',
            '/chat', '/chat/*',
            // Settings, page by page: everything but billing.
            '/settings', '/settings/profile', '/settings/password', '/settings/two-factor',
            '/settings/appearance', '/settings/data-management',
            // Single pages.
            '/dashboard', '/insights', '/cash-flow', '/net-worth', '/reports',
            '/search', '/notifications', '/transfers/create', '/import/transactions',
            '/login', '/register', '/forgot-password',
        ],
    ],

];
