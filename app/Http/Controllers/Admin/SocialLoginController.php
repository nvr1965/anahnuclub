<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Http\Controllers\Admin;

use App\Support\SocialLoginKeys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The keys for signing in with Google and Facebook, entered here instead of in .env; an empty value goes back to .env. */
class SocialLoginController extends AdminController
{
    public function update(Request $request, string $provider): RedirectResponse
    {
        abort_unless(isset(SocialLoginKeys::FIELDS[$provider]), 404);
        $values = $request->validate(['values' => ['present', 'array'], 'values.*' => ['nullable', 'string', 'max:500']])['values'];

        SocialLoginKeys::put(array_intersect_key($values, array_flip(SocialLoginKeys::paths($provider))));

        return back();
    }
}
