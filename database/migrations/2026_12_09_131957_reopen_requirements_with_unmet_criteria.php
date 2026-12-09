<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Reopen completed requirements that have at least one unmet acceptance criterion.
        DB::table('requirements')
            ->whereNull('requirements.deleted_at')
            ->whereNotNull('requirements.completed_at')
            ->whereColumn('requirements.completed_at', '>', 'requirements.activity_at')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('criteria')
                    ->whereColumn('criteria.requirement_id', 'requirements.id')
                    ->whereNull('criteria.deleted_at')
                    ->where('criteria.is_complete', false);
            })
            ->update(['completed_at' => null]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Completion cannot be restored without re-verifying the work.
    }
};
