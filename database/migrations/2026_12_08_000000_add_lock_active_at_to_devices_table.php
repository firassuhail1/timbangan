<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            // Terakhir kali operator memakai device ini (bukan heartbeat perangkat)
            $table->timestamp('lock_active_at')->nullable()->after('last_online_at');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn('lock_active_at');
        });
    }
};