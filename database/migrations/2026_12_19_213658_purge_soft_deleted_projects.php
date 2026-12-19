<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('projects')->whereNotNull('deleted_at')->delete();
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a pre-migration backup to recover deleted projects.');
    }
};
