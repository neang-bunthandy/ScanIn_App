<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'shift')) {
                $table->string('shift', 32)->nullable()->after('year_level');
                $table->index(['role', 'department', 'year_level', 'shift'], 'idx_users_shift_match');
            }
        });

        Schema::table('classes', function (Blueprint $table) {
            if (!Schema::hasColumn('classes', 'shift')) {
                $table->string('shift', 32)->nullable()->after('year_level');
                $table->index('shift', 'idx_classes_shift');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'shift')) {
                $table->dropIndex('idx_users_shift_match');
                $table->dropColumn('shift');
            }
        });

        Schema::table('classes', function (Blueprint $table) {
            if (Schema::hasColumn('classes', 'shift')) {
                $table->dropIndex('idx_classes_shift');
                $table->dropColumn('shift');
            }
        });
    }
};
