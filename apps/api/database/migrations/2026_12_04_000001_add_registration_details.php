<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self-registration from the public home page: a student signs up together with a parent or guardian.
 * Parents are reached by phone (WhatsApp) as well as email; students may add their school. The class type a
 * family is interested in (group or individual) is kept on the student so the teacher can follow up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('school', 160)->nullable()->after('phone');
            $table->string('class_interest', 16)->nullable()->after('school');
            $table->string('relationship', 16)->nullable()->after('class_interest');
            $table->timestamp('registered_at')->nullable()->after('relationship');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'school', 'class_interest', 'relationship', 'registered_at']);
        });
    }
};
