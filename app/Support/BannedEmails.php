<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The black list of email addresses and phone numbers: deleted spammers cannot sign up again with the
 * same address or number. A number is kept in the same column, as +972501234567.
 */
class BannedEmails
{
    public static function add(User $user): void
    {
        foreach (array_filter([Str::lower(trim((string) $user->email)), (string) $user->phone]) as $value) {
            DB::table('banned_emails')->updateOrInsert(
                ['email' => $value],
                ['name' => $user->name, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public static function has(string $email): bool
    {
        return DB::table('banned_emails')->where('email', Str::lower(trim($email)))->exists();
    }

    /** Validation rule for the email field of signing up and of the profile. */
    public static function rule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && self::has($value)) {
                $fail(__('This email address cannot be used on the site.'));
            }
        };
    }
}
