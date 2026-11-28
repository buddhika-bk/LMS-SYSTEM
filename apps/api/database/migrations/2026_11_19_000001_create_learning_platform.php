<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('demo')->default(false);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('institution_id')->nullable()->constrained();
            $table->string('role', 24)->default('student');
            $table->string('locale', 5)->default('si');
            $table->string('status', 24)->default('active');
            $table->index(['institution_id', 'role']);
        });
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->string('name', 120);
            $table->unsignedTinyInteger('grade');
            $table->unique(['institution_id', 'name']);
        });
        Schema::create('class_members', function (Blueprint $table) {
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['class_id', 'user_id']);
            $table->index('user_id');
        });
        Schema::create('guardian_links', function (Blueprint $table) {
            $table->foreignId('guardian_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('verified_at');
            $table->timestamp('consented_at');
            $table->timestamp('revoked_at')->nullable();
            $table->primary(['guardian_id', 'student_id']);
        });
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->unsignedTinyInteger('grade')->default(6);
            $table->string('subject', 64)->default('mathematics');
            $table->string('language', 9)->default('si');
            $table->string('slug', 80);
            $table->string('title', 180);
            $table->string('subtitle', 180)->default('');
            $table->text('description');
            $table->string('chapter', 180);
            $table->unsignedSmallInteger('page')->default(1);
            $table->text('reading');
            $table->text('example');
            $table->unsignedSmallInteger('minutes')->default(10);
            $table->boolean('approved')->default(true);
            $table->unique(['institution_id', 'slug']);
        });
        Schema::create('textbooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->foreignId('topic_id')->nullable()->constrained();
            $table->string('title', 180);
            $table->string('edition', 100);
            $table->char('checksum', 64);
            $table->string('object_key')->nullable();
            $table->unsignedTinyInteger('grade')->default(6);
            $table->string('subject', 64)->default('mathematics');
            $table->string('language', 9)->default('si');
            $table->timestamp('rights_confirmed_at');
            $table->timestamp('approved_at')->nullable();
            $table->string('status', 24);
            $table->string('model_version')->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'checksum']);
        });
        Schema::create('textbook_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('textbook_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('page');
            $table->string('chapter', 180)->nullable();
            $table->text('text');
            $table->boolean('needs_review')->default(true);
            $table->unique(['textbook_id', 'page']);
        });
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('topic_id')->constrained();
            $table->foreignId('author_id')->constrained('users');
            $table->text('prompt');
            $table->string('type', 12);
            $table->json('options');
            $table->text('answer');
            $table->text('explanation')->nullable();
            $table->unsignedSmallInteger('marks');
            $table->string('status', 24)->default('draft');
            $table->json('provenance')->nullable();
            $table->index(['institution_id', 'status']);
        });
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('class_id')->constrained('classes');
            $table->foreignId('topic_id')->constrained();
            $table->foreignId('author_id')->constrained('users');
            $table->string('title', 180);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('draft');
            $table->date('due_date')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->index(['institution_id', 'class_id', 'status']);
        });
        Schema::create('assignment_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained();
            $table->json('snapshot');
            $table->unique(['assignment_id', 'question_id']);
        });
        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained();
            $table->foreignId('student_id')->constrained('users');
            $table->string('status', 24)->default('draft');
            $table->decimal('score', 8, 2)->nullable();
            $table->unsignedSmallInteger('total');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->text('feedback')->nullable();
            $table->unique(['assignment_id', 'student_id']);
            $table->index(['student_id', 'status']);
        });
        Schema::create('responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('assignment_questions');
            $table->text('answer')->nullable();
            $table->string('object_key')->nullable();
            $table->string('file_mime', 40)->nullable();
            $table->boolean('correct')->nullable();
            $table->text('feedback')->nullable();
            $table->unique(['attempt_id', 'question_id']);
        });
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('in_app')->default(true);
            $table->boolean('email')->default(false);
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->string('resource', 160);
            $table->timestamp('created_at');
            $table->index(['institution_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'notification_preferences', 'responses', 'attempts', 'assignment_questions',
            'assignments', 'questions', 'textbook_pages', 'textbooks', 'topics', 'guardian_links',
            'class_members', 'classes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['institution_id']);
            $table->dropIndex(['institution_id', 'role']);
            $table->dropColumn(['institution_id', 'role', 'locale', 'status']);
        });
        Schema::dropIfExists('institutions');
    }
};
