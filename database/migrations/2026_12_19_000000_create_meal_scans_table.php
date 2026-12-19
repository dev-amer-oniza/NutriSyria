<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "صوّر واكتب شو أكلت": what was asked and what came back, to measure where the model is wrong
 * (the plan's log). The photo itself is never kept, only whether there was one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('description', 500)->nullable();
            $table->boolean('has_photo')->default(false);
            $table->string('model', 80);
            $table->string('dish', 120)->nullable();
            $table->json('lines');
            $table->json('missing');
            $table->dateTime('created_at');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_scans');
    }
};
