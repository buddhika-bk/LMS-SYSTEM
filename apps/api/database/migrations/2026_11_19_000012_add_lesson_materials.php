<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('textbooks', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0);
        });
        Schema::create('lesson_worksheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('class_id')->constrained('classes');
            $table->foreignId('topic_id')->constrained();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->string('title', 180);
            $table->string('kind', 16);
            $table->text('instructions')->nullable();
            $table->string('object_key');
            $table->timestamp('created_at');
            $table->index(['institution_id', 'topic_id', 'class_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_worksheets');
        Schema::table('textbooks', function (Blueprint $table) {
            $table->dropColumn('revision');
        });
    }
};
