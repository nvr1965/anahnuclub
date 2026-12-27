<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Signing in by SMS through Firebase. The page asks Firebase to send the code and to check it, and gets
 * back an ID token: a JWT signed by Google that names the confirmed phone number. This class checks that
 * signature against Google's public certificates, so the server needs no Firebase secret, only the project ID.
 *
 * @see https://firebase.google.com/docs/auth/admin/verify-id-tokens#verify_id_tokens_using_a_third-party_jwt_library
 */
class FirebasePhone
{
    public const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    /** What the page needs to start Firebase, or null while the keys are not set (then the phone button is hidden). @return array{apiKey: string, authDomain: string, projectId: string}|null */
    public static function webConfig(): ?array
    {
        SocialLoginKeys::apply();
        $key = (string) config('services.firebase.api_key');
        $project = (string) config('services.firebase.project_id');

        return $key !== '' && $project !== ''
            ? ['apiKey' => $key, 'authDomain' => $project.'.firebaseapp.com', 'projectId' => $project]
            : null;
    }

    /**
     * The phone number (+972501234567) the token confirms.
     *
     * @throws RuntimeException when the token is not a valid, fresh token of this project with a phone number
     */
    public static function verify(string $token): string
    {
        $project = (string) config('services.firebase.project_id');
        if ($project === '') {
            throw new RuntimeException('Firebase project ID is not set.');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('Not a JWT.');
        }
        [$head64, $body64, $sig64] = $parts;
        $head = json_decode(self::decode($head64), true);
        $body = json_decode(self::decode($body64), true);
        if (! is_array($head) || ! is_array($body) || ($head['alg'] ?? null) !== 'RS256' || ! is_string($head['kid'] ?? null)) {
            throw new RuntimeException('Unexpected token header.');
        }

        $cert = self::certificates()[$head['kid']] ?? null;
        if (! $cert || openssl_verify("$head64.$body64", self::decode($sig64), $cert, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Bad signature.');
        }

        // A few minutes' leeway for a server clock that is off.
        $now = time();
        $leeway = 300;
        $checks = [
            'aud' => ($body['aud'] ?? null) === $project,
            'iss' => ($body['iss'] ?? null) === 'https://securetoken.google.com/'.$project,
            'exp' => is_int($body['exp'] ?? null) && $body['exp'] > $now - $leeway,
            'iat' => is_int($body['iat'] ?? null) && $body['iat'] <= $now + $leeway,
            // Signed in with the code just now, not a token kept from long ago.
            'auth_time' => is_int($body['auth_time'] ?? null) && $body['auth_time'] <= $now + $leeway && $body['auth_time'] > $now - 3600,
            'sub' => is_string($body['sub'] ?? null) && $body['sub'] !== '',
        ];
        if ($failed = array_keys(array_filter($checks, fn ($ok) => ! $ok))) {
            throw new RuntimeException('Token claims failed: '.implode(', ', $failed));
        }

        $phone = (string) ($body['phone_number'] ?? '');
        if (! preg_match('/^\+[1-9]\d{6,14}$/', $phone)) {
            throw new RuntimeException('No phone number in the token.');
        }

        return $phone;
    }

    /** Google's current certificates by key id; Google says in Cache-Control how long they stay. @return array<string, string> */
    private static function certificates(): array
    {
        $cached = Cache::get('firebase_phone_certs');
        if (is_array($cached) && $cached) {
            return $cached;
        }

        $response = Http::timeout(10)->get(self::CERTS_URL);
        $certs = $response->successful() ? $response->json() : null;
        if (! is_array($certs) || ! $certs) {
            throw new RuntimeException('Could not load Google certificates.');
        }
        preg_match('/max-age=(\d+)/', (string) $response->header('Cache-Control'), $m);
        Cache::put('firebase_phone_certs', $certs, max(60, min((int) ($m[1] ?? 3600), 86400)));

        return $certs;
    }

    private static function decode(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/').str_repeat('=', (4 - strlen($part) % 4) % 4));
    }
}
