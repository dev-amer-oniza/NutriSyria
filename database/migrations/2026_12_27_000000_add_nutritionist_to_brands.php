<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The nutritionist who approves a client's recipes, when it works with one (App\Services\Brands
 * \BrandNutritionist). Null: the reviewers approve, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->foreignId('nutritionist_id')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
        });

        // A recipe is now announced only when complete. One announced earlier without its cooked
        // weight could not be approved: unmarked, so it is announced once the weight is written.
        DB::table('product_recipes')->whereNull('weight_after_cooking_g')->update(['review_requested_at' => null]);
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nutritionist_id');
        });
    }
};
