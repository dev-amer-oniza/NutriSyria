<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opening days and times a page can reason about (the owner's decision a): with them the
 * restaurant's page says "مفتوح الآن" or "مغلق الآن". The free-text opening_hours stays as a note.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->json('open_days')->nullable();
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn(['open_days', 'opens_at', 'closes_at']);
        });
    }
};
