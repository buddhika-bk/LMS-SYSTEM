<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Math tutor answers in teacher-style steps (intro, steps [{title, work, note}], check, try-this), and questions
 * with uploaded images or PDFs (stored on the private disk; the text the system read from them is kept too).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_messages', function (Blueprint $table) {
            $table->text('intro')->nullable()->after('content');
            $table->json('steps')->nullable()->after('intro');
            $table->text('check_text')->nullable()->after('steps');
            $table->text('try_this')->nullable()->after('check_text');
            $table->json('attachments')->nullable()->after('try_this');
            $table->text('attachment_text')->nullable()->after('attachments');
        });
    }

    public function down(): void
    {
        Schema::table('tutor_messages', function (Blueprint $table) {
            $table->dropColumn(['intro', 'steps', 'check_text', 'try_this', 'attachments', 'attachment_text']);
        });
    }
};
