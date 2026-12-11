<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "ما لقيت المكوّن؟" in the meal calculator: an ingredient someone could not find, with what
 * they know of it. The admin adds the food and links the request to its record; everyone who
 * asked for it hears in the site bell. Apart from "أكلات مطلوبة" (whole dishes for "يومي").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredient_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            // The name with Arabic spelling variants folded (ArabicNormalizer): requests for one ingredient meet here.
            $table->string('name_key', 120)->index();
            $table->string('details', 500)->nullable();
            $table->string('status', 16)->index();
            $table->foreignId('food_source_record_id')->nullable()->constrained('food_source_records')->nullOnDelete();
            $table->string('admin_note', 300)->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_requests');
    }
};
