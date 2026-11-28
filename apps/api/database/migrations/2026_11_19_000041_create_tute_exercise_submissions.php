<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tute_exercise_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worksheet_id')->constrained('lesson_worksheets');
            $table->foreignId('student_id')->constrained('users');
            $table->unsignedTinyInteger('exercise_number');
            $table->text('answer')->nullable();
            $table->string('object_key')->nullable();
            $table->string('file_name', 165)->nullable();
            $table->string('file_mime', 80)->nullable();
            $table->timestamps();
            $table->unique(['worksheet_id', 'student_id', 'exercise_number'], 'tute_submission_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tute_exercise_submissions');
    }
};
