<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('collaborations')->where('role', 'viewer')->update(['role' => 'reviewer']);
        DB::table('invitations')->where('role', 'viewer')->update(['role' => 'reviewer']);
    }

    public function down(): void
    {
        DB::table('collaborations')->where('role', 'reviewer')->update(['role' => 'viewer']);
        DB::table('invitations')->where('role', 'reviewer')->update(['role' => 'viewer']);
    }
};
