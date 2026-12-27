<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * The Client ID and Client Secret for signing in with Google and Facebook, and the Firebase web keys for
 * signing in by SMS, entered on the admin overview.
 * They are stored encrypted with APP_KEY and take the place of the same values from .env;
 * a value removed there falls back to .env again.
 */
class SocialLoginKeys
{
    private const SETTING = 'social_login_keys';

    /** Config path => the .env name it comes from otherwise. */
    public const FIELDS = [
        'google' => ['services.google.client_id' => 'GOOGLE_CLIENT_ID', 'services.google.client_secret' => 'GOOGLE_CLIENT_SECRET'],
        'facebook' => ['services.facebook.client_id' => 'FACEBOOK_CLIENT_ID', 'services.facebook.client_secret' => 'FACEBOOK_CLIENT_SECRET'],
        'firebase' => ['services.firebase.api_key' => 'FIREBASE_API_KEY', 'services.firebase.project_id' => 'FIREBASE_PROJECT_ID'],
    ];

    /** The name of each value as the service's own pages call it. */
    private const LABELS = [
        'services.google.client_id' => 'Client ID', 'services.google.client_secret' => 'Client Secret',
        'services.facebook.client_id' => 'App ID', 'services.facebook.client_secret' => 'App Secret',
        'services.firebase.api_key' => 'API key', 'services.firebase.project_id' => 'Project ID',
    ];

    /** @return array<string, string> config path => value */
    public static function saved(): array
    {
        $raw = Setting::get(self::SETTING);
        if (! $raw) {
            return [];
        }
        try {
            return json_decode(Crypt::decryptString($raw), true) ?: [];
        } catch (Throwable) {
            // APP_KEY changed: the old values cannot be read and have to be entered again.
            return [];
        }
    }

    /** Puts the saved values into the config, so Socialite is built with them. */
    public static function apply(): void
    {
        // The values from .env, kept aside the first time, before any saved value is laid over them.
        if (! is_array($fromEnv = config('services.social_from_env'))) {
            $fromEnv = array_combine(self::paths(), array_map(fn ($path) => config($path), self::paths()));
            config(['services.social_from_env' => $fromEnv]);
        }
        $saved = self::saved();
        foreach ($fromEnv as $path => $value) {
            config([$path => $saved[$path] ?? $value]);
        }
    }

    /**
     * Saves the given values; an empty value removes the saved one.
     *
     * @param  array<string, string|null>  $values
     */
    public static function put(array $values): void
    {
        $saved = self::saved();
        foreach ($values as $path => $value) {
            if (in_array($path, self::paths(), true)) {
                $value = trim((string) $value);
                if ($value === '') {
                    unset($saved[$path]);
                } else {
                    $saved[$path] = $value;
                }
            }
        }
        Setting::put(self::SETTING, $saved ? Crypt::encryptString(json_encode($saved)) : null);
        self::apply();
    }

    /**
     * Each service with its fields for the admin page. A secret is never sent whole, only its last characters.
     *
     * For Firebase, "redirect" is the domain to add to its Authorized domains.
     *
     * @return list<array{id: string, redirect: string, fields: list<array{path: string, env: string, label: string, secret: bool, value: string, source: string|null}>}>
     */
    public static function describe(): array
    {
        self::apply();
        $saved = self::saved();

        return array_map(fn (string $id) => [
            'id' => $id,
            'redirect' => $id === 'firebase' ? (string) parse_url((string) config('app.url'), PHP_URL_HOST) : (string) config("services.$id.redirect"),
            'fields' => array_map(function (string $path, string $env) use ($saved) {
                $secret = str_ends_with($env, '_SECRET');
                $value = (string) config($path);

                return [
                    'path' => $path,
                    'env' => $env,
                    'label' => self::LABELS[$path] ?? $env,
                    'secret' => $secret,
                    'value' => $secret && $value !== '' ? '••••'.mb_substr($value, -4) : $value,
                    'source' => isset($saved[$path]) ? 'admin' : ($value !== '' ? 'env' : null),
                ];
            }, array_keys(self::FIELDS[$id]), self::FIELDS[$id]),
        ], array_keys(self::FIELDS));
    }

    /** @return list<string> every config path this page can set, or one service's */
    public static function paths(?string $id = null): array
    {
        return array_keys($id ? self::FIELDS[$id] : array_merge(...array_values(self::FIELDS)));
    }
}
