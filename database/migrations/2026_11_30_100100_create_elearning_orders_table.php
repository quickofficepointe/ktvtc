<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One purchase of an online course.
 *
 * status: pending      waiting for M-Pesa
 *         paid         M-Pesa says paid; waiting for the bank (IPN) to confirm before giving access
 *         confirmed    the bank confirmed it; portal access being set up (or retrying)
 *         active       account + enrolment done, login details sent
 *         failed       payment failed or was cancelled
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('elearning_orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique(); // shown to the buyer, e.g. EL-2611-4F7K
            $table->foreignId('elearning_course_id')->constrained('elearning_courses');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('phone', 20);
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pending');

            $table->foreignId('kcb_buni_transaction_id')->nullable(); // the paid prompt
            $table->string('mpesa_receipt_number')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('confirmed_by')->nullable(); // 'ipn' or the admin who verified it by hand
            $table->timestamp('confirmed_at')->nullable();

            $table->unsignedBigInteger('moodle_user_id')->nullable();
            $table->string('moodle_username')->nullable();
            $table->boolean('moodle_account_created')->default(false); // false = they already had an account
            // First password of a new account, encrypted, kept only until the login details are sent
            $table->text('initial_password_encrypted')->nullable();
            $table->timestamp('login_sent_at')->nullable();
            $table->timestamp('access_until')->nullable();
            $table->timestamp('activated_at')->nullable();

            $table->unsignedSmallInteger('provision_attempts')->default(0);
            $table->text('provision_error')->nullable();
            $table->timestamp('unconfirmed_alert_sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
            $table->index('email');
            $table->index('mpesa_receipt_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('elearning_orders');
    }
};
