<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher question authoring by grade and textbook lesson.
 * - topics gain an English title and their place in the official textbook (chapter number, part).
 *   game_only chapter topics organise the game question bank without appearing as empty student lessons.
 * - questions gain English text alongside the Sinhala prompt, and a display format (mcq, true_false, numeric).
 *   Marking is unchanged: a choice answer is still the Sinhala option text, which the English option mirrors.
 * - game_level_topics links each level to the textbook chapter(s) it covers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->string('title_en', 180)->nullable();
            $table->unsignedTinyInteger('chapter_number')->nullable();
            $table->unsignedTinyInteger('textbook_part')->nullable();
            $table->boolean('game_only')->default(false);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->text('prompt_en')->nullable();
            $table->json('options_en')->nullable();
            $table->text('explanation_en')->nullable();
            $table->string('format', 16)->nullable();
        });

        Schema::table('game_levels', function (Blueprint $table) {
            $table->string('title_en', 160)->nullable();
        });

        Schema::create('game_level_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_id')->constrained('game_levels')->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained('topics');
            $table->unsignedTinyInteger('sequence')->default(1);
            $table->unique(['level_id', 'topic_id']);
            $table->index('topic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_level_topics');
        Schema::table('game_levels', fn (Blueprint $table) => $table->dropColumn('title_en'));
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn(['prompt_en', 'options_en', 'explanation_en', 'format']));
        Schema::table('topics', fn (Blueprint $table) => $table->dropColumn(['title_en', 'chapter_number', 'textbook_part', 'game_only']));
    }
};
