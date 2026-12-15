<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Report §9 / roadmap phase 8: every level records its curriculum version, textbook edition, chapter and
 * learning outcomes, and a second teacher or an administrator signs the mapping off before publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_levels', function (Blueprint $table) {
            $table->string('curriculum_version', 40)->nullable();
            $table->string('textbook_edition', 100)->nullable();
            $table->string('chapter', 180)->nullable();
            $table->json('learning_outcomes')->nullable();
            $table->string('mapping_status', 20)->default('draft');
            $table->foreignId('mapping_submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mapping_submitted_at')->nullable();
            $table->foreignId('mapping_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mapping_reviewed_at')->nullable();
            $table->text('mapping_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('game_levels', function (Blueprint $table) {
            $table->dropForeign(['mapping_submitted_by']);
            $table->dropForeign(['mapping_reviewed_by']);
            $table->dropColumn(['curriculum_version', 'textbook_edition', 'chapter', 'learning_outcomes', 'mapping_status',
                'mapping_submitted_by', 'mapping_submitted_at', 'mapping_reviewed_by', 'mapping_reviewed_at', 'mapping_notes']);
        });
    }
};
