<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lesson videos (an uploaded file or a YouTube link) and online class links for a grade or one class. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->unsignedTinyInteger('grade');
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users');
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('youtube_id', 20)->nullable(); // either a YouTube video or an uploaded file
            $table->string('object_key')->nullable();
            $table->string('file_mime', 60)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->dateTime('created_at');
            $table->index(['institution_id', 'grade']);
        });
        Schema::create('online_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->unsignedTinyInteger('grade');
            $table->foreignId('class_id')->nullable()->constrained('classes')->cascadeOnDelete(); // null: every class of the grade
            $table->foreignId('topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->foreignId('author_id')->constrained('users');
            $table->string('title', 180);
            $table->text('note')->nullable();
            $table->string('url', 500);
            $table->dateTime('starts_at'); // UTC
            $table->unsignedSmallInteger('minutes')->default(60);
            $table->dateTime('created_at');
            $table->index(['institution_id', 'grade', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_classes');
        Schema::dropIfExists('lesson_videos');
    }
};
