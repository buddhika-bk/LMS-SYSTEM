<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every level quiz has a 10-minute time limit (GameDefaults::QUIZ_TIME_LIMIT_SECONDS). The attempt keeps its own
 * deadline, so changing the limit later never shortens a quiz in progress, and records whether it was submitted
 * because the time ran out. Attempts opened before this migration get their deadline from started_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_attempts', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('started_at');
            $table->boolean('timed_out')->default(false)->after('submitted_at');
        });
    }

    public function down(): void
    {
        Schema::table('game_attempts', function (Blueprint $table) {
            $table->dropColumn(['expires_at', 'timed_out']);
        });
    }
};
