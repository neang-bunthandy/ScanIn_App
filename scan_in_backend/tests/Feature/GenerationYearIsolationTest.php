<?php
// Automated test suite: GenerationYearIsolationTest.php.

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class GenerationYearIsolationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_students_only_see_and_scan_classes_for_their_own_year_level(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lecturer = User::factory()->create([
            'role' => 'lecturer',
            'password' => Hash::make('secret123'),
        ]);

        $dept = 'YearIsoDept-' . uniqid();

        $year2Student = User::factory()->create([
            'role' => 'student',
            'department' => $dept,
            'generation' => 'ជំនាន់ទី ១៦ (Gen 16)',
            'intake_year' => '2025',
            'year_level' => 2,
            'student_code' => 'Y2STU01',
            'password' => Hash::make('secret123'),
        ]);

        $year3Student = User::factory()->create([
            'role' => 'student',
            'department' => $dept,
            'generation' => 'ជំនាន់ទី ១៥ (Gen 15)',
            'intake_year' => '2024',
            'year_level' => 3,
            'student_code' => 'Y3STU01',
            'password' => Hash::make('secret123'),
        ]);

        $classYear1 = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Intro IT (Y1)',
            'subject_code' => 'Y101',
            'department' => $dept,
            'year_level' => 1,
            'qr_token' => 'QR-Y1-01',
            'is_qr_active' => true,
        ]);

        $classYear2 = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Database Systems (Y2)',
            'subject_code' => 'Y201',
            'department' => $dept,
            'year_level' => 2,
            'qr_token' => 'QR-Y2-01',
            'is_qr_active' => true,
        ]);

        $classYear3 = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Mobile App Dev (Y3)',
            'subject_code' => 'Y301',
            'department' => $dept,
            'year_level' => 3,
            'qr_token' => 'QR-Y3-01',
            'is_qr_active' => true,
        ]);

        $classYear4 = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Senior Project (Y4)',
            'subject_code' => 'Y401',
            'department' => $dept,
            'year_level' => 4,
            'qr_token' => 'QR-Y4-01',
            'is_qr_active' => true,
        ]);

        $y3Classes = $this->actingAs($year3Student)->getJson('/api/student/classes')
            ->assertStatus(200)
            ->json('data');
        $y3Ids = collect($y3Classes)->pluck('id')->all();
        $this->assertContains($classYear3->id, $y3Ids);
        $this->assertNotContains($classYear1->id, $y3Ids);
        $this->assertNotContains($classYear2->id, $y3Ids);
        $this->assertNotContains($classYear4->id, $y3Ids);

        $y2Classes = $this->actingAs($year2Student)->getJson('/api/student/classes')
            ->assertStatus(200)
            ->json('data');
        $y2Ids = collect($y2Classes)->pluck('id')->all();
        $this->assertContains($classYear2->id, $y2Ids);
        $this->assertNotContains($classYear1->id, $y2Ids);
        $this->assertNotContains($classYear3->id, $y2Ids);
        $this->assertNotContains($classYear4->id, $y2Ids);

        $this->actingAs($year3Student)->postJson('/api/attendances/scan', [
            'qr_token' => 'QR-Y2-01',
        ])->assertStatus(403);

        $this->actingAs($year3Student)->postJson('/api/attendances/scan', [
            'qr_token' => 'QR-Y3-01',
        ])->assertStatus(200);

        $adminClasses = $this->actingAs($admin)->getJson('/api/classes')
            ->assertStatus(200)
            ->json('data');
        $foundY3 = collect($adminClasses)->firstWhere('id', $classYear3->id);
        $this->assertEquals(1, $foundY3['student_count']);

        $rosterY3 = $this->actingAs($lecturer)->getJson("/api/classes/{$classYear3->id}/students")
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(1, $rosterY3);
        $this->assertEquals($year3Student->id, $rosterY3[0]['id']);
    }

    public function test_generation_restriction_and_student_promotion(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lecturer = User::factory()->create([
            'role' => 'lecturer',
            'password' => Hash::make('secret123'),
        ]);

        $dept = 'GenTestDept-Unique';
        $gen15 = 'ជំនាន់ទី ១៥ (Gen 15)';
        $gen16 = 'ជំនាន់ទី ១៦ (Gen 16)';

        $stuGen15 = User::factory()->create([
            'role' => 'student',
            'department' => $dept,
            'generation' => $gen15,
            'intake_year' => '2024',
            'year_level' => 2,
            'student_code' => 'GEN15-01',
            'password' => Hash::make('secret123'),
        ]);

        $stuGen16 = User::factory()->create([
            'role' => 'student',
            'department' => $dept,
            'generation' => $gen16,
            'intake_year' => '2025',
            'year_level' => 2,
            'student_code' => 'GEN16-01',
            'password' => Hash::make('secret123'),
        ]);

        $gen15Class = ClassModel::create([
            'user_id' => $lecturer->id,
            'subject_name' => 'Gen 15 Special Lab',
            'subject_code' => 'GEN15L',
            'department' => $dept,
            'generation' => $gen15,
            'year_level' => 2,
            'qr_token' => 'QR-GEN15-LAB',
            'is_qr_active' => true,
        ]);

        $gen15Visible = collect($this->actingAs($stuGen15)->getJson('/api/student/classes')->json('data'))
            ->pluck('id')->all();
        $this->assertContains($gen15Class->id, $gen15Visible);

        $gen16Visible = collect($this->actingAs($stuGen16)->getJson('/api/student/classes')->json('data'))
            ->pluck('id')->all();
        $this->assertNotContains($gen15Class->id, $gen16Visible);

        $this->actingAs($stuGen16)->postJson('/api/attendances/scan', [
            'qr_token' => 'QR-GEN15-LAB',
        ])->assertStatus(403);

        $promoteRes = $this->actingAs($admin)->postJson('/api/students/promote', [
            'department' => $dept,
            'generation' => $gen16,
        ])->assertStatus(200)
            ->json();
        $this->assertEquals(1, $promoteRes['promoted_count']);

        $this->assertEquals(3, $stuGen16->fresh()->year_level);
        $this->assertEquals(2, $stuGen15->fresh()->year_level);
    }

    public function test_create_update_and_import_students_convert_khmer_digits_to_arabic(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $lecturer = User::factory()->create(['role' => 'lecturer']);

        // 1. Create student with Khmer digits in every numeric/code/date field
        $createRes = $this->actingAs($admin)->postJson('/api/students', [
            'name' => 'សិស្ស តេស្តលេខខ្មែរ',
            'latin_name' => 'KHMER DIGIT TEST',
            'email' => 'khmer.digit.test១@scanin.app',
            'password' => 'password123',
            'student_code' => 'IT២០-៩៩១',
            'gender' => 'ប្រុស',
            'date_of_birth' => '២០០៥-០៦-០៦',
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី ២០ (Gen ២០)',
            'intake_year' => '២០២៣',
            'year_level' => '៤',
            'phone' => '០១២៣៤៥៦៧៨',
        ])->assertStatus(201)->json('data');

        $this->assertEquals('IT20-991', $createRes['student_code']);
        $this->assertEquals('khmer.digit.test1@scanin.app', $createRes['email']);
        $this->assertEquals('2005-06-06', $createRes['date_of_birth']);
        $this->assertEquals('ជំនាន់ទី 20 (Gen 20)', $createRes['generation']);
        $this->assertEquals('2023', $createRes['intake_year']);
        $this->assertEquals(4, $createRes['year_level']);
        $this->assertEquals('012345678', $createRes['phone']);

        // 2. Update student with Khmer digits
        $studentId = $createRes['id'];
        $updateRes = $this->actingAs($admin)->putJson("/api/students/{$studentId}", [
            'student_code' => 'IT២០-៩៩២',
            'generation' => 'ជំនាន់ទី ២១ (Gen ២១)',
            'intake_year' => '២០២៤',
            'year_level' => 'ឆ្នាំទី ៣',
            'date_of_birth' => '២០០៦-០៧-១៥',
            'phone' => '០៩៨៧៦៥៤៣២',
        ])->assertStatus(200)->json('data');

        $this->assertEquals('IT20-992', $updateRes['student_code']);
        $this->assertEquals('ជំនាន់ទី 21 (Gen 21)', $updateRes['generation']);
        $this->assertEquals('2024', $updateRes['intake_year']);
        $this->assertEquals(3, $updateRes['year_level']);
        $this->assertEquals('2006-07-15', $updateRes['date_of_birth']);
        $this->assertEquals('098765432', $updateRes['phone']);

        // 3. Import students: duplicate code in Khmer digits should be skipped, new row should convert to Arabic
        $importRes = $this->actingAs($admin)->postJson('/api/students/import', [
            'students' => [
                [
                    'student_code' => 'IT២០-៩៩២',
                    'name' => 'សិស្ស ស្ទួនកូដ',
                    'generation' => 'ជំនាន់ទី ២១ (Gen ២១)',
                ],
                [
                    'student_code' => 'IT២០-៩៩៣',
                    'name' => 'សិស្ស Import លេខខ្មែរ',
                    'latin_name' => 'IMPORT KHMER',
                    'gender' => 'ស្រី',
                    'date_of_birth' => '២០០៥-១២-២៥',
                    'department' => 'IT',
                    'generation' => 'ជំនាន់ទី ២០ (Gen ២០)',
                    'intake_year' => '២០២៣',
                    'year_level' => 'ឆ្នាំទី ៤',
                    'phone' => '០១១២២៣៣៤៤',
                ],
            ],
        ])->assertStatus(200)->json();

        $this->assertEquals(1, $importRes['imported_count']);
        $this->assertEquals(1, $importRes['skipped_count']);

        $importedStudent = User::where('student_code', 'IT20-993')->first();
        $this->assertNotNull($importedStudent);
        $this->assertEquals('2005-12-25', $importedStudent->date_of_birth);
        $this->assertEquals('ជំនាន់ទី 20 (Gen 20)', $importedStudent->generation);
        $this->assertEquals('2023', $importedStudent->intake_year);
        $this->assertEquals(4, $importedStudent->year_level);
        $this->assertEquals('011223344', $importedStudent->phone);

        // 4. Create class with Khmer digits
        $classRes = $this->actingAs($admin)->postJson('/api/classes', [
            'subject_name' => 'កម្មវិធីទូរស័ព្ទ',
            'subject_code' => 'CS៤០១',
            'lecturer_id' => $lecturer->id,
            'department' => 'ព័ត៌មានវិទ្យា (IT)',
            'generation' => 'ជំនាន់ទី ២០ (Gen ២០)',
            'year_level' => '៤',
            'room' => 'បន្ទប់ ២០៤',
            'time' => '០៧:០០ - ០៨:៣០',
            'semester' => '២',
            'academic_year' => '២០២៥-២០២៦',
        ])->assertStatus(201)->json('data');

        $this->assertEquals('CS401', $classRes['subject_code']);
        $this->assertEquals('ជំនាន់ទី 20 (Gen 20)', $classRes['generation']);
        $this->assertEquals(4, $classRes['year_level']);
        $this->assertEquals('បន្ទប់ 204', $classRes['room']);
        $this->assertEquals('07:00 - 08:30', $classRes['time']);
        $this->assertEquals('2', $classRes['semester']);
        $this->assertEquals('2025-2026', $classRes['academic_year']);

        // 5. Server-side pagination & search (30 per page default, plus Khmer-digit search)
        $pageRes = $this->actingAs($admin)->getJson('/api/students?paginate=1&per_page=30&page=1')
            ->assertStatus(200)
            ->json();
        $this->assertLessThanOrEqual(30, count($pageRes['data']));
        $this->assertEquals(30, $pageRes['meta']['per_page']);
        $this->assertGreaterThanOrEqual(2, $pageRes['meta']['total']);

        $searchRes = $this->actingAs($admin)->getJson('/api/students?paginate=1&per_page=30&search=' . urlencode('IT២០-៩៩៣'))
            ->assertStatus(200)
            ->json();
        $this->assertEquals(1, $searchRes['meta']['total']);
        $this->assertEquals('IT20-993', $searchRes['data'][0]['student_code']);

        // 6. Lecturers pagination & search (30 per page default)
        $lecPageRes = $this->actingAs($admin)->getJson('/api/lecturers?paginate=1&per_page=30&page=1')
            ->assertStatus(200)
            ->json();
        $this->assertLessThanOrEqual(30, count($lecPageRes['data']));
        $this->assertEquals(30, $lecPageRes['meta']['per_page']);
        $this->assertGreaterThanOrEqual(1, $lecPageRes['meta']['total']);
    }
}
