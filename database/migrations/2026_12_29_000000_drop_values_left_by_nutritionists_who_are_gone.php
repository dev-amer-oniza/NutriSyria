<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A nutritionist's template and values end with the link (PersonalCriteria::clearNutritionist).
 * Until now deleting their account deleted the link alone, and left the person on numbers no one
 * could change. ConsultationService::release ends the link from here on; this clears what is left.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['user_criteria', 'user_diet_templates'] as $table) {
            DB::table($table)->where('source', 'nutritionist')
                ->whereNotIn('user_id', DB::table('consultation_requests')->where('status', 'accepted')->select('user_id'))
                ->delete();
        }
    }

    public function down(): void
    {
        // The numbers belonged to a link that no longer exists: nothing to bring back.
    }
};
