<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direct_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('sender_id')->constrained('users');
            $table->foreignId('recipient_id')->constrained('users');
            $table->text('body')->nullable();
            $table->string('object_key')->nullable();
            $table->string('file_name', 165)->nullable();
            $table->string('file_mime', 80)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('read_at')->nullable();
            $table->index(['institution_id', 'sender_id', 'recipient_id', 'id'], 'direct_messages_thread');
            $table->index(['institution_id', 'recipient_id', 'sender_id', 'read_at'], 'direct_messages_unread');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direct_messages');
    }
};
