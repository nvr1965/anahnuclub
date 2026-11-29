<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The club's authors post once or twice a week each, on days chosen afresh each week
 * (FeedPublisher::periodLimitToday). An author switched off (0 posts) stays off.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feed_channels')->where('daily_limit', '>', 0)
            ->update(['daily_min' => 1, 'daily_limit' => 2, 'every_days' => 7]);
    }

    public function down(): void {}
};
