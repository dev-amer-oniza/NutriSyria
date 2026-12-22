<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The meal calculator and "وجباتي" were removed (the owner's decision), with their trials,
 * subscription and ingredient requests. Nothing reads these tables any more. The trials are only
 * counters, so they go; a table that still holds what people wrote or paid is left in place, so
 * nothing is lost by surprise.
 */
return new class extends Migration
{
    private const TABLES = ['saved_meals', 'calculator_subscriptions', 'ingredient_requests', 'site_settings'];

    public function up(): void
    {
        Schema::dropIfExists('calculator_trials');

        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && ! DB::table($table)->exists()) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        // Nothing to restore: the code that used these tables was removed.
    }
};
