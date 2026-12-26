<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A product may be made of its brand's other products (بارفيه = كرانولا بالجوز + لبن; the owner's
 * request): a line names a food record, a preparation, or one of its brand's products, which the
 * analysis opens into its own recipe. Named after what it is, not "product_id": that is whose recipe
 * the line is in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_recipe_ingredients', function (Blueprint $table) {
            // A product in another's recipe is not deleted: its page says which
            // (Product::deletionBlocker), and the database refuses as a last guard.
            $table->foreignId('ingredient_product_id')->nullable()->after('preparation_id')
                ->constrained('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_recipe_ingredients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ingredient_product_id');
        });
    }
};
