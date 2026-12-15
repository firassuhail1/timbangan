<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('active_login_token', 64)->nullable();
            $table->timestamp('active_login_at')->nullable();
            $table->string('active_login_ip', 45)->nullable();
            $table->string('active_login_agent')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['active_login_token', 'active_login_at', 'active_login_ip', 'active_login_agent']);
        });
    }
};