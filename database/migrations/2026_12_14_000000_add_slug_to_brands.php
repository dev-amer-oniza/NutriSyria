<?php

use App\Support\Site\RestaurantSlug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A restaurant's English name in its page's address (/restaurants/grala-homemade). Brands with a
 * Latin name get one from it now; the others wait for the admin to choose one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->string('slug', RestaurantSlug::MAX)->nullable()->unique()->after('name');
        });

        DB::table('brands')->where('is_platform', false)->orderBy('id')->get(['id', 'name'])
            ->each(function (object $brand) {
                $slug = RestaurantSlug::suggest((string) $brand->name, (int) $brand->id);
                if ($slug !== null) {
                    DB::table('brands')->where('id', $brand->id)->update(['slug' => $slug]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
