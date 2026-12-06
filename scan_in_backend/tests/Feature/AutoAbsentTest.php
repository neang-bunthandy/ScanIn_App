<?php
// Automated test suite: AutoAbsentTest.php.

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use App\Services\AutoAbsentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutoAbsentTest extends TestCase
{
    use DatabaseTransactions;

    private function makeUser(string $role, array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => ucfirst($role) . ' Test',
            'latin_name' => ucfirst($role) . ' Test',
            'email' => $role . '_' . Str::random(6) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => $role,
            'status' => 'active',
        ], $overrides));
    }

    public function test_expired_class_marks_unscanned_active_students_absent_once_and_preserves_overrides(): void
    {
        Cache::forget('scanin_auto_absent_sync_lock');

        $lecturer = $this->makeUser('lecturer', ['department' => 'IT']);

        $scannedStudent = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
        ]);
        $missedStudent = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
        ]);
        $graduatedStudent = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
            'status' => 'graduated',
        ]);

        $yesterday = Carbon::yesterday()->toDateString();
        $tomorrow = Carbon::tomorrow()->toDateString();

        $expiredClass = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Expired Mobile App',
            'subject_code' => 'MOB401',
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
            'room' => '112',
            'day_of_week' => 'Friday',
            'time' => '08:00 - 10:00',
            'class_date' => $yesterday,
            'is_qr_active' => true,
        ]);

        $futureClass = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Future Mobile App',
            'subject_code' => 'MOB402',
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
            'room' => '113',
            'day_of_week' => 'Monday',
            'time' => '08:00 - 10:00',
            'class_date' => $tomorrow,
        ]);

        // Scanned student already checked in as present
        Attendance::create([
            'class_id' => $expiredClass->id,
            'user_id' => $scannedStudent->id,
            'status' => 'present',
            'check_in_method' => 'qr',
            'date' => $yesterday,
            'scanned_at' => Carbon::yesterday(),
        ]);

        // Trigger studentHistory API (which runs AutoAbsentService::syncExpiredClasses)
        $historyRes = $this->actingAs($missedStudent, 'sanctum')
            ->getJson('/api/student/attendances');
        $historyRes->assertStatus(200);

        // Missed student should now have an auto-absent record
        $this->assertDatabaseHas('attendances', [
            'class_id' => $expiredClass->id,
            'user_id' => $missedStudent->id,
            'status' => 'absent',
            'check_in_method' => 'auto',
        ]);

        // Scanned student stays 'present'
        $this->assertDatabaseHas('attendances', [
            'class_id' => $expiredClass->id,
            'user_id' => $scannedStudent->id,
            'status' => 'present',
        ]);

        // Graduated student should NOT be marked absent
        $this->assertDatabaseMissing('attendances', [
            'class_id' => $expiredClass->id,
            'user_id' => $graduatedStudent->id,
        ]);

        // Future class should NOT be marked absent
        $this->assertDatabaseMissing('attendances', [
            'class_id' => $futureClass->id,
            'user_id' => $missedStudent->id,
        ]);

        // Expired class QR is deactivated and synced_at is stamped
        $expiredClass->refresh();
        $this->assertFalse($expiredClass->is_qr_active);
        $this->assertNotNull($expiredClass->auto_absent_synced_at);

        // Lecturer overrides missedStudent to 'excused'
        $att = Attendance::where('class_id', $expiredClass->id)
            ->where('user_id', $missedStudent->id)
            ->firstOrFail();

        $this->actingAs($lecturer, 'sanctum')
            ->putJson("/api/attendances/{$att->id}", [
                'status' => 'excused',
                'note' => 'សុំច្បាប់ឈឺ',
            ])
            ->assertStatus(200);

        // Re-running sync (even forced) must preserve lecturer's excused status
        AutoAbsentService::syncExpiredClasses(true);
        $this->assertDatabaseHas('attendances', [
            'id' => $att->id,
            'status' => 'excused',
            'note' => 'សុំច្បាប់ឈឺ',
        ]);
    }
}
