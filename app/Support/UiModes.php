<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Support;

use Illuminate\Http\Request;

/**
 * How the site is laid out for a member. Classic: the feed, groups and messages in sections of their own.
 * Haverim: groups (by subscription) and private chats in one list, newest first, the open one beside it.
 * The data is the same in both; only the pages differ. Guests always get Classic.
 */
class UiModes
{
    public const ALL = ['classic', 'haverim'];

    public const DEFAULT = 'classic';

    public const COOKIE = 'ui_mode';

    public static function current(?Request $request = null): string
    {
        $request ??= request();
        $user = $request->user();
        if (! $user) {
            return self::DEFAULT;
        }

        return in_array($user->ui_mode, self::ALL, true) ? $user->ui_mode : self::DEFAULT;
    }
}
