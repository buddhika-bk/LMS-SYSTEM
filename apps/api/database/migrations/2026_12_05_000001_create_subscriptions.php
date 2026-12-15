<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student subscriptions (see app/Domain/Subscriptions.php). Every student has one subscription row: a 14-day free
 * trial from sign-up, then paid periods. Families pay by bank transfer and submit the payment (reference and/or a
 * photo or PDF of the slip); a teacher of the student's class or an administrator approves it, which extends the
 * paid-until date by a month or a year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('plan', 16);                 // junior (Grade 6–8) or senior (Grade 9–11)
            $table->string('billing', 16)->nullable();  // monthly or annual, from the last approved payment
            $table->timestamp('trial_ends_at');
            $table->timestamp('paid_until')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->string('plan', 16);
            $table->string('billing', 16);
            $table->unsignedInteger('amount');          // Sri Lankan rupees
            $table->string('method', 24)->default('bank_transfer');
            $table->string('reference', 80)->nullable();
            $table->date('paid_on');
            $table->string('slip_key')->nullable();
            $table->string('slip_mime', 40)->nullable();
            $table->string('status', 16)->default('pending'); // pending, approved, rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 300)->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamps();
            $table->index(['institution_id', 'status']);
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
    }
};
