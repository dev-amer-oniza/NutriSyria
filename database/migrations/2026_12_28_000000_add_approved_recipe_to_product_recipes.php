<?php

use App\Enums\NutritionApprovalStatus;
use App\Models\Product;
use App\Services\Nutrition\RecipeSnapshots;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The recipe as it was when its values were approved, so whoever approves sees what changed since
 * («زيت الزيتون من 30 غ لـ 60 غ»). The meals approved and not touched since get it here: the recipe
 * they have now is the one approved. One changed already has nothing to compare with until its next
 * approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_recipes', function (Blueprint $table) {
            $table->json('approved_recipe')->nullable()->after('contributions');
        });

        if (DB::table('product_recipes')->whereNotNull('nutrition_approved_at')->doesntExist()) {
            return;
        }
        NutritionApprovalStatus::withApprovalData(Product::query())->has('nutrientValues')->chunkById(100, function ($products): void {
            $approved = $products->filter(fn (Product $product) => NutritionApprovalStatus::of($product) === NutritionApprovalStatus::Approved);
            foreach (app(RecipeSnapshots::class)->of($approved) as $productId => $snapshot) {
                // Written beside the model: its own dates say whether it changed after the approval.
                DB::table('product_recipes')->where('product_id', $productId)->update(['approved_recipe' => json_encode($snapshot)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_recipes', function (Blueprint $table) {
            $table->dropColumn('approved_recipe');
        });
    }
};
