<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The official syllabus and textbook names are longer than the original columns ("NIE Grade 6 Mathematics syllabus
 * (2015 revision)" is 48 characters). MySQL rejects them; SQLite never enforces string lengths, so it needs no change
 * (and changing a column there would rebuild tables that others refer to).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }
        Schema::table('topics', fn (Blueprint $table) => $table->string('curriculum_version', 100)->nullable()->change());
        Schema::table('game_worlds', fn (Blueprint $table) => $table->string('curriculum_version', 100)->nullable()->change());
        Schema::table('game_levels', function (Blueprint $table) {
            $table->string('curriculum_version', 100)->nullable()->change();
            $table->string('textbook_edition', 200)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Kept wide: narrowing the columns again would fail on, or cut off, the names already stored.
    }
};
