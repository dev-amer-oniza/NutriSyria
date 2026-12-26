<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A preparation may be made of the brand's own products too (صوص الكرانولا = كرانولا بالجوز + لبن;
 * the owner's request): a line names either a food record or one of its brand's products, which the
 * analysis opens into its own recipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('preparation_ingredients', function (Blueprint $table) {
            $table->foreignId('food_source_record_id')->nullable()->change();
            // A product in a preparation is not deleted: its page says which (Product::deletionBlocker),
            // and the database refuses as a last guard.
            $table->foreignId('product_id')->nullable()->after('food_source_record_id')
                ->constrained('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('preparation_ingredients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
    }
};
