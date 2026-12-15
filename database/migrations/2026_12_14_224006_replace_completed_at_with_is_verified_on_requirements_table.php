<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('requirements', function (Blueprint $table) {
            $table->boolean('is_verified')->default(false);
        });

        DB::table('requirements')
            ->whereColumn('completed_at', '>', 'activity_at')
            ->update(['is_verified' => true]);

        Schema::table('requirements', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('requirements', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable();
        });

        // Use the rollback time for existing sign-offs.
        DB::table('requirements')->where('is_verified', true)->update(['completed_at' => now()]);

        Schema::table('requirements', function (Blueprint $table) {
            $table->dropColumn('is_verified');
        });
    }
};
