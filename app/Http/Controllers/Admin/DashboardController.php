<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Http\Controllers\Admin;

use App\Models\Comment;
use App\Models\ContentTranslation;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Support\MailHealth;
use App\Support\SocialLoginKeys;
use App\Translation\TranslatorChain;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends AdminController
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/index', [
            'stats' => [
                'users' => User::count(),
                'blocked' => User::where('blocked', true)->count(),
                'admins' => User::where('is_admin', true)->count(),
                'groups' => Group::count(),
                'posts' => Post::count(),
                'posts_week' => Post::where('created_at', '>=', now()->subWeek())->count(),
                'comments' => Comment::count(),
                'translations' => ContentTranslation::count(),
            ],
            // The services that are set up and on, in the order they are tried.
            'mail' => ['mailer' => config('mail.default'), 'problems' => MailHealth::problems()],
            // Signing in with Google and Facebook: the keys and the address to give each service.
            'social' => SocialLoginKeys::describe(),
            'translation_driver' => collect(app(TranslatorChain::class)->describe())->filter(fn ($t) => $t['on'] && $t['ready'])->pluck('label')->implode(' → ') ?: 'null',
        ]);
    }
}
