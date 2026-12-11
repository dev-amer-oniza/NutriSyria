<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "وجباتي" (stage 4 of the meal calculator): a person's own meals, kept with their recipe, their
 * photo (private disk) and the values of one serving as last analysed, so the list, the free
 * preview and "أكلتها" need no new analysis. Free accounts keep 3, subscribers 50 (SavedMeals).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 80);
            // {from, lines: [{record_id, unit_id, amount, portion_id, after}], servings, weight_after}
            $table->json('recipe');
            // One serving as last analysed: nutrient code => amount, and its weight (null: per 100 g).
            $table->json('nutrients');
            $table->decimal('serving_grams', 8, 1)->nullable();
            $table->string('photo_path')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_meals');
    }
};
