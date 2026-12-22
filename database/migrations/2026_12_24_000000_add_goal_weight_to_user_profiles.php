<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The weight a person is heading for, and where they started from: optional, for "وزنك" on the day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->decimal('goal_weight_kg', 5, 1)->nullable();
            $table->decimal('goal_start_kg', 5, 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', fn (Blueprint $table) => $table->dropColumn(['goal_weight_kg', 'goal_start_kg']));
    }
};
