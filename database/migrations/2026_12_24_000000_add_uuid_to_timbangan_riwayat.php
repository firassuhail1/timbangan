<?php

use App\Models\Timbangan_riwayat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new Timbangan_riwayat)->getTable(), function (Blueprint $table) {
            $table->string('uuid', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table((new Timbangan_riwayat)->getTable(), function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};
