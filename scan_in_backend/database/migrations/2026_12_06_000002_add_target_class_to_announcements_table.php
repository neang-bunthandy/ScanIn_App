<?php
// Adds target_class_id and target_generation columns to announcements table.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('target_class_id')
                ->nullable()
                ->after('target_year_level')
                ->constrained('classes')
                ->nullOnDelete();
            $table->string('target_generation', 100)
                ->nullable()
                ->after('target_class_id');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_class_id');
            $table->dropColumn('target_generation');
        });
    }
};
