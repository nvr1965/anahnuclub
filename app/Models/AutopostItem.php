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
