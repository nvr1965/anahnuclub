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
 * The Haverim mode (App\Support\UiModes): which mode a member picked, and per group what they read last
 * and whether they muted it, for the unread counts in the Haverim list. Only new nullable columns:
 * nothing already stored changes, and down() takes them away again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('ui_mode', 20)->nullable();
        });
        Schema::table('group_user', function (Blueprint $table) {
            $table->timestamp('last_read_at')->nullable();
            $table->boolean('muted')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('group_user', function (Blueprint $table) {
            $table->dropColumn(['last_read_at', 'muted']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('ui_mode');
        });
    }
};
