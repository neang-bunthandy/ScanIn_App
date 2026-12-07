<?php
// Automated test suite: RotatingQrTest.php.

namespace Tests\Feature;

use App\Models\CampusSetting;
use App\Models\ClassModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RotatingQrTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rotated_qr_allows_10_second_grace_window_and_rejects_expired_token(): void
    {
        CampusSetting::query()->update(['enforce_gps' => false]);

        $lecturer = User::create([
            'name' => 'Lecturer QR',
            'email' => 'lec_qr_' . Str::random(6) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'lecturer',
            'status' => 'active',
        ]);

        $student1 = User::create([
            'name' => 'Student One',
            'email' => 'stu1_qr_' . Str::random(6) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'department' => 'IT',
            'year_level' => 4,
            'status' => 'active',
        ]);

        $student2 = User::create([
            'name' => 'Student Two',
            'email' => 'stu2_qr_' . Str::random(6) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'department' => 'IT',
            'year_level' => 4,
            'status' => 'active',
        ]);

        $now = Carbon::now();
        $start = $now->copy()->subMinutes(5)->format('H:i');
        $end = $now->copy()->addMinutes(55)->format('H:i');

        $class = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Security',
            'subject_code' => 'SEC401',
            'department' => 'IT',
            'year_level' => 4,
            'room' => '101',
            'day_of_week' => $now->format('l'),
            'time' => $start . ' - ' . $end,
            'class_date' => $now->toDateString(),
            'is_qr_active' => true,
            'qr_token' => 'TOKEN-OLD-111',
        ]);

        // Lecturer rotates QR token to TOKEN-NEW-222
        $this->actingAs($lecturer, 'sanctum')
            ->postJson("/api/classes/{$class->id}/toggle-qr", [
                'is_qr_active' => true,
                'qr_token' => 'TOKEN-NEW-222',
            ])
            ->assertStatus(200);

        // New token works
        $this->actingAs($student1, 'sanctum')
            ->postJson('/api/attendances/scan', ['qr_token' => 'TOKEN-NEW-222'])
            ->assertStatus(200);

        // Old token still works within 10s grace window
        $this->actingAs($student2, 'sanctum')
            ->postJson('/api/attendances/scan', ['qr_token' => 'TOKEN-OLD-111'])
            ->assertStatus(200);

        // After 11 seconds, old token is rejected
        $class->qr_rotated_at = Carbon::now()->subSeconds(11);
        $class->save();

        $student3 = User::create([
            'name' => 'Student Three',
            'email' => 'stu3_qr_' . Str::random(6) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'department' => 'IT',
            'year_level' => 4,
            'status' => 'active',
        ]);

        $this->actingAs($student3, 'sanctum')
            ->postJson('/api/attendances/scan', ['qr_token' => 'TOKEN-OLD-111'])
            ->assertStatus(404);
    }
}
