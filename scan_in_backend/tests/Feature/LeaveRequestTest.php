<?php
// Automated test suite: LeaveRequestTest.php.

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeaveRequestTest extends TestCase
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

    public function test_student_can_submit_leave_with_attachment_and_lecturer_approval_marks_excused(): void
    {
        Storage::fake('public');
        Cache::forget('fcm_oauth_access_token');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-oauth-token',
                'expires_in' => 3600,
            ], 200),
            'https://fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/scanin-app-notification/messages/mock-leave',
            ], 200),
        ]);

        $lecturer = $this->makeUser('lecturer', ['department' => 'IT', 'fcm_token' => 'lec_tok']);
        $otherLecturer = $this->makeUser('lecturer', ['department' => 'IT']);
        $student = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
            'fcm_token' => 'stu_tok',
        ]);

        $class = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Hybrid Mobile App',
            'subject_code' => 'HMA401',
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '20',
            'room' => '112',
            'day_of_week' => 'Monday',
            'time' => '08:00 - 10:00',
        ]);

        $leaveDate = '2026-12-08';

        // Student submits leave request with attachment
        $res = $this->actingAs($student, 'sanctum')
            ->post('/api/leave-requests', [
                'class_id' => $class->id,
                'leave_date' => $leaveDate,
                'reason' => 'ឈឺគ្រុនក្ដៅ មានសំបុត្រពេទ្យ',
                'attachment' => UploadedFile::fake()->image('medical_note.jpg'),
            ], ['Accept' => 'application/json']);

        $res->assertStatus(201)->assertJson([
            'status' => true,
            'data' => [
                'status' => 'pending',
                'class_id' => $class->id,
                'leave_date' => $leaveDate,
            ],
        ]);
        $leaveId = $res->json('data.id');

        // Duplicate request for same class & date is rejected
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/leave-requests', [
                'class_id' => $class->id,
                'leave_date' => $leaveDate,
                'reason' => 'សុំម្ដងទៀត',
            ])
            ->assertStatus(422);

        // Other lecturer cannot review
        $this->actingAs($otherLecturer, 'sanctum')
            ->postJson("/api/leave-requests/{$leaveId}/review", [
                'status' => 'approved',
            ])
            ->assertStatus(403);

        // Class lecturer approves -> automatically marks attendance 'excused'
        $reviewRes = $this->actingAs($lecturer, 'sanctum')
            ->postJson("/api/leave-requests/{$leaveId}/review", [
                'status' => 'approved',
                'review_note' => 'អនុញ្ញាតឱ្យឈប់សម្រាក',
            ]);

        $reviewRes->assertStatus(200)->assertJson([
            'status' => true,
            'data' => [
                'status' => 'approved',
                'review_note' => 'អនុញ្ញាតឱ្យឈប់សម្រាក',
            ],
        ]);

        $this->assertDatabaseHas('attendances', [
            'class_id' => $class->id,
            'user_id' => $student->id,
            'status' => 'excused',
        ]);

        // Cleanup any existing attendance verification
        $this->assertEquals(1, Attendance::where('class_id', $class->id)->where('user_id', $student->id)->count());
    }

    public function test_admin_can_reject_leave_request_and_attendance_is_not_excused(): void
    {
        $admin = $this->makeUser('sub_admin');
        $lecturer = $this->makeUser('lecturer', ['department' => 'IT']);
        $student = $this->makeUser('student', ['department' => 'IT', 'year_level' => 2]);

        $class = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Database Systems',
            'subject_code' => 'DB201',
            'department' => 'IT',
            'year_level' => 2,
            'room' => '201',
            'day_of_week' => 'Tuesday',
            'time' => '13:00 - 15:00',
        ]);

        $res = $this->actingAs($student, 'sanctum')
            ->postJson('/api/leave-requests', [
                'class_id' => $class->id,
                'leave_date' => '2026-12-09',
                'reason' => 'សុំឈប់ដើរលេង',
            ]);
        $leaveId = $res->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/leave-requests/{$leaveId}/review", [
                'status' => 'rejected',
                'review_note' => 'មូលហេតុមិនសមស្រប',
            ])
            ->assertStatus(200)
            ->assertJson(['data' => ['status' => 'rejected']]);

        $this->assertDatabaseMissing('attendances', [
            'class_id' => $class->id,
            'user_id' => $student->id,
            'status' => 'excused',
        ]);
    }
}
