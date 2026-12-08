<?php
// Manages Student accounts, CSV/JSON import, promotion, status updates, and device resets.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        if (!$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចមើលបញ្ជីសិស្សបាន។',
            ], 403);
        }

        $studentsQuery = User::where('role', 'student')
            ->select('id', 'name', 'latin_name', 'email', 'student_code', 'gender', 'date_of_birth', 'department', 'generation', 'intake_year', 'year_level', 'status', 'phone', 'created_at');

        $this->normalizeStudentRequest($request);

        $searchRaw = $request->input('search', $request->input('q'));
        if ($searchRaw !== null && trim((string) $searchRaw) !== '') {
            $searchClean = trim((string) ClassModel::toArabicDigits((string) $searchRaw));
            $likeTerm = '%' . $searchClean . '%';
            $studentsQuery->where(function ($q) use ($likeTerm) {
                $q->where('name', 'like', $likeTerm)
                    ->orWhere('latin_name', 'like', $likeTerm)
                    ->orWhere('student_code', 'like', $likeTerm)
                    ->orWhere('email', 'like', $likeTerm)
                    ->orWhere('phone', 'like', $likeTerm);
            });
        }

        if ($request->filled('department')) {
            $studentsQuery->where('department', trim($request->department));
        }
        if ($request->filled('generation')) {
            $studentsQuery->where('generation', ClassModel::normalizeGeneration($request->generation));
        }
        if ($request->filled('intake_year')) {
            $studentsQuery->where('intake_year', trim($request->intake_year));
        }
        if ($request->filled('year_level')) {
            $studentsQuery->where('year_level', (int)$request->year_level);
        }
        if ($request->filled('shift')) {
            $shiftVal = ClassModel::normalizeShift((string)$request->shift);
            if ($shiftVal !== null) {
                $studentsQuery->where('shift', $shiftVal);
            }
        }
        if ($request->filled('status')) {
            $st = strtolower(trim($request->status));
            if ($st === 'active') {
                $studentsQuery->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', 'active');
                });
            } else {
                $studentsQuery->where('status', $st);
            }
        }

        if ($request->has('per_page') || $request->has('page') || $request->boolean('paginate')) {
            $perPage = (int) $request->input('per_page', 30);
            if ($perPage < 1) {
                $perPage = 30;
            }
            if ($perPage > 100) {
                $perPage = 100;
            }

            $femaleCount = (clone $studentsQuery)->where(function ($q) {
                $q->where('gender', 'like', '%ស្រី%')
                    ->orWhereRaw("LOWER(TRIM(COALESCE(gender, ''))) = 'female'")
                    ->orWhereRaw("LOWER(TRIM(COALESCE(gender, ''))) = 'f'");
            })->count();

            $paginator = $studentsQuery->orderBy('id', 'desc')->paginate($perPage);
            $totalCount = $paginator->total();
            $maleCount = max(0, $totalCount - $femaleCount);

            $allGenerations = User::where('role', 'student')
                ->whereNotNull('generation')
                ->where('generation', '!=', '')
                ->distinct()
                ->pluck('generation')
                ->map(fn ($g) => ClassModel::normalizeGeneration((string) $g))
                ->filter(fn ($g) => $g !== null && $g !== '')
                ->unique()
                ->values()
                ->all();

            $allIntakeYears = User::where('role', 'student')
                ->whereNotNull('intake_year')
                ->where('intake_year', '!=', '')
                ->distinct()
                ->pluck('intake_year')
                ->map(fn ($y) => trim((string) ClassModel::toArabicDigits((string) $y)))
                ->filter(fn ($y) => $y !== '')
                ->unique()
                ->sortDesc()
                ->values()
                ->all();

            return response()->json([
                'status' => true,
                'data' => $paginator->items(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $totalCount,
                    'from' => $paginator->firstItem() ?? 0,
                    'to' => $paginator->lastItem() ?? 0,
                    'male_count' => $maleCount,
                    'female_count' => $femaleCount,
                ],
                'filters' => [
                    'generations' => $allGenerations,
                    'intake_years' => $allIntakeYears,
                ],
            ]);
        }

        $students = $studentsQuery->orderBy('id', 'desc')->get();
        return response()->json(['status' => true, 'data' => $students]);
    }

    public function store(Request $request)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចបង្កើតគណនីសិស្សបាន។',
            ], 403);
        }

        $this->normalizeStudentRequest($request);

        $request->validate([
            'name' => 'required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'student_code' => 'required|string|max:50|unique:users,student_code',
            'gender' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
            'department' => 'nullable|string|max:255',
            'generation' => 'nullable|string|max:255',
            'intake_year' => 'nullable|string|max:20',
            'year_level' => 'nullable|integer|min:1|max:5',
            'shift' => 'nullable|string|max:50',
            'status' => 'nullable|in:active,graduated,inactive',
            'phone' => 'nullable|string|max:50',
        ]);

        $student = User::create([
            'name' => trim($request->name),
            'latin_name' => $request->filled('latin_name') ? trim($request->latin_name) : null,
            'email' => strtolower(trim($request->email)),
            'password' => Hash::make($request->password),
            'must_change_password' => true,
            'role' => 'student',
            'student_code' => strtoupper(trim($request->student_code)),
            'gender' => $request->gender,
            'date_of_birth' => $request->date_of_birth,
            'department' => $request->department,
            'generation' => $request->filled('generation') ? ClassModel::normalizeGeneration($request->generation) : null,
            'intake_year' => $request->filled('intake_year') ? trim($request->intake_year) : null,
            'year_level' => $request->filled('year_level') ? (int)$request->year_level : null,
            'shift' => $request->filled('shift') ? ClassModel::normalizeShift($request->shift) : null,
            'status' => $request->filled('status') ? strtolower(trim($request->status)) : 'active',
            'phone' => $request->phone,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'បានបង្កើតគណនីសិស្សដោយជោគជ័យ',
            'data' => $student,
        ], 201);
    }

    public function import(Request $request)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាច Import បញ្ជីសិស្សបាន។',
            ], 403);
        }

        $rows = [];
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $handle = fopen($file->getRealPath(), 'r');
            $header = null;
            while (($row = fgetcsv($handle, 1000, ',')) !== false) {
                if (!$header) {
                    $header = [];
                    foreach ($row as $h) {
                        $header[] = strtolower(trim(str_replace(' ', '_', $h)));
                    }
                } else {
                    if (count($row) === count($header)) {
                        $rows[] = array_combine($header, $row);
                    }
                }
            }
            fclose($handle);
        } elseif ($request->has('students') && is_array($request->students)) {
            $rows = $request->students;
        } else {
            return response()->json([
                'status' => false,
                'message' => 'សូមផ្ញើ File CSV ឬបញ្ជី JSON សិស្សដែលត្រូវ Import!',
            ], 422);
        }

        if (empty($rows)) {
            return response()->json([
                'status' => false,
                'message' => 'មិនមានទិន្នន័យសិស្សក្នុង File សម្រាប់ Import ឡើយ!',
            ], 422);
        }

        $imported = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            $rawCode = (string) ($row['student_code'] ?? $row['code'] ?? $row['id'] ?? '');
            $studentCode = strtoupper(trim((string) ClassModel::toArabicDigits($rawCode)));
            $name = trim($row['name'] ?? $row['khmer_name'] ?? $row['full_name'] ?? '');
            $latinName = trim($row['latin_name'] ?? $row['english_name'] ?? $row['romanized_name'] ?? '');
            $rawEmail = (string) ($row['email'] ?? '');
            $email = strtolower(trim((string) ClassModel::toArabicDigits($rawEmail)));
            $gender = trim($row['gender'] ?? $row['sex'] ?? '');
            $rawDob = (string) ($row['date_of_birth'] ?? $row['dob'] ?? '');
            $dob = trim((string) ClassModel::toArabicDigits($rawDob));
            $dept = $this->normalizeDepartment(trim($row['department'] ?? $row['major'] ?? 'General'));

            $generation = ClassModel::normalizeGeneration($row['generation'] ?? $row['batch'] ?? '') ?? '';
            $rawIntake = (string) ($row['intake_year'] ?? $row['start_year'] ?? '');
            $intakeYear = trim((string) ClassModel::toArabicDigits($rawIntake));

            $yearLevelRaw = $row['year_level'] ?? $row['year'] ?? null;
            $yearLevel = null;
            if ($yearLevelRaw !== null) {
                $yearLevelStr = trim((string) ClassModel::toArabicDigits((string) $yearLevelRaw));
                if (is_numeric($yearLevelStr)) {
                    $yearLevel = (int) $yearLevelStr;
                } elseif (preg_match('/(\d+)/', $yearLevelStr, $matches)) {
                    $yearLevel = (int) $matches[1];
                }
            }

            if ($yearLevel === null && !empty($intakeYear) && is_numeric($intakeYear)) {
                $diff = (int)date('Y') - (int)$intakeYear + 1;
                $yearLevel = max(1, min(5, $diff));
            }

            $statusRaw = strtolower(trim($row['status'] ?? 'active'));
            $statusVal = in_array($statusRaw, ['active', 'graduated', 'inactive'], true) ? $statusRaw : 'active';
            $rawPhone = (string) ($row['phone'] ?? $row['tel'] ?? '');
            $phone = trim((string) ClassModel::toArabicDigits($rawPhone));
            $rawShift = (string) ($row['shift'] ?? $row['study_shift'] ?? $row['session'] ?? '');
            $shift = ClassModel::normalizeShift($rawShift);
            $password = !empty($row['password']) ? $row['password'] : 'password123';

            if (empty($studentCode) || empty($name)) {
                $skipped++;
                continue;
            }

            if (empty($email)) {
                if (!empty($latinName)) {
                    $cleanLatin = strtolower(trim($latinName));
                    $email = str_replace(' ', '.', $cleanLatin) . '@scanin.app';
                } else {
                    $email = strtolower(str_replace('-', '', $studentCode)) . '@scanin.app';
                }
            }

            $exists = User::where('email', $email)
                ->orWhere('student_code', $studentCode)
                ->exists();

            if ($exists) {
                $skipped++;
                continue;
            }

            $parsedDob = null;
            if (!empty($dob)) {
                $dobTimestamp = strtotime($dob);
                if ($dobTimestamp !== false) {
                    $parsedDob = date('Y-m-d', $dobTimestamp);
                }
            }

            try {
                User::create([
                    'name' => $name,
                    'latin_name' => $latinName ?: null,
                    'email' => $email,
                    'student_code' => $studentCode,
                    'password' => Hash::make($password),
                    'must_change_password' => true,
                    'role' => 'student',
                    'gender' => $gender ?: null,
                    'date_of_birth' => $parsedDob,
                    'department' => $dept ?: null,
                    'generation' => $generation ?: null,
                    'intake_year' => $intakeYear ?: null,
                    'year_level' => $yearLevel,
                    'shift' => $shift,
                    'status' => $statusVal,
                    'phone' => $phone ?: null,
                ]);
                $imported++;
            } catch (\Exception $e) {
                $skipped++;
                $errors[] = "Row $index ($studentCode): " . $e->getMessage();
            }
        }

        return response()->json([
            'status' => true,
            'message' => "បាន Import សិស្សដោយជោគជ័យចំនួន $imported នាក់ (រំលង $skipped នាក់)",
            'imported_count' => $imported,
            'skipped_count' => $skipped,
            'errors' => $errors,
        ], 200);
    }

    public function update(Request $request, $id)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចកែប្រែគណនីសិស្សបាន។',
            ], 403);
        }

        $student = User::where('role', 'student')->find($id);
        if (!$student) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនីសិស្សនេះទេ',
            ], 404);
        }

        $this->normalizeStudentRequest($request);

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'latin_name' => 'nullable|string|max:255',
            'email' => 'sometimes|required|email|unique:users,email,' . $id,
            'student_code' => 'sometimes|required|string|max:50|unique:users,student_code,' . $id,
            'password' => 'nullable|string|min:6',
            'gender' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
            'department' => 'nullable|string|max:255',
            'generation' => 'nullable|string|max:255',
            'intake_year' => 'nullable|string|max:20',
            'year_level' => 'nullable|integer|min:1|max:5',
            'shift' => 'nullable|string|max:50',
            'status' => 'nullable|in:active,graduated,inactive',
            'phone' => 'nullable|string|max:50',
        ]);

        if ($request->filled('name')) {
            $student->name = trim($request->name);
        }
        if ($request->has('latin_name')) {
            $student->latin_name = $request->filled('latin_name') ? trim($request->latin_name) : null;
        }
        if ($request->filled('email')) {
            $student->email = strtolower(trim($request->email));
        }
        if ($request->filled('student_code')) {
            $student->student_code = strtoupper(trim($request->student_code));
        }
        if ($request->filled('password')) {
            $student->password = Hash::make($request->password);
        }
        if ($request->has('gender')) {
            $student->gender = $request->gender;
        }
        if ($request->has('date_of_birth')) {
            $student->date_of_birth = $request->date_of_birth;
        }
        if ($request->has('department')) {
            $student->department = $request->department;
        }
        if ($request->has('generation')) {
            $student->generation = $request->filled('generation') ? ClassModel::normalizeGeneration($request->generation) : null;
        }
        if ($request->has('intake_year')) {
            $student->intake_year = $request->filled('intake_year') ? trim($request->intake_year) : null;
        }
        if ($request->has('year_level')) {
            $student->year_level = $request->filled('year_level') ? (int)$request->year_level : null;
        }
        if ($request->has('shift')) {
            $student->shift = $request->filled('shift') ? ClassModel::normalizeShift($request->shift) : null;
        }
        if ($request->filled('status')) {
            $student->status = strtolower(trim($request->status));
        }
        if ($request->has('phone')) {
            $student->phone = $request->phone;
        }

        $student->save();

        return response()->json([
            'status' => true,
            'message' => 'បានកែប្រែគណនីសិស្សដោយជោគជ័យ',
            'data' => $student,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចលុបគណនីសិស្សបាន។',
            ], 403);
        }

        $student = User::where('role', 'student')->find($id);
        if (!$student) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនីសិស្សនេះទេ',
            ], 404);
        }

        Attendance::where('user_id', $id)->delete();
        $student->delete();

        return response()->json([
            'status' => true,
            'message' => 'បានលុបគណនីសិស្សដោយជោគជ័យ',
        ]);
    }

    public function promote(Request $request)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចដំឡើងឆ្នាំសិក្សាសិស្សបាន។',
            ], 403);
        }

        $this->normalizeStudentRequest($request);

        $query = User::where('role', 'student')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            })
            ->whereNotNull('year_level')
            ->where('year_level', '<', 5);

        if ($request->filled('generation')) {
            $query->where('generation', ClassModel::normalizeGeneration($request->generation));
        }
        if ($request->filled('intake_year')) {
            $query->where('intake_year', trim($request->intake_year));
        }
        if ($request->filled('department')) {
            $query->where('department', trim($request->department));
        }
        if ($request->filled('from_year_level')) {
            $query->where('year_level', (int)$request->from_year_level);
        }

        $promoted = $query->increment('year_level');

        return response()->json([
            'status' => true,
            'message' => "បានដំឡើងឆ្នាំសិក្សាឱ្យនិស្សិតចំនួន $promoted នាក់ដោយជោគជ័យ!",
            'promoted_count' => $promoted,
        ], 200);
    }

    public function bulkStatus(Request $request)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចប្តូរស្ថានភាពសិស្សបាន។',
            ], 403);
        }

        $this->normalizeStudentRequest($request);

        $request->validate([
            'status' => 'required|in:active,graduated,inactive',
            'generation' => 'nullable|string|max:255',
            'intake_year' => 'nullable|string|max:20',
            'department' => 'nullable|string|max:255',
            'year_level' => 'nullable|integer|min:1|max:5',
        ]);

        $query = User::where('role', 'student');

        if ($request->filled('generation')) {
            $query->where('generation', ClassModel::normalizeGeneration($request->generation));
        }
        if ($request->filled('intake_year')) {
            $query->where('intake_year', trim($request->intake_year));
        }
        if ($request->filled('department')) {
            $query->where('department', trim($request->department));
        }
        if ($request->filled('year_level')) {
            $query->where('year_level', (int)$request->year_level);
        }

        $updated = $query->update(['status' => strtolower(trim($request->status))]);

        return response()->json([
            'status' => true,
            'message' => "បានប្តូរស្ថានភាពនិស្សិតចំនួន $updated នាក់ដោយជោគជ័យ!",
            'updated_count' => $updated,
        ], 200);
    }

    public function resetDevice(Request $request, $id)
    {
        if (!$request->user() || !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាច Reset Device ID បាន។',
            ], 403);
        }

        $student = User::where('role', 'student')->find($id);
        if (!$student) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញគណនីសិស្សនេះទេ',
            ], 404);
        }

        $student->device_id = null;
        $student->save();

        return response()->json([
            'status' => true,
            'message' => 'បាន Reset Device ID សម្រាប់ ' . $student->name . ' ដោយជោគជ័យ',
        ], 200);
    }

    private function normalizeDepartment(string $dept): string
    {
        $deptLower = strtolower($dept);
        if (str_contains($deptLower, 'information technology') || $deptLower === 'it') {
            return 'ព័ត៌មានវិទ្យា (IT)';
        }
        if (str_contains($deptLower, 'computer science') || $deptLower === 'cs') {
            return 'វិទ្យាសាស្ត្រកុំព្យូទ័រ (CS)';
        }
        if (str_contains($deptLower, 'software engineering') || $deptLower === 'se') {
            return 'វិស្វកម្មសូហ្វវែរ (SE)';
        }
        if (str_contains($deptLower, 'business') || $deptLower === 'bba') {
            return 'គ្រប់គ្រងពាណិជ្ជកម្ម (BBA)';
        }
        if (str_contains($deptLower, 'accounting') || str_contains($deptLower, 'finance')) {
            return 'គណនេយ្យ និងហិរញ្ញវត្ថុ (Accounting)';
        }
        if (str_contains($deptLower, 'english')) {
            return 'ភាសាអង់គ្លេស (English)';
        }
        if (str_contains($deptLower, 'civil')) {
            return 'វិស្វកម្មសំណង់ស៊ីវិល (Civil Engineering)';
        }
        return $dept;
    }

    private function normalizeStudentRequest(Request $request): void
    {
        $updates = [];

        if ($request->has('student_code') && $request->student_code !== null) {
            $updates['student_code'] = strtoupper(trim((string) ClassModel::toArabicDigits((string) $request->student_code)));
        }
        if ($request->has('email') && $request->email !== null) {
            $updates['email'] = strtolower(trim((string) ClassModel::toArabicDigits((string) $request->email)));
        }
        if ($request->has('date_of_birth') && $request->date_of_birth !== null) {
            $cleanDob = trim((string) ClassModel::toArabicDigits((string) $request->date_of_birth));
            $updates['date_of_birth'] = $cleanDob !== '' ? $cleanDob : null;
        }
        if ($request->has('generation') && $request->generation !== null) {
            $updates['generation'] = ClassModel::normalizeGeneration((string) $request->generation);
        }
        if ($request->has('intake_year') && $request->intake_year !== null) {
            $cleanIntake = trim((string) ClassModel::toArabicDigits((string) $request->intake_year));
            $updates['intake_year'] = $cleanIntake !== '' ? $cleanIntake : null;
        }
        if ($request->has('phone') && $request->phone !== null) {
            $cleanPhone = trim((string) ClassModel::toArabicDigits((string) $request->phone));
            $updates['phone'] = $cleanPhone !== '' ? $cleanPhone : null;
        }
        if ($request->has('year_level') && $request->year_level !== null && $request->year_level !== '') {
            $yearStr = trim((string) ClassModel::toArabicDigits((string) $request->year_level));
            if (is_numeric($yearStr)) {
                $updates['year_level'] = (int) $yearStr;
            } elseif (preg_match('/(\d+)/', $yearStr, $matches)) {
                $updates['year_level'] = (int) $matches[1];
            }
        }
        if ($request->has('from_year_level') && $request->from_year_level !== null && $request->from_year_level !== '') {
            $fromYearStr = trim((string) ClassModel::toArabicDigits((string) $request->from_year_level));
            if (is_numeric($fromYearStr)) {
                $updates['from_year_level'] = (int) $fromYearStr;
            } elseif (preg_match('/(\d+)/', $fromYearStr, $matches)) {
                $updates['from_year_level'] = (int) $matches[1];
            }
        }

        if ($request->has('shift') && $request->shift !== null) {
            $updates['shift'] = ClassModel::normalizeShift((string) $request->shift);
        }

        if (!empty($updates)) {
            $request->merge($updates);
        }
    }
}
