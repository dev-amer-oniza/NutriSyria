<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What one serving is (the owner's decision 6a): a plate, a box, a cup, a sandwich, a bag or a
 * piece (App\Enums\ServingUnit). Every recipe so far is a plate. A day's log keeps the unit it
 * was logged with, so "قطعتين" still reads right if the recipe changes later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_recipes', function (Blueprint $table) {
            $table->string('serving_unit', 16)->default('plate');
        });
        Schema::table('meal_logs', function (Blueprint $table) {
            $table->string('serving_unit', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('product_recipes', function (Blueprint $table) {
            $table->dropColumn('serving_unit');
        });
        Schema::table('meal_logs', function (Blueprint $table) {
            $table->dropColumn('serving_unit');
        });
    }
};
