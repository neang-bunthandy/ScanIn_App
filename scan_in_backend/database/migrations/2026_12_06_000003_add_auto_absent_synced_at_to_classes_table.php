<?php
// Adds auto_absent_synced_at timestamp to classes so each expired session syncs once.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->timestamp('auto_absent_synced_at')
                ->nullable()
                ->after('is_qr_active');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('auto_absent_synced_at');
        });
    }
};
