<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Where contact form messages are copied to, besides the admin inbox; empty = inbox only.
    'contact' => [
        'email' => env('CONTACT_EMAIL', 'team@anahnu.club'),
    ],

    'translation' => [
        // Old single choice (null | claude | gemini | deepl ...); if set, that service is tried first. See config/translation.php.
        'driver' => env('TRANSLATION_DRIVER', 'null'),
        // Translate while the reader waits (slow); off = only show translations prepared in the background.
        'on_demand' => (bool) env('TRANSLATION_ON_DEMAND', false),
        // Characters the nightly translations:fill may send to the provider; 0 = no limit.
        // DeepL API Free allows 500,000 a month, so about 15000 a day keeps within it.
        'daily_chars' => (int) env('TRANSLATION_DAILY_CHARS', 0),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'translation_model' => env('ANTHROPIC_TRANSLATION_MODEL', 'claude-haiku-5-5'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'translation_model' => env('GEMINI_TRANSLATION_MODEL', 'gemini-flash-lite-latest'),
    ],

    'google_translate' => [
        'key' => env('GOOGLE_TRANSLATE_KEY'),
    ],

    'microsoft_translator' => [
        'key' => env('MICROSOFT_TRANSLATOR_KEY'),
        // The Azure region of the resource, e.g. westeurope; not needed for a "Global" resource.
        'region' => env('MICROSOFT_TRANSLATOR_REGION'),
    ],

    'libretranslate' => [
        'url' => env('LIBRETRANSLATE_URL'),
        'key' => env('LIBRETRANSLATE_KEY'),
    ],

    'mymemory' => [
        // An address raises the free amount from 5,000 to 50,000 characters a day.
        'email' => env('MYMEMORY_EMAIL'),
    ],

    'deepl' => [
        'key' => env('DEEPL_API_KEY'),
    ],

    // Signing in with other accounts (Laravel Socialite). A button shows only when its keys are set in .env.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('APP_URL').'/auth/google/callback',
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('APP_URL').'/auth/facebook/callback',
    ],

    // Signing in with a phone number and a code by SMS: Firebase sends and checks the code, the site checks
    // Google's signature on the answer (App\Support\FirebasePhone). Both values are public (they are in the page).
    'firebase' => [
        'api_key' => env('FIREBASE_API_KEY'),
        'project_id' => env('FIREBASE_PROJECT_ID'),
    ],

    // Video calls. STUN is free and enough for most networks; a TURN relay (Cloudflare, or any other such as metered.ca) helps the rest.
    // Reads a link's page when the site will not answer this server; empty turns it off.
    'link_preview' => [
        'fallback' => env('LINK_PREVIEW_FALLBACK', 'https://api.microlink.io/'),
    ],

    // Posts sent by our other sites (POST /api/autopost). An empty token turns it off.
    'autopost' => [
        'token' => env('AUTOPOST_TOKEN', ''),
        'user' => env('AUTOPOST_USER_EMAIL'),
        'group' => env('AUTOPOST_GROUP_ID'),
        // The news is not posted one by one: once a day, at this time by the club's clock (feeds.timezone),
        // one post "Главное за день" with up to digest_size headlines and links. AUTOPOST_DIGEST=false posts each at once.
        'digest' => (bool) env('AUTOPOST_DIGEST', true),
        'digest_at' => env('AUTOPOST_DIGEST_AT', '20:00'),
        'digest_size' => (int) env('AUTOPOST_DIGEST_SIZE', 10),
    ],

    'webrtc' => [
        'stun' => env('WEBRTC_STUN', 'stun:stun.l.google.com:19302,stun:stun1.l.google.com:19302'),
        'turn_urls' => env('TURN_URLS'),
        'turn_username' => env('TURN_USERNAME'),
        'turn_credential' => env('TURN_CREDENTIAL'),
        // Cloudflare Realtime TURN: the TURN Token ID and its API token. When set, they take the place of the TURN_* lines.
        'cloudflare_key_id' => env('CLOUDFLARE_TURN_KEY_ID'),
        'cloudflare_api_token' => env('CLOUDFLARE_TURN_API_TOKEN'),
    ],

];
