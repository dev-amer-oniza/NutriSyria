<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a meal holds of App\Enums\Allergen, chosen on the meal itself by its restaurant or by whoever
 * approves it (the owner's decision), instead of on every food. Null is "nobody answered yet": the
 * site says so. An empty list is an answer: it holds none.
 *
 * foods.allergens and foods.allergens_checked stay as they are, no longer read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('allergens')->nullable()->after('eaten_with_bread');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('allergens');
        });
    }
};
