<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tutes students answer on screen: bilingual multiple-choice and short questions per exercise, each student's marked
 * answers, and separate Sinhala and English titles, instructions and PDFs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_worksheets', function (Blueprint $table) {
            $table->string('title_en', 180)->nullable();
            $table->text('instructions_en')->nullable();
            $table->string('object_key_en')->nullable();
            $table->string('import_key', 100)->nullable();
        });
        Schema::table('tute_exercise_submissions', function (Blueprint $table) {
            $table->unsignedSmallInteger('score')->nullable();
            $table->unsignedSmallInteger('total')->nullable();
        });
        Schema::create('tute_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worksheet_id')->constrained('lesson_worksheets')->cascadeOnDelete();
            $table->unsignedSmallInteger('exercise_number');
            $table->unsignedSmallInteger('position');
            $table->string('type', 10); // choice, number or text
            $table->text('prompt');
            $table->text('prompt_en');
            $table->text('options')->nullable();
            $table->text('options_en')->nullable();
            $table->string('answer', 120); // choice: index of the correct option
            $table->text('explanation')->nullable();
            $table->text('explanation_en')->nullable();
            $table->text('figure')->nullable(); // SVG
            $table->unique(['worksheet_id', 'exercise_number', 'position']);
        });
        Schema::create('tute_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained('tute_questions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('answer', 120);
            $table->boolean('correct');
            $table->dateTime('created_at');
            $table->unique(['question_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tute_answers');
        Schema::dropIfExists('tute_questions');
        Schema::table('tute_exercise_submissions', fn (Blueprint $table) => $table->dropColumn(['score', 'total']));
        Schema::table('lesson_worksheets', fn (Blueprint $table) => $table->dropColumn(['title_en', 'instructions_en', 'object_key_en', 'import_key']));
    }
};
