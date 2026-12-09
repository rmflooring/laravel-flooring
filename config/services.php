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
	
    'quickbooks' => [
        'client_id'              => env('QBO_CLIENT_ID'),
        'client_secret'          => env('QBO_CLIENT_SECRET'),
        'redirect_uri'           => env('QBO_REDIRECT_URI'),
        'environment'            => env('QBO_ENVIRONMENT', 'sandbox'),
        'webhook_verifier_token' => env('QBO_WEBHOOK_VERIFIER_TOKEN'),
    ],

    // Web push for the mobile app (/m). Keys: php -r 'require "vendor/autoload.php"; print_r(Minishlink\WebPush\VAPID::createVapidKeys());'
    'webpush' => [
        'public_key'  => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject'     => env('VAPID_SUBJECT', 'mailto:noreply@rmflooring.ca'),
    ],

    'microsoft' => [
        'client_id'        => env('MICROSOFT_CLIENT_ID'),
        'client_secret'    => env('MICROSOFT_CLIENT_SECRET'),
        'tenant_id'        => env('MICROSOFT_TENANT_ID'),
        'mail_from_address'=> env('MAIL_GRAPH_FROM_ADDRESS', 'team@rmflooring.ca'),
    ],

    'shop' => [
        'url'             => env('SHOP_URL', ''),
        'cache_bust_key'  => env('SHOP_CACHE_BUST_KEY', ''),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
    ],

    // rmflooring.ca website: FM asks it to refund web orders (Stripe keys live on the website).
    'website' => [
        'url'     => env('WEBSITE_URL'),
        'api_key' => env('WEBSITE_API_KEY'),
    ],

    // Encryption key for cards held on sample checkouts (separate from APP_KEY).
    // Generate with: php artisan sample-cards:generate-key
    'card_vault' => [
        'key' => env('CARD_ENCRYPTION_KEY'),
    ],

];
