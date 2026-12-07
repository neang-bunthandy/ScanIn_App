<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index(['role', 'intake_year', 'department', 'status'], 'idx_users_role_intake_dept_status');
            $table->index(['role', 'year_level', 'department'], 'idx_users_role_year_dept');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->index(['department', 'year_level', 'class_date'], 'idx_classes_dept_year_date');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->index(['class_id', 'date', 'user_id'], 'idx_attendances_class_date_user');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_role_intake_dept_status');
            $table->dropIndex('idx_users_role_year_dept');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropIndex('idx_classes_dept_year_date');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('idx_attendances_class_date_user');
        });
    }
};
