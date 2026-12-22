<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a person needed a day, kept from the day it changed (App\Services\Daily\NeedsBook), so a new
 * weight or goal never rewrites the days before it. A row holds until the next one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_needs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // The person's own calendar day (config site.daily.timezone).
            $table->date('since');
            $table->decimal('energy_kcal', 9, 4);
            $table->decimal('protein_g', 8, 4);
            $table->decimal('carbohydrate_g', 8, 4);
            $table->decimal('fat_g', 8, 4);

            $table->unique(['user_id', 'since']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_needs');
    }
};
