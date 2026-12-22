<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The base of "متابعتي": where each logged meal came from (App\Enums\MealSource), a removed line
 * that can be brought back ("تراجع"), and values kept finely enough that the day shows the same
 * number as the meal's page (one decimal turned 545.45 into 545.5, then 546) and that an amount
 * can be changed later without drifting.
 */
return new class extends Migration
{
    private const VALUES = ['energy_kcal', 'protein_g', 'carbohydrate_g', 'fat_g'];

    public function up(): void
    {
        Schema::table('meal_logs', function (Blueprint $table) {
            $table->string('source', 16)->nullable()->after('food_request_id');
            $table->dateTime('deleted_at')->nullable();
            foreach (self::VALUES as $value) {
                $table->decimal($value, 10, 4)->nullable()->change();
            }
        });

        // What is already logged: the meal's place says the source. A deleted meal's stays unknown.
        $from = fn (bool $platform, ?string $kind) => DB::table('products')
            ->join('brands', 'brands.id', '=', 'products.brand_id')
            ->where('brands.is_platform', $platform)
            ->when($kind, fn ($q) => $q->where('brands.kind', $kind))
            ->select('products.id');

        DB::table('meal_logs')->whereIn('product_id', $from(true, null))->update(['source' => 'kitchen']);
        DB::table('meal_logs')->whereIn('product_id', $from(false, 'restaurant'))->update(['source' => 'restaurant']);
        DB::table('meal_logs')->whereIn('product_id', $from(false, 'brand'))->update(['source' => 'brand']);
    }

    public function down(): void
    {
        DB::table('meal_logs')->whereNotNull('deleted_at')->delete();

        Schema::table('meal_logs', function (Blueprint $table) {
            $table->dropColumn(['source', 'deleted_at']);
            $table->decimal('energy_kcal', 7, 1)->nullable()->change();
            foreach (array_slice(self::VALUES, 1) as $value) {
                $table->decimal($value, 6, 1)->nullable()->change();
            }
        });
    }
};
