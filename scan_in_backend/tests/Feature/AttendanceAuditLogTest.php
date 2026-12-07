<?php
// Automated test suite: AttendanceAuditLogTest.php.

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceAuditLogTest extends TestCase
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

    public function test_manual_override_and_update_record_audit_logs_visible_only_to_admins(): void
    {
        $admin = $this->makeUser('admin');
        $lecturer = $this->makeUser('lecturer', ['department' => 'IT']);
        $student = $this->makeUser('student', ['department' => 'IT', 'year_level' => 4]);

        $class = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Software Engineering',
            'subject_code' => 'SE401',
            'department' => 'IT',
            'year_level' => 4,
            'room' => '101',
            'day_of_week' => 'Monday',
            'time' => '08:00 - 10:00',
        ]);

        // Lecturer marks student present manually
        $manualRes = $this->actingAs($lecturer, 'sanctum')
            ->postJson('/api/attendances/manual', [
                'class_id' => $class->id,
                'student_id' => $student->id,
                'status' => 'present',
            ]);
        $manualRes->assertStatus(200);
        $attId = $manualRes->json('data.id');

        // Lecturer updates status from present -> excused
        $this->actingAs($lecturer, 'sanctum')
            ->putJson("/api/attendances/{$attId}", [
                'status' => 'excused',
                'note' => 'មានច្បាប់',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('attendance_audit_logs', [
            'class_id' => $class->id,
            'student_id' => $student->id,
            'changed_by' => $lecturer->id,
            'old_status' => null,
            'new_status' => 'present',
        ]);

        $this->assertDatabaseHas('attendance_audit_logs', [
            'attendance_id' => $attId,
            'class_id' => $class->id,
            'student_id' => $student->id,
            'changed_by' => $lecturer->id,
            'old_status' => 'present',
            'new_status' => 'excused',
        ]);

        // Student and lecturer cannot view admin audit logs
        $this->actingAs($student, 'sanctum')->getJson('/api/admin/attendance-audit-logs')->assertStatus(403);
        $this->actingAs($lecturer, 'sanctum')->getJson('/api/admin/attendance-audit-logs')->assertStatus(403);

        // Admin can view audit logs
        $adminRes = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/attendance-audit-logs');
        $adminRes->assertStatus(200)->assertJson(['status' => true]);
        $this->assertGreaterThanOrEqual(2, count($adminRes->json('data')));
    }
}
