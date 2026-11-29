<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The news our other sites (nofinfo.com) send: kept for the day, then posted together as one
 * evening digest ("Главное за день"), not one post each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('autopost_items', function (Blueprint $table) {
            $table->id();
            $table->text('text');
            $table->string('url', 2000);
            $table->string('url_hash', 40)->index();
            $table->string('card_title', 500)->nullable();
            $table->string('card_description', 2000)->nullable();
            $table->string('card_image', 2000)->nullable();
            $table->string('locale', 8)->nullable();
            // The digest post it went out in; digested_at is set also for the news left out of a full digest.
            $table->foreignId('post_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('digested_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('autopost_items');
    }
};
