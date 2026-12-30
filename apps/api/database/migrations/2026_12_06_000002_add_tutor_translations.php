<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Math tutor: saved Sinhala / English translations of an answer, so translating twice costs nothing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_messages', fn (Blueprint $table) => $table->json('translations')->nullable()->after('follow_ups'));
    }

    public function down(): void
    {
        Schema::table('tutor_messages', fn (Blueprint $table) => $table->dropColumn('translations'));
    }
};
