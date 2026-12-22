<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The meal calculator and "وجباتي" were removed for good, with everything they kept (the owner's
 * decision): the tables whatever they hold, the receipts, meal photos and payment QR on disk,
 * and the bell notices that opened their pages. What people logged as eaten stays on their days.
 */
return new class extends Migration
{
    private const TABLES = ['calculator_trials', 'saved_meals', 'calculator_subscriptions', 'ingredient_requests', 'site_settings'];

    /** Pages that no longer exist, as they appear in a notice's link. */
    private const PAGES = '~/calculator(?:[/?"]|$)|/calculator-subscriptions|/ingredient-requests~';

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        Storage::disk('local')->deleteDirectory('receipts');
        Storage::disk('local')->deleteDirectory('saved-meals');
        Storage::disk('public')->deleteDirectory('payment');

        DB::table('notifications')->select(['id', 'data'])->orderBy('id')->chunkById(500, function ($notices) {
            $dead = $notices->filter(fn ($n) => preg_match(self::PAGES, str_replace('\/', '/', (string) $n->data)) === 1);
            DB::table('notifications')->whereIn('id', $dead->pluck('id')->all())->delete();
        }, 'id');
    }

    public function down(): void
    {
        // Nothing to restore: the code that used these tables was removed.
    }
};
