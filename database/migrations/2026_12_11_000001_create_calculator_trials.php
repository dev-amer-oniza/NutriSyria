<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The meal calculator's free trials (CalculatorTrials): one row a trial, counting its analyses
 * (the first, then up to config('site.calculator.edits_per_trial') edits).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calculator_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('analyses')->default(1);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calculator_trials');
    }
};
