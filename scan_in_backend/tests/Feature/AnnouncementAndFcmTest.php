<?php
// Automated test suite: AnnouncementAndFcmTest.php.

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnnouncementAndFcmTest extends TestCase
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

    public function test_user_can_register_fcm_token(): void
    {
        $student = $this->makeUser('student');

        $res = $this->actingAs($student, 'sanctum')
            ->postJson('/api/fcm-token', [
                'fcm_token' => 'fake_device_fcm_token_123',
            ]);

        $res->assertStatus(200)->assertJson(['status' => true]);
        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'fcm_token' => 'fake_device_fcm_token_123',
        ]);
    }

    public function test_student_and_lecturer_cannot_create_or_delete_announcements(): void
    {
        $student = $this->makeUser('student');
        $lecturer = $this->makeUser('lecturer');

        $this->actingAs($student, 'sanctum')
            ->postJson('/api/announcements', [
                'title' => 'Unauthorized',
                'body' => 'Should fail',
                'target_role' => 'all',
            ])
            ->assertStatus(403);

        $this->actingAs($lecturer, 'sanctum')
            ->postJson('/api/announcements', [
                'title' => 'Unauthorized',
                'body' => 'Should fail',
                'target_role' => 'all',
            ])
            ->assertStatus(403);
    }

    public function test_admin_and_sub_admin_can_send_targeted_announcements_and_users_can_read_them(): void
    {
        Cache::forget('fcm_oauth_access_token');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-oauth-token',
                'expires_in' => 3600,
            ], 200),
            'https://fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/scanin-app-notification/messages/mock-1',
            ], 200),
        ]);

        $admin = $this->makeUser('admin');
        $subAdmin = $this->makeUser('sub_admin');

        $itStudent = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 2,
            'fcm_token' => 'token_it_y2_' . Str::random(6),
        ]);
        $csStudent = $this->makeUser('student', [
            'department' => 'CS',
            'year_level' => 2,
            'fcm_token' => 'token_cs_y2_' . Str::random(6),
        ]);
        $lecturer = $this->makeUser('lecturer', [
            'department' => 'IT',
            'fcm_token' => 'token_lec_' . Str::random(6),
        ]);

        // Master Admin sends to IT Year 2 students only
        $res1 = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/announcements', [
                'title' => 'IT Year 2 Notice',
                'body' => 'Lab moved to Room 302',
                'target_role' => 'student',
                'target_department' => 'IT',
                'target_year_level' => 2,
            ]);

        $res1->assertStatus(201)->assertJson([
            'status' => true,
            'data' => [
                'title' => 'IT Year 2 Notice',
                'sent_count' => 1,
            ],
        ]);
        $ann1Id = $res1->json('data.id');

        // Sub-Admin sends to all
        $res2 = $this->actingAs($subAdmin, 'sanctum')
            ->postJson('/api/announcements', [
                'title' => 'School Holiday',
                'body' => 'No classes tomorrow',
                'target_role' => 'all',
            ]);
        $res2->assertStatus(201)->assertJson(['status' => true]);

        // IT student sees both (unread_count = 2)
        $itInbox = $this->actingAs($itStudent, 'sanctum')->getJson('/api/announcements');
        $itInbox->assertStatus(200)->assertJson(['unread_count' => 2]);
        $this->assertCount(2, $itInbox->json('data'));

        // CS student sees only the 'all' announcement (unread_count = 1)
        $csInbox = $this->actingAs($csStudent, 'sanctum')->getJson('/api/announcements');
        $csInbox->assertStatus(200)->assertJson(['unread_count' => 1]);
        $this->assertCount(1, $csInbox->json('data'));

        // Lecturer sees only the 'all' announcement (unread_count = 1)
        $lecInbox = $this->actingAs($lecturer, 'sanctum')->getJson('/api/announcements');
        $lecInbox->assertStatus(200)->assertJson(['unread_count' => 1]);

        // Mark one read for IT student
        $this->actingAs($itStudent, 'sanctum')
            ->postJson("/api/announcements/{$ann1Id}/read")
            ->assertStatus(200);

        $itInboxAfterOne = $this->actingAs($itStudent, 'sanctum')->getJson('/api/announcements');
        $itInboxAfterOne->assertJson(['unread_count' => 1]);

        // Mark all read for IT student
        $this->actingAs($itStudent, 'sanctum')
            ->postJson('/api/announcements/read-all')
            ->assertStatus(200);

        $itInboxAfterAll = $this->actingAs($itStudent, 'sanctum')->getJson('/api/announcements');
        $itInboxAfterAll->assertJson(['unread_count' => 0]);

        // Student cannot delete
        $this->actingAs($itStudent, 'sanctum')
            ->deleteJson("/api/announcements/{$ann1Id}")
            ->assertStatus(403);

        // Admin can delete
        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/announcements/{$ann1Id}")
            ->assertStatus(200);
    }

    public function test_admin_can_send_announcement_to_specific_class_and_generation(): void
    {
        Cache::forget('fcm_oauth_access_token');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-oauth-token',
                'expires_in' => 3600,
            ], 200),
            'https://fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/scanin-app-notification/messages/mock-2',
            ], 200),
        ]);

        $admin = $this->makeUser('admin');
        $lecA = $this->makeUser('lecturer', ['department' => 'IT', 'fcm_token' => 'tok_leca_' . Str::random(6)]);
        $lecB = $this->makeUser('lecturer', ['department' => 'IT', 'fcm_token' => 'tok_lecb_' . Str::random(6)]);

        $gen15Student = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 4,
            'generation' => 'ជំនាន់ទី 15',
            'fcm_token' => 'tok_g15_' . Str::random(6),
        ]);
        $gen14Student = $this->makeUser('student', [
            'department' => 'IT',
            'year_level' => 4,
            'generation' => 'ជំនាន់ទី 14',
            'fcm_token' => 'tok_g14_' . Str::random(6),
        ]);

        $classA = ClassModel::create([
            'user_id' => $lecA->id,
            'subject_name' => 'Python Programming',
            'subject_code' => 'PY401',
            'department' => 'IT',
            'year_level' => 4,
            'generation' => '15',
            'room' => 'A101',
            'day_of_week' => 'Monday',
            'time' => '08:00 - 10:00',
        ]);

        // Send to specific class (students + class lecturer)
        $res = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/announcements', [
                'title' => 'Substitute Lecturer',
                'body' => 'Lecturer A is on leave; Lecturer B will cover today.',
                'target_role' => 'all',
                'target_class_id' => $classA->id,
            ]);

        $res->assertStatus(201)->assertJson([
            'status' => true,
            'data' => [
                'target_class_id' => $classA->id,
                'target_class_name' => 'Python Programming',
                'sent_count' => 2, // gen15Student + lecA
            ],
        ]);

        // gen15Student and lecA see it; gen14Student and lecB do NOT
        $this->assertCount(1, $this->actingAs($gen15Student, 'sanctum')->getJson('/api/announcements')->json('data'));
        $this->assertCount(0, $this->actingAs($gen14Student, 'sanctum')->getJson('/api/announcements')->json('data'));
        $this->assertCount(1, $this->actingAs($lecA, 'sanctum')->getJson('/api/announcements')->json('data'));
        $this->assertCount(0, $this->actingAs($lecB, 'sanctum')->getJson('/api/announcements')->json('data'));
    }
}
