<?php
// Manages classes, QR toggling, and class student rosters.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClassModel;
use App\Services\AutoAbsentService;
use Illuminate\Http\Request;

class ClassController extends Controller
{

    public function index(Request $request)
    {
        AutoAbsentService::syncExpiredClasses();
        $query = ClassModel::with('lecturer');
        $user = $request->user();

        if ($user && $user->role === 'lecturer') {
            $query->where('user_id', $user->id);
        } elseif ($user && $user->role === 'student') {
            $studentStatus = strtolower(trim((string)($user->status ?? 'active')));

            $dept = trim((string)($user->department ?? ''));
            if ($dept !== '' && $studentStatus === 'active') {
                $query->where('department', $dept);

                $studentYearLevel = (int)($user->year_level ?? 0);
                if ($studentYearLevel > 0) {
                    $query->where(function ($q) use ($studentYearLevel) {
                        $q->whereNull('year_level')
                          ->orWhere('year_level', $studentYearLevel);
                    });
                } else {
                    $query->whereNull('year_level');
                }

                $studentGen = trim((string)($user->generation ?? ''));
                if ($studentGen !== '') {
                    $genNum = \App\Models\ClassModel::extractGenNumber($studentGen);
                    $query->where(function ($q) use ($studentGen, $genNum) {
                        $q->whereNull('generation')
                          ->orWhere('generation', '')
                          ->orWhere('generation', $studentGen);
                        if ($genNum !== null) {
                            $khmerNum = str_replace(
                                ['0','1','2','3','4','5','6','7','8','9'],
                                ['០','១','២','៣','៤','៥','៦','៧','៨','៩'],
                                (string)$genNum
                            );
                            $q->orWhere('generation', 'like', "%{$genNum}%")
                              ->orWhere('generation', 'like', "%{$khmerNum}%");
                        }
                    });
                } else {
                    $query->where(function ($q) {
                        $q->whereNull('generation')
                          ->orWhere('generation', '');
                    });
                }

                $studentShift = ClassModel::normalizeShift($user->shift);
                if ($studentShift !== null) {
                    $query->where(function ($q) use ($studentShift) {
                        $q->whereNull('shift')
                          ->orWhere('shift', '')
                          ->orWhere('shift', $studentShift);
                    });
                } else {
                    $query->where(function ($q) {
                        $q->whereNull('shift')
                          ->orWhere('shift', '');
                    });
                }
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('date')) {
            $query->whereDate('class_date', $request->date);
        }
        if ($request->filled('department')) {
            $query->where('department', trim((string) $request->department));
        }
        if ($request->filled('year_level')) {
            $query->where('year_level', (int) ClassModel::toArabicDigits((string) $request->year_level));
        }
        if ($request->filled('shift')) {
            $targetShift = ClassModel::normalizeShift((string) $request->shift);
            if ($targetShift !== null) {
                $query->where('shift', $targetShift);
            }
        }
        if ($request->filled('generation')) {
            $targetGen = ClassModel::normalizeGeneration((string) $request->generation);
            $genNum = ClassModel::extractGenNumber($targetGen);
            if ($genNum !== null) {
                $query->where('generation', 'like', "%{$genNum}%");
            } else {
                $query->where('generation', $targetGen);
            }
        }
        $searchRaw = $request->input('search', $request->input('q'));
        if ($searchRaw !== null && trim((string) $searchRaw) !== '') {
            $searchClean = trim((string) ClassModel::toArabicDigits((string) $searchRaw));
            $likeTerm = '%' . $searchClean . '%';
            $query->where(function ($q) use ($likeTerm) {
                $q->where('subject_name', 'like', $likeTerm)
                    ->orWhere('subject_code', 'like', $likeTerm)
                    ->orWhere('department', 'like', $likeTerm)
                    ->orWhere('room', 'like', $likeTerm)
                    ->orWhereHas('lecturer', function ($lq) use ($likeTerm) {
                        $lq->where('name', 'like', $likeTerm)
                            ->orWhere('latin_name', 'like', $likeTerm);
                    });
            });
        }

        $allStudents = \App\Models\User::where('role', 'student')
            ->whereNotNull('department')
            ->where(function ($q) {
                $q->whereNull('status')
                  ->orWhere('status', 'active');
            })
            ->select('department', 'year_level', 'generation', 'shift')
            ->get();

        $sessionCounts = \App\Models\Attendance::selectRaw('class_id, COUNT(DISTINCT date) as total_days')
            ->groupBy('class_id')
            ->pluck('total_days', 'class_id');

        $orderedQuery = $query->orderByRaw('class_date IS NULL, class_date DESC, id DESC');
        $paginator = null;
        if ($request->has('per_page') || $request->has('page') || $request->boolean('paginate')) {
            $perPage = (int) $request->input('per_page', 30);
            if ($perPage < 1) {
                $perPage = 30;
            }
            if ($perPage > 100) {
                $perPage = 100;
            }
            $paginator = $orderedQuery->paginate($perPage);
            $rawClasses = collect($paginator->items());
        } else {
            $rawClasses = $orderedQuery->get();
        }

        $classes = $rawClasses->map(function ($c) use ($allStudents, $sessionCounts) {
            $realStudentCount = 0;
            if (!empty($c->department)) {
                $classDept = trim((string)$c->department);
                $classYear = $c->year_level !== null ? (int)$c->year_level : null;
                $classGen = trim((string)($c->generation ?? ''));
                $classShift = ClassModel::normalizeShift($c->shift);

                $realStudentCount = $allStudents->filter(function ($s) use ($classDept, $classYear, $classGen, $classShift) {
                    if (trim((string)$s->department) !== $classDept) return false;
                    if ($classYear !== null && (int)($s->year_level ?? 0) !== $classYear) return false;
                    if ($classGen !== '' && !\App\Models\ClassModel::matchesGeneration($s->generation, $classGen)) return false;
                    if ($classShift !== null && !\App\Models\ClassModel::matchesShift($s->shift, $classShift)) return false;
                    return true;
                })->count();
            }

            $realCompletedSessions = max(
                (int)($c->completed_sessions ?? 0),
                (int)($sessionCounts[$c->id] ?? 0)
            );

            if ($c->is_qr_active && $c->isSessionEnded()) {
                $c->is_qr_active = false;
                $c->save();
            }

            return [
                'id' => $c->id,
                'lecturer_id' => $c->user_id,
                'lecturer_name' => $c->lecturer?->name,
                'lecturer_latin_name' => $c->lecturer?->latin_name,
                'teacher_email' => $c->lecturer?->email,
                'teacher_phone' => $c->lecturer?->phone,
                'subject_name' => $c->subject_name,
                'subject_code' => $c->subject_code,
                'department' => $c->department,
                'generation' => $c->generation,
                'year_level' => $c->year_level !== null ? (int)$c->year_level : null,
                'shift' => $c->shift,
                'shift_label' => ClassModel::shiftLabel($c->shift),
                'duration_hours' => $c->getDurationHours(),
                'room' => $c->room,
                'day_of_week' => $c->day_of_week,
                'time' => $c->time,
                'class_date' => $c->class_date ? $c->class_date->format('Y-m-d') : null,
                'semester' => $c->semester,
                'academic_year' => $c->academic_year,
                'student_count' => $realStudentCount,
                'completed_sessions' => $realCompletedSessions,
                'total_sessions' => (int)($c->total_sessions ?: 15),
                'description' => $c->description,
                'is_qr_active' => (bool)$c->is_qr_active,
                'qr_token' => $c->qr_token,
                'created_at' => $c->created_at,
            ];
        })->values();

        $response = [
            'status' => true,
            'message' => 'ទាញយកបញ្ជីថ្នាក់រៀនបានជោគជ័យ',
            'data' => $classes,
        ];
        if ($paginator !== null) {
            $response['meta'] = [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ];
        }

        return response()->json($response, 200);
    }

    public function store(Request $request)
    {

        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចបង្កើតថ្នាក់រៀនបាន។ គ្រូមិនមានសិទ្ធិនេះឡើយ។',
            ], 403);
        }

        $this->normalizeClassRequest($request);

        $request->validate([
            'subject_name' => 'required|string|max:255',
            'subject_code' => 'required|string|max:50',
            'department' => 'nullable|string|max:255',
            'generation' => 'nullable|string|max:255',
            'year_level' => 'nullable|integer|min:1|max:5',
            'shift' => 'nullable|string|max:50',
            'lecturer_id' => 'nullable|exists:users,id',
            'room' => 'nullable|string|max:100',
            'day_of_week' => 'nullable|string|max:50',
            'time' => 'nullable|string|max:100',
            'class_date' => 'nullable|date',
            'semester' => 'nullable|string|max:50',
            'academic_year' => 'nullable|string|max:50',
            'student_count' => 'nullable|integer',
            'completed_sessions' => 'nullable|integer|min:0|max:60',
            'total_sessions' => 'nullable|integer|min:1|max:60',
            'description' => 'nullable|string',
            'is_qr_active' => 'nullable|boolean',
            'qr_token' => 'nullable|string',
        ]);

        $userId = $request->input('lecturer_id') ?? $request->user()?->id ?? 1;
        $department = $request->filled('department')
            ? trim($request->department)
            : \App\Models\User::find($userId)?->department;

        $code = strtoupper(trim($request->subject_code));
        $qrToken = $request->qr_token ?? ('SCANIN-' . $code . '-' . date('Y'));
        $normalizedShift = $request->filled('shift') ? ClassModel::normalizeShift($request->shift) : null;
        $defaultTotalSessions = ($normalizedShift !== null && $normalizedShift !== 'weekend') ? 30 : 15;

        $class = ClassModel::create([
            'user_id' => $userId,
            'subject_name' => $request->subject_name,
            'subject_code' => $code,
            'department' => $department,
            'generation' => $request->filled('generation') ? ClassModel::normalizeGeneration($request->generation) : null,
            'year_level' => $request->filled('year_level') ? (int)$request->year_level : null,
            'shift' => $normalizedShift,
            'room' => $request->room,
            'day_of_week' => $request->day_of_week,
            'time' => $request->time,
            'class_date' => $request->filled('class_date') ? $request->class_date : null,
            'semester' => $request->semester ?? '1',
            'academic_year' => $request->academic_year ?? date('Y'),
            'student_count' => $request->student_count ?? 0,
            'completed_sessions' => $request->input('completed_sessions') ?? 0,
            'total_sessions' => $request->input('total_sessions') ?: $defaultTotalSessions,
            'description' => $request->description,
            'is_qr_active' => $request->is_qr_active ?? false,
            'qr_token' => $qrToken,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'បានបង្កើតថ្នាក់រៀន និងចាត់តាំងគ្រូបង្រៀនដោយជោគជ័យ',
            'data' => $class,
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $class = ClassModel::with('lecturer')->find($id);

        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ',
            ], 404);
        }

        if ($request->user() && $request->user()->role === 'lecturer' && (int)$class->user_id !== (int)$request->user()->id) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកគ្មានសិទ្ធិមើលថ្នាក់រៀនរបស់គ្រូផ្សេងឡើយ។',
            ], 403);
        }

        return response()->json([
            'status' => true,
            'data' => $class,
        ], 200);
    }

    public function toggleQr(Request $request, $id)
    {
        $class = ClassModel::find($id);

        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ',
            ], 404);
        }

        if ($request->user() && $request->user()->role === 'lecturer' && (int)$class->user_id !== (int)$request->user()->id) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកគ្មានសិទ្ធិបើក/បិទ QR សម្រាប់ថ្នាក់របស់គ្រូផ្សេងឡើយ។',
            ], 403);
        }

        $request->validate([
            'is_qr_active' => 'required|boolean',
            'qr_token' => 'nullable|string',
        ]);

        if ($request->boolean('is_qr_active')) {
            if (!empty($class->class_date) && \Carbon\Carbon::parse($class->class_date)->startOfDay()->lt(\Carbon\Carbon::today())) {
                return response()->json([
                    'status' => false,
                    'message' => 'ថ្នាក់រៀននេះផុតថ្ងៃកំណត់ហើយ មិនអាចបើក QR សម្រាប់ស្កេនបានទៀតទេ!',
                ], 422);
            }

            if ($class->isSessionEnded()) {
                if ($class->is_qr_active) {
                    $class->is_qr_active = false;
                    $class->save();
                }
                return response()->json([
                    'status' => false,
                    'message' => 'ម៉ោងរៀនសម្រាប់ថ្នាក់នេះបានបញ្ចប់ហើយ (' . $class->time . ') មិនអាចបើក QR សម្រាប់ស្កេនបានទៀតទេ!',
                ], 422);
            }

            $earlyMessage = $class->tooEarlyMessage(null, 15);
            if ($earlyMessage !== null) {
                return response()->json([
                    'status' => false,
                    'message' => $earlyMessage,
                ], 422);
            }
        }

        $class->is_qr_active = $request->is_qr_active;

        if ($request->filled('qr_token')) {
            $newToken = trim((string)$request->qr_token);
            if (!empty($class->qr_token) && $class->qr_token !== $newToken) {
                $class->previous_qr_token = $class->qr_token;
                $class->qr_rotated_at = \Carbon\Carbon::now();
            }
            $class->qr_token = $newToken;
        }

        $class->save();

        return response()->json([
            'status' => true,
            'message' => $class->is_qr_active ? 'បានបើកដំណើរការ QR Code ជោគជ័យ' : 'បានបិទដំណើរការ QR Code ជោគជ័យ',
            'is_qr_active' => $class->is_qr_active,
            'qr_token' => $class->qr_token,
        ], 200);
    }

    public function update(Request $request, $id)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចកែប្រែថ្នាក់រៀនបាន។',
            ], 403);
        }

        $class = ClassModel::find($id);
        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ',
            ], 404);
        }

        $this->normalizeClassRequest($request);

        $request->validate([
            'subject_name' => 'sometimes|required|string|max:255',
            'subject_code' => 'sometimes|required|string|max:50',
            'department' => 'nullable|string|max:255',
            'generation' => 'nullable|string|max:255',
            'year_level' => 'nullable|integer|min:1|max:5',
            'shift' => 'nullable|string|max:50',
            'lecturer_id' => 'nullable|exists:users,id',
            'room' => 'nullable|string|max:100',
            'day_of_week' => 'nullable|string|max:50',
            'time' => 'nullable|string|max:100',
            'class_date' => 'nullable|date',
            'semester' => 'nullable|string|max:50',
            'academic_year' => 'nullable|string|max:50',
            'student_count' => 'nullable|integer',
            'completed_sessions' => 'nullable|integer|min:0|max:60',
            'total_sessions' => 'nullable|integer|min:1|max:60',
            'description' => 'nullable|string',
        ]);

        if ($request->filled('subject_name')) $class->subject_name = $request->subject_name;
        if ($request->filled('subject_code')) $class->subject_code = strtoupper(trim($request->subject_code));
        if ($request->has('department')) $class->department = $request->filled('department') ? trim($request->department) : null;
        if ($request->has('generation')) $class->generation = $request->filled('generation') ? ClassModel::normalizeGeneration($request->generation) : null;
        if ($request->has('year_level')) $class->year_level = $request->filled('year_level') ? (int)$request->year_level : null;
        if ($request->has('shift')) $class->shift = $request->filled('shift') ? ClassModel::normalizeShift($request->shift) : null;
        if ($request->has('lecturer_id') && $request->lecturer_id) $class->user_id = $request->lecturer_id;
        if ($request->has('room')) $class->room = $request->room;
        if ($request->has('day_of_week')) $class->day_of_week = $request->day_of_week;
        if ($request->has('time')) $class->time = $request->time;
        if ($request->has('class_date')) $class->class_date = $request->filled('class_date') ? $request->class_date : null;
        if ($request->has('semester')) $class->semester = $request->semester;
        if ($request->has('academic_year')) $class->academic_year = $request->academic_year;
        if ($request->has('student_count')) $class->student_count = $request->student_count;
        if ($request->has('completed_sessions') && $request->completed_sessions !== null) $class->completed_sessions = $request->completed_sessions;
        if ($request->has('total_sessions') && $request->total_sessions !== null) $class->total_sessions = $request->total_sessions;
        if ($request->has('description')) $class->description = $request->description;

        $class->save();

        return response()->json([
            'status' => true,
            'message' => 'បានកែសម្រួលព័ត៌មានថ្នាក់រៀនដោយជោគជ័យ',
            'data' => $class,
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        if ($request->user() && !$request->user()->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែអ្នកគ្រប់គ្រង (Admin) ប៉ុណ្ណោះដែលអាចលុបថ្នាក់រៀនបាន។',
            ], 403);
        }

        $class = ClassModel::find($id);
        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ',
            ], 404);
        }

        \App\Models\Attendance::where('class_id', $id)->delete();
        $class->delete();

        return response()->json([
            'status' => true,
            'message' => 'បានលុបថ្នាក់រៀនដោយជោគជ័យ',
        ], 200);
    }

    public function students(Request $request, $id)
    {
        $class = ClassModel::find($id);
        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ',
            ], 404);
        }

        $user = $request->user();
        if ($user && $user->role === 'student') {
            return response()->json([
                'status' => false,
                'message' => 'សិស្សមិនមានសិទ្ធិមើលបញ្ជីឈ្មោះសិស្សទាំងអស់ក្នុងថ្នាក់ឡើយ។',
            ], 403);
        }
        if ($user && $user->role === 'lecturer' && (int)$class->user_id !== (int)$user->id) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកគ្មានសិទ្ធិមើលបញ្ជីសិស្សក្នុងថ្នាក់របស់គ្រូផ្សេងឡើយ។',
            ], 403);
        }

        if (empty($class->department)) {
            return response()->json([
                'status' => true,
                'message' => 'ថ្នាក់នេះមិនទាន់បានកំណត់ដេប៉ាតឺម៉ង់នៅឡើយទេ',
                'data' => [],
            ], 200);
        }

        $today = \Carbon\Carbon::today()->toDateString();
        $todayAtts = \App\Models\Attendance::where('class_id', $class->id)
            ->where('date', $today)
            ->get()
            ->keyBy('user_id');

        $studentsQuery = \App\Models\User::where('role', 'student')
            ->where('department', $class->department)
            ->where(function ($q) {
                $q->whereNull('status')
                  ->orWhere('status', 'active');
            });

        if ($class->year_level !== null) {
            $studentsQuery->where('year_level', (int)$class->year_level);
        }
        if (!empty($class->generation)) {
            $classGenNum = \App\Models\ClassModel::extractGenNumber($class->generation);
            if ($classGenNum !== null) {
                $khmerNum = str_replace(
                    ['0','1','2','3','4','5','6','7','8','9'],
                    ['០','១','២','៣','៤','៥','៦','៧','៨','៩'],
                    (string)$classGenNum
                );
                $studentsQuery->where(function ($q) use ($class, $classGenNum, $khmerNum) {
                    $q->where('generation', trim((string)$class->generation))
                      ->orWhere('generation', 'like', "%{$classGenNum}%")
                      ->orWhere('generation', 'like', "%{$khmerNum}%");
                });
            } else {
                $studentsQuery->where('generation', trim((string)$class->generation));
            }
        }
        $classShift = ClassModel::normalizeShift($class->shift);
        if ($classShift !== null) {
            $studentsQuery->where('shift', $classShift);
        }

        $students = $studentsQuery
            ->orderBy('student_code')
            ->get()
            ->map(function ($s) use ($todayAtts) {
                $att = $todayAtts->get($s->id);
                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'latin_name' => $s->latin_name,
                    'email' => $s->email,
                    'role' => $s->role,
                    'student_code' => $s->student_code,
                    'department' => $s->department,
                    'generation' => $s->generation,
                    'intake_year' => $s->intake_year,
                    'year_level' => $s->year_level !== null ? (int)$s->year_level : null,
                    'shift' => $s->shift,
                    'status' => $s->status ?? 'active',
                    'phone' => $s->phone,
                    'gender' => $s->gender,
                    'date_of_birth' => $s->date_of_birth,
                    'avatar_url' => $s->avatar_url,
                    'today_attendance_id' => $att?->id,
                    'today_status' => $att?->status,
                    'today_scanned_at' => $att?->scanned_at?->toIso8601String(),
                ];
            });

        return response()->json([
            'status' => true,
            'message' => 'ទាញយកបញ្ជីឈ្មោះសិស្សក្នុងថ្នាក់បានជោគជ័យ',
            'data' => $students,
        ], 200);
    }

    private function normalizeClassRequest(Request $request): void
    {
        $updates = [];

        $textFields = ['subject_code', 'generation', 'room', 'time', 'class_date', 'semester', 'academic_year'];
        foreach ($textFields as $field) {
            if ($request->has($field) && $request->input($field) !== null) {
                $clean = trim((string) ClassModel::toArabicDigits((string) $request->input($field)));
                $updates[$field] = $clean !== '' ? $clean : null;
            }
        }

        $intFields = ['year_level', 'student_count', 'completed_sessions', 'total_sessions'];
        foreach ($intFields as $field) {
            if ($request->has($field) && $request->input($field) !== null && $request->input($field) !== '') {
                $numStr = trim((string) ClassModel::toArabicDigits((string) $request->input($field)));
                if (is_numeric($numStr)) {
                    $updates[$field] = (int) $numStr;
                } elseif (preg_match('/(\d+)/', $numStr, $matches)) {
                    $updates[$field] = (int) $matches[1];
                }
            }
        }

        if ($request->has('shift') && $request->input('shift') !== null) {
            $updates['shift'] = ClassModel::normalizeShift((string) $request->input('shift'));
        }

        if (!empty($updates)) {
            $request->merge($updates);
        }
    }
}
