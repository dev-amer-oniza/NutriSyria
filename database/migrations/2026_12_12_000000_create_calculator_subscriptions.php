<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The meal calculator's subscription (stage 3): a person pays on Sham Cash, uploads the receipt,
 * and the admin activates 30 days from that moment (CalculatorSubscriptions). One row a receipt:
 * waiting, active (with its period) or rejected (with the reason). The receipt file is private
 * (the local disk) and dropped a year after the answer.
 *
 * site_settings: values the admin changes in the panel, for now the payment QR and account ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calculator_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16);
            $table->string('receipt_path')->nullable();
            $table->string('receipt_mime', 64)->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->dateTime('reminded_soon_at')->nullable();
            $table->dateTime('reminded_end_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['user_id', 'status', 'ends_at']);
            $table->index(['status', 'reviewed_at']);
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('calculator_subscriptions');
    }
};
