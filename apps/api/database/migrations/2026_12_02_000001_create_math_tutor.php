<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Math tutor: the syllabus knowledge base (every textbook page and chapter for Grades 6–11, imported with
 * `php artisan tutor:import-syllabus`) and saved tutor conversations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('syllabus_chapters', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('grade');
            $table->unsignedSmallInteger('number');
            $table->string('title_en', 180);
            $table->text('objectives')->nullable();
            $table->string('part', 20);
            $table->unsignedSmallInteger('first_page');
            $table->unsignedSmallInteger('last_page');
            $table->unique(['grade', 'number']);
        });

        Schema::create('syllabus_pages', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('grade');
            $table->string('part', 20);
            $table->unsignedSmallInteger('page');
            $table->unsignedSmallInteger('chapter_number')->nullable();
            $table->text('text');
            $table->text('search_text');
            $table->index(['grade', 'chapter_number']);
        });

        Schema::create('tutor_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('grade');
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 160);
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('tutor_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('tutor_conversations')->cascadeOnDelete();
            $table->string('role', 12);
            $table->text('content');
            $table->string('language', 10);
            $table->string('mode', 12)->nullable();
            $table->json('sources')->nullable();
            $table->json('follow_ups')->nullable();
            $table->timestamp('created_at');
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tutor_messages');
        Schema::dropIfExists('tutor_conversations');
        Schema::dropIfExists('syllabus_pages');
        Schema::dropIfExists('syllabus_chapters');
    }
};
