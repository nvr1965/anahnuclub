<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Support;

use App\Models\AutopostItem;
use App\Models\LinkPreview;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The evening digest of our news site (nofinfo.com): the news it sent during the day goes out as one post,
 * "Главное за день", at services.autopost.digest_at by the club's clock, one post per language.
 * A list of headlines, each with its link; the card under the post is the first news (one with a picture
 * when there is one). When the site sent more than digest_size, the newest of them go in.
 */
class NewsDigest
{
    private const HEADINGS = [
        'ru' => 'Главное за день',
        'he' => 'עיקרי היום',
        'ar' => 'أهم أخبار اليوم',
        'en' => 'Today’s main news',
        'uk' => 'Головне за день',
    ];

    /** Posts today's digest once it is time and it is not out yet. @return list<Post> */
    public static function publishIfDue(?Carbon $at = null): array
    {
        $tz = config('feeds.timezone');
        $local = ($at ?? now())->copy()->tz($tz);
        [$h, $m] = array_map('intval', explode(':', (string) config('services.autopost.digest_at', '20:00')));
        $dueAt = $local->copy()->setTime($h, $m);
        if ($local->lt($dueAt) || AutopostItem::where('digested_at', '>=', $dueAt->copy()->utc())->exists()) {
            return [];
        }

        return self::publish();
    }

    /** Posts the news waiting now, one digest per language. @return list<Post> */
    public static function publish(): array
    {
        $user = User::where('email', config('services.autopost.user'))->first();
        if (! $user) {
            return [];
        }
        // What is older than a day and a half was missed by an earlier digest (the site was down): not "today's".
        AutopostItem::whereNull('digested_at')->where('created_at', '<', now()->subHours(36))->update(['digested_at' => now()]);
        $waiting = AutopostItem::whereNull('digested_at')->orderBy('id')->get();
        $posts = [];
        foreach ($waiting->groupBy(fn (AutopostItem $i) => $i->locale ?: $user->locale ?: 'ru') as $locale => $items) {
            $posts[] = self::post($user, (string) $locale, $items);
        }

        return $posts;
    }

    /** @param  Collection<int, AutopostItem>  $items */
    private static function post(User $user, string $locale, Collection $items): Post
    {
        $size = max(1, (int) config('services.autopost.digest_size', 10));
        $chosen = $items->sortByDesc('id')->take($size)->sortBy('id')->values();
        // The first one is the card under the post: one with a picture, when there is one.
        $main = $chosen->first(fn (AutopostItem $i) => $i->card_image) ?? $chosen->first();
        $chosen = collect([$main])->merge($chosen->reject(fn (AutopostItem $i) => $i->is($main)));

        foreach ($chosen as $item) {
            if ($item->card_title || $item->card_image) {
                LinkPreview::updateOrCreate(['url' => $item->url], [
                    'title' => $item->card_title,
                    'description' => $item->card_description,
                    'image' => $item->card_image,
                    'site_name' => parse_url($item->url, PHP_URL_HOST),
                ]);
            }
        }

        $date = now()->tz(config('feeds.timezone'))->locale($locale)->translatedFormat('j F');
        $lines = [(self::HEADINGS[$locale] ?? self::HEADINGS['en']).', '.$date];
        foreach ($chosen as $item) {
            $lines[] = '• '.$item->headline()."\n".$item->url;
        }
        $post = NewsPost::publish($user, implode("\n\n", $lines), $main->url, [], config('services.autopost.group') ?: null, $locale, null, false);

        AutopostItem::whereIn('id', $items->pluck('id'))->update(['digested_at' => now()]);
        AutopostItem::whereIn('id', $chosen->pluck('id'))->update(['post_id' => $post->id]);

        return $post;
    }
}
