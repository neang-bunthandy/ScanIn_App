<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'avatar_data')) {
                $table->longText('avatar_data')->nullable()->after('avatar_url');
            }
            if (!Schema::hasColumn('users', 'avatar_mime')) {
                $table->string('avatar_mime', 64)->nullable()->after('avatar_data');
            }
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('leave_requests', 'attachment_data')) {
                $table->longText('attachment_data')->nullable()->after('attachment_url');
            }
            if (!Schema::hasColumn('leave_requests', 'attachment_mime')) {
                $table->string('attachment_mime', 64)->nullable()->after('attachment_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'avatar_mime')) {
                $table->dropColumn('avatar_mime');
            }
            if (Schema::hasColumn('users', 'avatar_data')) {
                $table->dropColumn('avatar_data');
            }
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            if (Schema::hasColumn('leave_requests', 'attachment_mime')) {
                $table->dropColumn('attachment_mime');
            }
            if (Schema::hasColumn('leave_requests', 'attachment_data')) {
                $table->dropColumn('attachment_data');
            }
        });
    }
};
