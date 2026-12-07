<?php
// Creates absence_warnings table and adds target_user_id to announcements for personal warnings.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absence_warnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject_key', 150);
            $table->string('subject_name');
            $table->integer('absent_count');
            $table->timestamp('warned_at');
            $table->timestamps();

            $table->unique(['user_id', 'subject_key']);
        });

        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('target_user_id')
                ->nullable()
                ->after('target_generation')
                ->constrained('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('target_user_id');
        });
        Schema::dropIfExists('absence_warnings');
    }
};
