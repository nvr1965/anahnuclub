<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Http\Controllers;

use App\Models\AutopostItem;
use App\Models\Post;
use App\Models\User;
use App\Support\NewsPost;
use App\Translation\LanguageGuesser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Posts from our other sites (nofinfo.com news), sent by their servers, not by a person.
 * POST /api/autopost with "Authorization: Bearer <AUTOPOST_TOKEN>", fields text and url.
 * The post comes from the member AUTOPOST_USER_EMAIL, in the group AUTOPOST_GROUP_ID if set,
 * and the link becomes a card: from card_title/card_description/card_image when the site sends
 * them (our own sites do, so the card never depends on reading the page), else from its Open Graph tags.
 * With services.autopost.digest on (the default) the news is not posted at once: it waits for the evening
 * digest (App\Support\NewsDigest), and the answer is 202 with "queued".
 */
class AutopostController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.autopost.token');
        abort_if($token === '' || ! hash_equals($token, (string) $request->bearerToken()), 403);

        $user = User::where('email', config('services.autopost.user'))->first();
        abort_unless($user, 503, 'AUTOPOST_USER_EMAIL is not a member');

        $data = $request->validate([
            'text' => ['required', 'string', 'max:5000'],
            'url' => ['required', 'url:http,https', 'max:2000'],
            'card_title' => ['nullable', 'string', 'max:500'],
            'card_description' => ['nullable', 'string', 'max:2000'],
            'card_image' => ['nullable', 'url:http,https', 'max:2000'],
        ]);

        // The same news sent twice (a retry after a timeout) stays one.
        $item = new AutopostItem([
            'text' => $data['text'],
            'url' => $data['url'],
            'card_title' => $data['card_title'] ?? null,
            'card_description' => $data['card_description'] ?? null,
            'card_image' => $data['card_image'] ?? null,
            'locale' => LanguageGuesser::guess($data['text']) ?? $user->locale,
        ]);
        // The site's round-ups link to its front page each time: one is told from another by its text.
        $roundup = $item->isRoundup();
        $item->url_hash = sha1($roundup ? $data['url']."\n".trim($data['text']) : $data['url']);
        $existing = $roundup ? null : Post::where('user_id', $user->id)->where('link_url', $data['url'])
            ->where('created_at', '>=', now()->subDays(3))->first();
        if ($existing) {
            return response()->json(['id' => $existing->id, 'url' => route('posts.show', $existing), 'duplicate' => true]);
        }
        if (config('services.autopost.digest')) {
            $queued = AutopostItem::where('url_hash', $item->url_hash)->where('created_at', '>=', now()->subDays(3))->first();
            if ($queued) {
                return response()->json(['id' => $queued->id, 'queued' => true, 'duplicate' => true]);
            }
            // Kept for the evening digest (NewsDigest): one post of the day's main news, not a post each.
            $item->save();

            return response()->json(['id' => $item->id, 'queued' => true], 202);
        }

        $post = NewsPost::publish($user, $data['text'], $data['url'], [
            'title' => $data['card_title'] ?? null,
            'description' => $data['card_description'] ?? null,
            'image' => $data['card_image'] ?? null,
        ], config('services.autopost.group') ?: null);

        return response()->json(['id' => $post->id, 'url' => route('posts.show', $post)], 201);
    }
}
