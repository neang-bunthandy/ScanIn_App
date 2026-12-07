<?php
// Automated test suite: AbsenceWarningTest.php.

namespace Tests\Feature;

use App\Models\AbsenceWarning;
use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use App\Services\AbsenceWarningService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AbsenceWarningTest extends TestCase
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

    public function test_student_receives_single_warning_at_five_absences_for_subject(): void
    {
        Cache::forget('fcm_oauth_access_token');
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-oauth-token',
                'expires_in' => 3600,
            ], 200),
            'https://fcm.googleapis.com/*' => Http::response([
                'name' => 'projects/scanin-app-notification/messages/mock-warn',
            ], 200),
        ]);

        $lecturer = $this->makeUser('lecturer', ['department' => 'IT', 'fcm_token' => 'lec_warn_tok']);
        $student = $this->makeUser('student', ['department' => 'IT', 'year_level' => 4, 'fcm_token' => 'stu_warn_tok']);
        $otherStudent = $this->makeUser('student', ['department' => 'IT', 'year_level' => 4]);

        $class = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Algorithms',
            'subject_code' => 'ALG401',
            'department' => 'IT',
            'year_level' => 4,
            'room' => '101',
            'day_of_week' => 'Monday',
            'time' => '08:00 - 10:00',
        ]);

        // Add 4 absences -> should NOT trigger warning
        for ($i = 1; $i <= 4; $i++) {
            Attendance::create([
                'class_id' => $class->id,
                'user_id' => $student->id,
                'status' => 'absent',
                'check_in_method' => 'auto',
                'date' => Carbon::today()->subDays($i + 1)->toDateString(),
            ]);
        }

        AbsenceWarningService::checkAndWarnForStudents([$student->id], $class);
        $this->assertEquals(0, AbsenceWarning::where('user_id', $student->id)->count());

        // 5th absence via lecturer manual endpoint -> MUST trigger warning + personal inbox announcement
        $this->actingAs($lecturer, 'sanctum')
            ->postJson('/api/attendances/manual', [
                'class_id' => $class->id,
                'student_id' => $student->id,
                'status' => 'absent',
                'date' => Carbon::today()->subDays(1)->toDateString(),
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('absence_warnings', [
            'user_id' => $student->id,
            'subject_key' => 'alg401',
            'absent_count' => 5,
        ]);

        // Student sees warning in Inbox, otherStudent does NOT
        $stuInbox = $this->actingAs($student, 'sanctum')->getJson('/api/announcements');
        $stuInbox->assertStatus(200);
        $this->assertCount(1, $stuInbox->json('data'));

        $otherInbox = $this->actingAs($otherStudent, 'sanctum')->getJson('/api/announcements');
        $this->assertCount(0, $otherInbox->json('data'));

        // 6th absence must NOT create a duplicate warning
        $this->actingAs($lecturer, 'sanctum')
            ->postJson('/api/attendances/manual', [
                'class_id' => $class->id,
                'student_id' => $student->id,
                'status' => 'absent',
                'date' => Carbon::today()->toDateString(),
            ])
            ->assertStatus(200);

        $this->assertEquals(1, AbsenceWarning::where('user_id', $student->id)->count());
    }
}
