<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use App\Services\AutoAbsentService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShiftIsolationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_students_only_see_and_scan_classes_matching_their_shift(): void
    {
        $lecturer = User::create([
            'name' => 'Lecturer Shift Test',
            'email' => 'lect_shift_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'lecturer',
            'staff_id' => 'STF-' . rand(1000, 9999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'status' => 'active',
        ]);

        $morningStudent = User::create([
            'name' => 'Morning Student',
            'email' => 'm_stu_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'student_code' => 'M-' . rand(1000, 9999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekday_morning',
            'status' => 'active',
        ]);

        $weekendStudent = User::create([
            'name' => 'Weekend Student',
            'email' => 'w_stu_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'student_code' => 'W-' . rand(1000, 9999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekend',
            'status' => 'active',
        ]);

        $now = Carbon::now();
        $timeRange = $now->copy()->subMinutes(5)->format('H:i') . ' - ' . $now->copy()->addMinutes(55)->format('H:i');

        $morningClass = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Web Dev (Morning)',
            'subject_code' => 'WD-M-' . rand(100, 999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekday_morning',
            'time' => $timeRange,
            'class_date' => $now->toDateString(),
            'semester' => '1',
            'academic_year' => '2026',
            'total_sessions' => 30,
            'is_qr_active' => true,
            'qr_token' => 'QR-M-' . Str::random(8),
        ]);

        $weekendClass = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Web Dev (Weekend)',
            'subject_code' => 'WD-W-' . rand(100, 999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekend',
            'time' => $timeRange,
            'class_date' => $now->toDateString(),
            'semester' => '1',
            'academic_year' => '2026',
            'total_sessions' => 15,
            'is_qr_active' => true,
            'qr_token' => 'QR-W-' . Str::random(8),
        ]);

        $listResp = $this->actingAs($morningStudent)->getJson('/api/student/classes');
        $listResp->assertStatus(200);
        $ids = collect($listResp->json('data'))->pluck('id')->all();
        $this->assertContains($morningClass->id, $ids);
        $this->assertNotContains($weekendClass->id, $ids);

        $wrongScan = $this->actingAs($weekendStudent)->postJson('/api/attendances/scan', [
            'qr_token' => $morningClass->qr_token,
        ]);
        $wrongScan->assertStatus(403);

        $rightScan = $this->actingAs($weekendStudent)->postJson('/api/attendances/scan', [
            'qr_token' => $weekendClass->qr_token,
        ]);
        $rightScan->assertStatus(200);
    }

    public function test_auto_absent_respects_shift_isolation(): void
    {
        $lecturer = User::create([
            'name' => 'Lecturer AutoAbsent Shift',
            'email' => 'lect_aa_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'lecturer',
            'staff_id' => 'STF-' . rand(1000, 9999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'status' => 'active',
        ]);

        $morningStudent = User::create([
            'name' => 'Morning AA Student',
            'email' => 'maa_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'student_code' => 'MAA-' . rand(1000, 9999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekday_morning',
            'status' => 'active',
        ]);

        $weekendStudent = User::create([
            'name' => 'Weekend AA Student',
            'email' => 'waa_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'student',
            'student_code' => 'WAA-' . rand(1000, 9999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekend',
            'status' => 'active',
        ]);

        $yesterday = Carbon::yesterday()->toDateString();
        $expiredWeekendClass = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Weekend Expired',
            'subject_code' => 'WE-' . rand(100, 999),
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី 20 (Gen 20)',
            'year_level' => 4,
            'shift' => 'weekend',
            'time' => '08:00 - 11:30',
            'class_date' => $yesterday,
            'semester' => '1',
            'academic_year' => '2026',
            'total_sessions' => 15,
        ]);

        AutoAbsentService::syncExpiredClasses(true);

        $this->assertDatabaseHas('attendances', [
            'class_id' => $expiredWeekendClass->id,
            'user_id' => $weekendStudent->id,
            'status' => 'absent',
        ]);
        $this->assertDatabaseMissing('attendances', [
            'class_id' => $expiredWeekendClass->id,
            'user_id' => $morningStudent->id,
        ]);
    }

    public function test_import_students_normalizes_khmer_and_english_shifts(): void
    {
        $admin = User::create([
            'name' => 'Admin Shift Import',
            'email' => 'adm_imp_' . Str::random(5) . '@scanin.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        $code1 = 'SHF1-' . rand(100, 999);
        $code2 = 'SHF2-' . rand(100, 999);

        $resp = $this->actingAs($admin)->postJson('/api/students/import', [
            'students' => [
                [
                    'student_code' => $code1,
                    'name' => 'Student Weekend',
                    'department' => 'ព័ត៌មានវិទ្យា (IT)',
                    'generation' => '20',
                    'year_level' => 4,
                    'shift' => 'សៅរ៍-អាទិត្យ',
                ],
                [
                    'student_code' => $code2,
                    'name' => 'Student Afternoon',
                    'department' => 'ព័ត៌មានវិទ្យា (IT)',
                    'generation' => '20',
                    'year_level' => 4,
                    'shift' => 'ចន្ទ-សុក្រ (រសៀល)',
                ],
            ],
        ]);

        $resp->assertStatus(200);
        $this->assertDatabaseHas('users', [
            'student_code' => $code1,
            'shift' => 'weekend',
        ]);
        $this->assertDatabaseHas('users', [
            'student_code' => $code2,
            'shift' => 'weekday_afternoon',
        ]);
    }
}
