<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use App\Notifications\NewMember;
use App\Support\BannedEmails;
use App\Support\FirebasePhone;
use App\Support\SiteMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Signing in (and up) with a phone number and a code by SMS. Firebase sends and checks the code on the
 * page; the page then sends here Firebase's signed token, which names the confirmed number. A number
 * the site knows signs that member in; a new one is asked for a name and the rules, and gets an account
 * with no email and no password.
 */
class PhoneLoginController extends Controller
{
    /** How long a confirmed new number waits for its name before the code has to be asked again. */
    private const PENDING_MINUTES = 30;

    public function create(): Response
    {
        abort_unless(FirebasePhone::webConfig(), 404);

        return Inertia::render('auth/phone', ['firebase' => FirebasePhone::webConfig()])
            ->withViewData(['meta' => SiteMeta::page(__('Log in with your phone number'))]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(FirebasePhone::webConfig(), 404);
        $request->validate(['token' => ['required', 'string', 'max:4096']]);

        try {
            $phone = FirebasePhone::verify($request->string('token'));
        } catch (RuntimeException $e) {
            report($e);
            LoginLog::record($request, null, 'phone', false);

            throw ValidationException::withMessages(['code' => __('Could not confirm the number. Please ask for a new code.')]);
        }

        if (BannedEmails::has($phone)) {
            return $this->fail($request, $phone);
        }

        $user = User::where('phone', $phone)->first();
        if (! $user) {
            $request->session()->put('phone_signup', ['phone' => $phone, 'at' => now()->timestamp]);

            return to_route('phone.finish');
        }
        if ($user->blocked) {
            return $this->fail($request, $phone, $user);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** The name and the rules, for a number new to the site. */
    public function finish(Request $request): Response|RedirectResponse
    {
        $phone = $this->pending($request);
        if (! $phone) {
            return to_route('phone.login');
        }

        return Inertia::render('auth/phone-finish', ['phone' => $phone])
            ->withViewData(['meta' => SiteMeta::page(__('Create an account'))]);
    }

    public function register(Request $request): RedirectResponse
    {
        $phone = $this->pending($request);
        if (! $phone) {
            return to_route('phone.login')->withErrors(['code' => __('The code has expired. Please ask for a new one.')]);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'terms' => ['accepted'],
        ], ['terms.accepted' => __('Please confirm that you are 16 or older and accept the terms of use and the community rules.')]);

        // Two tabs, or a second try after the account was already made: sign that one in.
        $user = User::where('phone', $phone)->first();
        if (! $user) {
            $user = User::create([
                'name' => $request->string('name')->trim()->toString(),
                'password' => Hash::make(Str::random(40)),
                'locale' => app()->getLocale(),
            ]);
            // Not mass assignable: only this controller sets a confirmed number.
            $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();
            NewMember::send($user, 'phone');
        }
        $request->session()->forget('phone_signup');

        if ($user->blocked) {
            return $this->fail($request, $phone, $user);
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** The number confirmed on this browser in the last half hour, still without an account. */
    private function pending(Request $request): ?string
    {
        $pending = $request->session()->get('phone_signup');

        return is_array($pending) && ($pending['at'] ?? 0) > now()->subMinutes(self::PENDING_MINUTES)->timestamp
            ? $pending['phone']
            : null;
    }

    private function fail(Request $request, string $phone, ?User $user = null): RedirectResponse
    {
        LoginLog::record($request, $user, 'phone', false, $phone);

        return to_route('phone.login')->withErrors(['code' => __('auth.failed')]);
    }
}
