<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Math tutor lesson focus: a conversation remembers the lesson (textbook chapter) the student chose, and each
 * answer keeps its short final answer so the app can show it clearly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_conversations', fn (Blueprint $table) => $table->unsignedSmallInteger('chapter_number')->nullable()->after('topic_id'));
        Schema::table('tutor_messages', fn (Blueprint $table) => $table->text('final_answer')->nullable()->after('content'));
    }

    public function down(): void
    {
        Schema::table('tutor_messages', fn (Blueprint $table) => $table->dropColumn('final_answer'));
        Schema::table('tutor_conversations', fn (Blueprint $table) => $table->dropColumn('chapter_number'));
    }
};
