<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/** A news item one of our other sites sent (POST /api/autopost), waiting for the evening digest. */
class AutopostItem extends Model
{
    use Prunable;

    protected $fillable = ['text', 'url', 'url_hash', 'card_title', 'card_description', 'card_image', 'locale', 'post_id', 'digested_at'];

    protected $casts = ['digested_at' => 'datetime'];

    /** Kept a week, so the same news sent again is still known; the digest post itself stays. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subWeek());
    }

    /**
     * The site's own round-up ("Главное за ночь • NofInfo"), not one news item: it links to the site's front page,
     * not to an article, or its headline says it is a round-up. It never goes into our digest as a line of its
     * own, under a heading that would contradict it ("за день" above "за ночь").
     */
    public function isRoundup(): bool
    {
        $path = trim((string) parse_url($this->url, PHP_URL_PATH), '/');
        parse_str((string) parse_url($this->url, PHP_URL_QUERY), $query);
        if ($path === '' && ! isset($query['id']) && ! isset($query['p'])) {
            return true;
        }

        return (bool) preg_match(self::ROUNDUP, $this->headline());
    }

    /** Headlines of a round-up in the site's languages: "Главное за ночь", "Итоги дня", "עיקרי היום"… */
    public const ROUNDUP = '/^\s*(главное\s+за|итоги\s+(дня|ночи|недели)|дайджест|головне\s+за|עיקרי\s+(היום|הלילה)|סיכום\s+(היום|הלילה)|أهم\s+(أخبار|ما)|main\s+news|today[’\']s\s+main|digest)/iu';

    /** The headline of the item: the card's title, or the first line of the text. */
    public function headline(): string
    {
        $title = trim((string) $this->card_title);
        if ($title === '') {
            $title = trim((string) strtok(trim($this->text), "\n"));
        }

        return mb_strlen($title) > 200 ? rtrim(mb_substr($title, 0, 199), ' ,.;:—-').'…' : $title;
    }
}
