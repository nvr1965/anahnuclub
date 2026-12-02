<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

use App\Support\NewsDigest;
use Illuminate\Database\Migrations\Migration;

/**
 * The digest of 2 December said "Главное за день" above nofinfo's own "Главное за ночь": a digest that holds
 * only the site's round-ups gets the round-up's own text (NewsDigest::repairRoundupDigests).
 */
return new class extends Migration
{
    public function up(): void
    {
        NewsDigest::repairRoundupDigests();
    }

    public function down(): void {}
};
