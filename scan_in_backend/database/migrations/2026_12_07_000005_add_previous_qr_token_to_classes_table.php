<?php
// Adds previous_qr_token and qr_rotated_at to classes for 10-second rotation grace window.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('previous_qr_token')->nullable()->after('qr_token');
            $table->timestamp('qr_rotated_at')->nullable()->after('previous_qr_token');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn(['previous_qr_token', 'qr_rotated_at']);
        });
    }
};
