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

    // Test and Live key pairs both live here side by side; which one is actually used
    // is decided at runtime by the "stripe_mode" Setting (Admin > Settings > Donations
    // & Payments), resolved via App\Services\StripeConfigService — see that class rather
    // than reading config('services.stripe.*') directly anywhere in application code.
    'stripe' => [
        'test_key' => env('STRIPE_TEST_KEY'),
        'test_secret' => env('STRIPE_TEST_SECRET'),
        'test_webhook_secret' => env('STRIPE_TEST_WEBHOOK_SECRET'),
        'live_key' => env('STRIPE_LIVE_KEY'),
        'live_secret' => env('STRIPE_LIVE_SECRET'),
        'live_webhook_secret' => env('STRIPE_LIVE_WEBHOOK_SECRET'),
    ],

    // Extra Stripe accounts that event ticket sales can be paid into (for example a
    // fundraiser whose money goes to a different bank account). Chosen per event in
    // Ticket settings; "main" is always the account above. Keys stay in .env only.
    // Each account gets its own webhook address: /stripe/webhook/{account}.
    'stripe_accounts' => [
        'fundraiser' => [
            'label' => env('STRIPE_FUNDRAISER_LABEL', 'Fundraiser'),
            'test_secret' => env('STRIPE_FUNDRAISER_TEST_SECRET'),
            'test_webhook_secret' => env('STRIPE_FUNDRAISER_TEST_WEBHOOK_SECRET'),
            'live_secret' => env('STRIPE_FUNDRAISER_LIVE_SECRET'),
            'live_webhook_secret' => env('STRIPE_FUNDRAISER_LIVE_WEBHOOK_SECRET'),
        ],
    ],

    // Sandbox and Live credential pairs both live here side by side; which one is
    // actually used is decided at runtime by the "linkly_mode" Setting, resolved via
    // App\Services\LinklyConfigService — see that class rather than reading
    // config('services.linkly.*') directly anywhere in application code. Unlike Stripe,
    // these are the Cloud EFT Client username/password used only to *pair* a PIN pad —
    // the resulting pairing secret (one per mode) is stored as a Setting, not here.
    'linkly' => [
        'sandbox_username' => env('LINKLY_SANDBOX_USERNAME'),
        'sandbox_password' => env('LINKLY_SANDBOX_PASSWORD'),
        'live_username' => env('LINKLY_LIVE_USERNAME'),
        'live_password' => env('LINKLY_LIVE_PASSWORD'),
    ],

    // mx51 "Simple Cloud Integration" (SCI) — powers the CBA Smart Terminal payment option.
    // The Pairing API Key and Signing Secret Part A are the merchant-held half of every
    // signed SCI request; per mx51's own security requirement they must never be visible,
    // configurable, or editable anywhere in the POS UI, so — same as Linkly above — they
    // live only here, resolved via App\Services\CbaSciConfigService, never read directly
    // nor exposed through any admin form. The per-pairing Signing Secret Part B (returned
    // by mx51 for each individual terminal pairing) is the only piece that has to live in
    // the database, on eft_terminals.sci_signing_secret_part_b, encrypted at rest.
    'cba_sci' => [
        'test_pairing_api_key' => env('CBA_SCI_TEST_PAIRING_API_KEY'),
        'test_signing_secret_part_a' => env('CBA_SCI_TEST_SIGNING_SECRET_PART_A'),
        'live_pairing_api_key' => env('CBA_SCI_LIVE_PAIRING_API_KEY'),
        'live_signing_secret_part_a' => env('CBA_SCI_LIVE_SIGNING_SECRET_PART_A'),
    ],

    // Google reCAPTCHA v2 ("I'm not a robot") keys — get a pair from
    // https://www.google.com/recaptcha/admin for this site's domain(s). Whether the
    // widget actually shows up on login/registration/donation forms is a separate
    // Setting ("recaptcha_enabled", Admin > Settings > Security) so it can be added to
    // .env ahead of time and switched on only once verified — see App\Services\
    // RecaptchaService rather than reading config('services.recaptcha.*') directly.
    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
    ],

    // "Add to Apple Wallet" / "Add to Google Wallet" on event tickets (App\Services\
    // EventTicketWallet). Each button only shows once its keys are set here. Certificate and
    // key files live on the server outside git (e.g. storage/app/wallet/), never in the DB.
    'apple_wallet' => [
        'pass_type_id' => env('APPLE_WALLET_PASS_TYPE_ID'),        // pass.org.hasq.tickets
        'team_id' => env('APPLE_WALLET_TEAM_ID'),                  // 10-character Apple team id
        'certificate' => env('APPLE_WALLET_CERTIFICATE'),          // path to the pass .p12
        'certificate_password' => env('APPLE_WALLET_CERTIFICATE_PASSWORD', ''),
        'wwdr' => env('APPLE_WALLET_WWDR'),                        // path to Apple WWDR G4 .pem
    ],
    'google_wallet' => [
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        'service_account' => env('GOOGLE_WALLET_SERVICE_ACCOUNT'), // path to the service account .json
    ],

];
