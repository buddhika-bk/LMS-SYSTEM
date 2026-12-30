<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lesson hub: tutes are shared by grade (not only by class), lesson assignments with a guide PDF and student
 * submissions, and a record of lesson practice answers for progress analytics.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_worksheets', function (Blueprint $table) {
            $table->unsignedTinyInteger('grade')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::table('lesson_worksheets', fn (Blueprint $table) => $table->unsignedBigInteger('class_id')->nullable()->change());
        DB::table('lesson_worksheets')->orderBy('id')->each(fn ($row) => DB::table('lesson_worksheets')->where('id', $row->id)
            ->update(['grade' => DB::table('classes')->where('id', $row->class_id)->value('grade')]));

        Schema::create('lesson_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->unsignedTinyInteger('grade');
            $table->foreignId('topic_id')->constrained();
            $table->foreignId('author_id')->constrained('users');
            $table->string('title', 180);
            $table->text('details')->nullable();
            $table->unsignedSmallInteger('total_marks')->nullable();
            $table->date('due_date');
            $table->string('guide_key')->nullable();
            $table->string('guide_name', 180)->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'grade', 'topic_id']);
        });

        Schema::create('lesson_assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('lesson_assignments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users');
            $table->text('note')->nullable();
            $table->string('object_key')->nullable();
            $table->string('file_name', 180)->nullable();
            $table->string('file_mime', 80)->nullable();
            $table->timestamp('submitted_at');
            $table->decimal('score', 6, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->unique(['assignment_id', 'student_id']);
        });

        Schema::create('practice_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained();
            $table->text('answer');
            $table->boolean('correct');
            $table->timestamp('created_at');
            $table->index(['student_id', 'topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practice_answers');
        Schema::dropIfExists('lesson_assignment_submissions');
        Schema::dropIfExists('lesson_assignments');
        DB::table('lesson_worksheets')->whereNull('class_id')->delete();
        Schema::table('lesson_worksheets', fn (Blueprint $table) => $table->dropColumn(['grade', 'updated_at']));
    }
};
