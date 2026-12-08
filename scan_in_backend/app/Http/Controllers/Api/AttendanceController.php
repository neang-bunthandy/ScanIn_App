<?php
// Handles QR/Face ID check-in, attendance history, and status updates.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceAuditLog;
use App\Models\CampusSetting;
use App\Models\ClassModel;
use App\Services\AbsenceWarningService;
use App\Services\AutoAbsentService;
use Illuminate\Http\Request;
use Carbon\Carbon;

class AttendanceController extends Controller
{

    public function scan(Request $request)
    {
        $request->validate([
            'qr_token' => 'required|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_mocked' => 'nullable|boolean',
            'device_id' => 'nullable|string|max:191',
        ]);

        $qrToken = trim($request->qr_token);
        $class = ClassModel::where('qr_token', $qrToken)->first();

        if (!$class) {
            $class = ClassModel::where('previous_qr_token', $qrToken)
                ->where('qr_rotated_at', '>=', Carbon::now()->subSeconds(10))
                ->first();
        }

        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'កូដ QR មិនត្រឹមត្រូវ ឬមិនមានក្នុងប្រព័ន្ធ!',
            ], 404);
        }

        if (!$class->is_qr_active) {
            return response()->json([
                'status' => false,
                'message' => 'QR Code នេះត្រូវបានបិទដោយគ្រូបង្រៀនរួចហើយ!',
            ], 400);
        }

        return $this->processCheckIn($request, $class, 'qr');
    }

    public function faceCheckIn(Request $request)
    {
        $campus = CampusSetting::current();
        if (!$campus->allow_face_id_checkin) {
            return response()->json([
                'status' => false,
                'message' => 'មុខងារ Face ID Check-In ត្រូវបានបិទជាបណ្ដោះអាសន្នដោយអ្នកគ្រប់គ្រង។',
            ], 403);
        }

        $request->validate([
            'class_id' => 'required|integer',
            'biometric_verified' => 'required|boolean',
            'device_id' => 'required|string|max:191',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'is_mocked' => 'nullable|boolean',
        ]);

        if (!$request->boolean('biometric_verified')) {
            return response()->json([
                'status' => false,
                'message' => 'ការផ្ទៀងផ្ទាត់ Face ID មិនបានសម្រេច! សូមព្យាយាមម្តងទៀត។',
            ], 403);
        }

        $class = ClassModel::find($request->class_id);
        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ!',
            ], 404);
        }

        return $this->processCheckIn($request, $class, 'face_id');
    }

    private function processCheckIn(Request $request, ClassModel $class, string $method)
    {

        if ($request->boolean('is_mocked')) {
            return response()->json([
                'status' => false,
                'message' => 'រកឃើញការប្រើប្រាស់កម្មវិធីបន្លំទីតាំង (Fake GPS)! មិនអាចកត់វត្តមានបានឡើយ។',
            ], 403);
        }

        $user = $request->user();

        $studentStatus = strtolower(trim((string)($user->status ?? 'active')));
        if ($user->role === 'student' && $studentStatus !== 'active') {
            $statusMsg = $studentStatus === 'graduated'
                ? 'គណនីរបស់អ្នកមានស្ថានភាព "រៀនចប់ (Graduated)" មិនអាចស្កេនកត់វត្តមានបានទេ!'
                : 'គណនីរបស់អ្នកត្រូវបានផ្អាក / ឈប់រៀន ("Inactive") មិនអាចស្កេនកត់វត្តមានបានទេ!';
            return response()->json([
                'status' => false,
                'message' => $statusMsg,
            ], 403);
        }

        if (!empty($class->department) && trim((string)($user->department ?? '')) !== trim((string)$class->department)) {
            return response()->json([
                'status' => false,
                'message' => 'ថ្នាក់រៀននេះសម្រាប់តែនិស្សិតដេប៉ាតឺម៉ង់ "' . $class->department . '" ប៉ុណ្ណោះ!',
            ], 403);
        }

        if (!empty($class->year_level) && (int)($user->year_level ?? 0) !== (int)$class->year_level) {
            return response()->json([
                'status' => false,
                'message' => 'ថ្នាក់រៀននេះសម្រាប់តែនិស្សិតឆ្នាំទី ' . $class->year_level . ' ប៉ុណ្ណោះ!',
            ], 403);
        }

        if (!empty($class->generation) && !\App\Models\ClassModel::matchesGeneration($user->generation, $class->generation)) {
            return response()->json([
                'status' => false,
                'message' => 'ថ្នាក់រៀននេះសម្រាប់តែនិស្សិតជំនាន់ "' . $class->generation . '" ប៉ុណ្ណោះ!',
            ], 403);
        }

        if (!empty($class->shift) && !\App\Models\ClassModel::matchesShift($user->shift, $class->shift)) {
            return response()->json([
                'status' => false,
                'message' => 'ថ្នាក់រៀននេះសម្រាប់តែនិស្សិតវេន "' . \App\Models\ClassModel::shiftLabel($class->shift) . '" ប៉ុណ្ណោះ!',
            ], 403);
        }

        $incomingDeviceId = trim((string)($request->input('device_id') ?? ''));
        if ($incomingDeviceId !== '') {
            if (empty($user->device_id)) {
                $user->device_id = $incomingDeviceId;
                $user->save();
            } elseif ($user->device_id !== $incomingDeviceId) {
                return response()->json([
                    'status' => false,
                    'message' => 'គណនីនេះត្រូវបានភ្ជាប់ជាមួយទូរស័ព្ទផ្សេងរួចហើយ! សូមទាក់ទង Admin ដើម្បី Reset Device។',
                ], 403);
            }
        }

        $today = Carbon::today()->toDateString();
        $now = Carbon::now();
        if (!empty($class->class_date)) {
            $classDateStr = \Carbon\Carbon::parse($class->class_date)->toDateString();
            if ($classDateStr !== $today) {
                return response()->json([
                    'status' => false,
                    'message' => 'ថ្នាក់រៀននេះសម្រាប់ថ្ងៃទី ' . $classDateStr . ' (មិនមែនថ្ងៃនេះទេ)!',
                ], 403);
            }
        }

        if ($class->isSessionEnded($now)) {
            if ($class->is_qr_active) {
                $class->is_qr_active = false;
                $class->save();
            }
            return response()->json([
                'status' => false,
                'message' => 'ម៉ោងរៀនសម្រាប់ថ្នាក់នេះបានបញ្ចប់ហើយ (' . $class->time . ') មិនអាចស្កេនកត់វត្តមានបានទៀតទេ!',
            ], 403);
        }

        $earlyMessage = $class->tooEarlyMessage($now, 15);
        if ($earlyMessage !== null) {
            return response()->json([
                'status' => false,
                'message' => $earlyMessage,
            ], 403);
        }

        $recordDate = !empty($class->class_date) ? \Carbon\Carbon::parse($class->class_date)->toDateString() : $today;

        $campus = CampusSetting::current();
        $scanLat = $request->filled('latitude') ? (float)$request->latitude : null;
        $scanLng = $request->filled('longitude') ? (float)$request->longitude : null;
        $distanceMeters = null;

        if ($campus->campus_lat !== null && $campus->campus_lng !== null && $scanLat !== null && $scanLng !== null) {
            $distanceMeters = (int) round(CampusSetting::calculateDistanceMeters(
                (float)$campus->campus_lat,
                (float)$campus->campus_lng,
                $scanLat,
                $scanLng
            ));
        }

        if ($campus->enforce_gps && $campus->campus_lat !== null && $campus->campus_lng !== null) {
            if ($scanLat === null || $scanLng === null) {
                return response()->json([
                    'status' => false,
                    'message' => 'សូមបើកទីតាំង GPS លើទូរស័ព្ទរបស់អ្នកជាមុនសិន ដើម្បីស្កេនកត់វត្តមាន!',
                ], 403);
            }

            if ($distanceMeters > $campus->allowed_radius_meters) {
                $distLabel = $distanceMeters >= 1000
                    ? number_format($distanceMeters / 1000, 1) . ' km'
                    : $distanceMeters . ' ម៉ែត្រ';

                return response()->json([
                    'status' => false,
                    'message' => 'អ្នកនៅក្រៅបរិវេណសាលា! ចម្ងាយរបស់អ្នកគឺ ' . $distLabel . ' ពីសាលា (អនុញ្ញាតត្រឹម ' . $campus->allowed_radius_meters . ' ម៉ែត្រ)។',
                    'distance_meters' => $distanceMeters,
                    'allowed_radius_meters' => $campus->allowed_radius_meters,
                ], 403);
            }
        }

        $status = 'present';
        $note = $method === 'face_id' ? 'បានកត់វត្តមានដោយ Face ID' : 'បានស្កេនតាម QR Code';

        $bounds = $class->parseTimeBounds($today);
        if ($bounds !== null && $now->greaterThan($bounds['start']->copy()->addMinutes(15))) {
            $status = 'late';
            $note = ($method === 'face_id' ? 'Face ID យឺត' : 'ស្កេនយឺត') . ' (ម៉ោង ' . $now->format('H:i') . ' លើស ១៥ នាទី)';
        }

        $attendance = Attendance::updateOrCreate(
            [
                'class_id' => $class->id,
                'user_id' => $user->id,
                'date' => $recordDate,
            ],
            [
                'status' => $status,
                'check_in_method' => $method,
                'scanned_at' => $now,
                'note' => $note,
                'scan_lat' => $scanLat,
                'scan_lng' => $scanLng,
                'distance_meters' => $distanceMeters,
            ]
        );

        return response()->json([
            'status' => true,
            'message' => 'បានកត់វត្តមានជោគជ័យសម្រាប់ថ្នាក់ ' . $class->subject_name,
            'attendance' => [
                'id' => $attendance->id,
                'class_id' => $attendance->class_id,
                'subject_name' => $class->subject_name,
                'subject_code' => $class->subject_code,
                'room' => $class->room,
                'time' => $class->time,
                'student_id' => $user->id,
                'student_name' => $user->name,
                'student_code' => $user->student_code ?? 'STU-' . $user->id,
                'status' => $attendance->status,
                'check_in_method' => $attendance->check_in_method,
                'date' => $attendance->date,
                'scanned_at' => $attendance->scanned_at?->toIso8601String(),
                'note' => $attendance->note,
                'scan_lat' => $attendance->scan_lat,
                'scan_lng' => $attendance->scan_lng,
                'distance_meters' => $attendance->distance_meters,
            ],
        ], 200);
    }

    public function studentHistory(Request $request)
    {
        AutoAbsentService::syncExpiredClasses();
        $user = $request->user();

        $attendances = Attendance::with(['classModel', 'student'])
            ->where('user_id', $user->id)
            ->orderBy('date', 'desc')
            ->get()
            ->map(function ($att) {
                return [
                    'id' => $att->id,
                    'class_id' => $att->class_id,
                    'class_name' => $att->classModel?->subject_name,
                    'subject_code' => $att->classModel?->subject_code,
                    'student_id' => $att->user_id,
                    'student_name' => $att->student?->name,
                    'student_code' => $att->student?->student_code,
                    'status' => $att->status,
                    'check_in_method' => $att->check_in_method ?? 'qr',
                    'date' => (string)$att->date,
                    'scanned_at' => $att->scanned_at?->toIso8601String(),
                    'note' => $att->note,
                    'scan_lat' => $att->scan_lat,
                    'scan_lng' => $att->scan_lng,
                    'distance_meters' => $att->distance_meters,
                ];
            });

        return response()->json([
            'status' => true,
            'message' => 'ទាញយកប្រវត្តិវត្តមានបានជោគជ័យ',
            'data' => $attendances,
        ], 200);
    }

    public function classAttendances(Request $request, $classId)
    {
        AutoAbsentService::syncExpiredClasses();
        $class = ClassModel::find($classId);
        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះទេ',
            ], 404);
        }

        if ($request->user() && $request->user()->role === 'lecturer' && (int)$class->user_id !== (int)$request->user()->id) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកគ្មានសិទ្ធិមើលវត្តមានថ្នាក់របស់គ្រូផ្សេងឡើយ។',
            ], 403);
        }

        $attendances = Attendance::with('student')
            ->where('class_id', $classId)
            ->orderBy('date', 'desc')
            ->get()
            ->map(function ($att) {
                return [
                    'id' => $att->id,
                    'class_id' => $att->class_id,
                    'student_id' => $att->user_id,
                    'student_name' => $att->student?->name,
                    'student_code' => $att->student?->student_code,
                    'status' => $att->status,
                    'check_in_method' => $att->check_in_method ?? 'qr',
                    'date' => (string)$att->date,
                    'scanned_at' => $att->scanned_at?->toIso8601String(),
                    'note' => $att->note,
                    'scan_lat' => $att->scan_lat,
                    'scan_lng' => $att->scan_lng,
                    'distance_meters' => $att->distance_meters,
                ];
            });

        return response()->json([
            'status' => true,
            'message' => 'ទាញយកវត្តមានក្នុងថ្នាក់បានជោគជ័យ',
            'data' => $attendances,
        ], 200);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:present,late,absent,excused',
            'note' => 'nullable|string',
        ]);

        $attendance = Attendance::with('classModel')->find($id);

        if (!$attendance) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញទិន្នន័យវត្តមាននេះឡើយ!',
            ], 404);
        }

        if ($request->user() && $request->user()->role === 'lecturer' && (int)$attendance->classModel?->user_id !== (int)$request->user()->id) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកគ្មានសិទ្ធិកែប្រែវត្តមានថ្នាក់របស់គ្រូផ្សេងឡើយ។',
            ], 403);
        }

        $oldStatus = $attendance->status;

        $attendance->status = $request->status;
        if ($request->has('note')) {
            $attendance->note = $request->note;
        } else {
            if ($request->status === 'present') {
                $attendance->note = 'កែប្រែដោយគ្រូ';
            } elseif ($request->status === 'late') {
                $attendance->note = 'មកយឺត';
            } elseif ($request->status === 'excused') {
                $attendance->note = 'មានច្បាប់';
            } else {
                $attendance->note = 'អវត្តមាន';
            }
        }

        if (in_array($request->status, ['absent', 'excused'], true)) {
            $attendance->scanned_at = null;
        } elseif (!$attendance->scanned_at) {
            $attendance->scanned_at = Carbon::now();
        }

        $attendance->save();

        if ($request->user() && $oldStatus !== $attendance->status) {
            AttendanceAuditLog::create([
                'attendance_id' => $attendance->id,
                'class_id' => $attendance->class_id,
                'student_id' => $attendance->user_id,
                'changed_by' => $request->user()->id,
                'old_status' => $oldStatus,
                'new_status' => $attendance->status,
                'note' => $attendance->note,
            ]);
        }

        if ($attendance->status === 'absent' && $attendance->classModel) {
            AbsenceWarningService::checkAndWarnForStudents([$attendance->user_id], $attendance->classModel);
        }

        return response()->json([
            'status' => true,
            'message' => 'បានកែប្រែវត្តមានដោយជោគជ័យ',
            'data' => [
                'id' => $attendance->id,
                'class_id' => $attendance->class_id,
                'student_id' => $attendance->user_id,
                'status' => $attendance->status,
                'date' => (string)$attendance->date,
                'scanned_at' => $attendance->scanned_at?->toIso8601String(),
                'note' => $attendance->note,
            ],
        ], 200);
    }

    public function manual(Request $request)
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'student_id' => 'required|exists:users,id',
            'status' => 'required|in:present,late,absent,excused,reset',
            'date' => 'nullable|date',
            'note' => 'nullable|string',
        ]);

        $class = ClassModel::find($request->class_id);
        if (!$class) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញថ្នាក់រៀននេះឡើយ!',
            ], 404);
        }

        $user = $request->user();

        $isClassTeacher = ($user && $user->role === 'lecturer' && (int)$class->user_id === (int)$user->id);
        $isAdmin = ($user && $user->isAcademicAdmin());

        if (!$isClassTeacher && !$isAdmin) {
            return response()->json([
                'status' => false,
                'message' => 'លោកអ្នកមិនមានសិទ្ធិកែប្រែវត្តមានសម្រាប់ថ្នាក់រៀននេះឡើយ!',
            ], 403);
        }

        $date = $request->filled('date') ? $request->date : ($class->class_date ?: Carbon::today()->toDateString());
        $studentId = $request->student_id;
        $targetStatus = strtolower($request->status);

        if ($targetStatus === 'reset') {
            $existing = Attendance::where('class_id', $class->id)
                ->where('user_id', $studentId)
                ->where('date', $date)
                ->first();

            if ($existing) {
                $oldStatus = $existing->status;
                $existing->delete();
                if ($user) {
                    AttendanceAuditLog::create([
                        'attendance_id' => null,
                        'class_id' => $class->id,
                        'student_id' => $studentId,
                        'changed_by' => $user->id,
                        'old_status' => $oldStatus,
                        'new_status' => 'reset',
                        'note' => 'កំណត់វត្តមានឡើងវិញ',
                    ]);
                }
            }

            return response()->json([
                'status' => true,
                'message' => 'បានកំណត់វត្តមានសិស្សឡើងវិញ (មិនទាន់ស្កេន) ដោយជោគជ័យ!',
                'data' => [
                    'class_id' => $class->id,
                    'student_id' => (int)$studentId,
                    'status' => null,
                    'date' => (string)$date,
                    'scanned_at' => null,
                ],
            ], 200);
        }

        $note = $request->filled('note')
            ? $request->note
            : ($targetStatus === 'present'
                ? 'កែសម្រួលដោយគ្រូ (មករៀន)'
                : ($targetStatus === 'late'
                    ? 'កែសម្រួលដោយគ្រូ (មកយឺត)'
                    : ($targetStatus === 'excused'
                        ? 'កែសម្រួលដោយគ្រូ (មានច្បាប់)'
                        : 'កែសម្រួលដោយគ្រូ (អវត្តមាន)')));

        $scannedAt = in_array($targetStatus, ['absent', 'excused'], true) ? null : Carbon::now();

        $existingBefore = Attendance::where('class_id', $class->id)
            ->where('user_id', $studentId)
            ->where('date', $date)
            ->first();
        $oldStatus = $existingBefore ? $existingBefore->status : null;

        $attendance = Attendance::updateOrCreate(
            [
                'class_id' => $class->id,
                'user_id' => $studentId,
                'date' => $date,
            ],
            [
                'status' => $targetStatus,
                'scanned_at' => $scannedAt,
                'note' => $note,
            ]
        );

        if ($user && $oldStatus !== $targetStatus) {
            AttendanceAuditLog::create([
                'attendance_id' => $attendance->id,
                'class_id' => $class->id,
                'student_id' => $studentId,
                'changed_by' => $user->id,
                'old_status' => $oldStatus,
                'new_status' => $targetStatus,
                'note' => $note,
            ]);
        }

        if ($targetStatus === 'absent') {
            AbsenceWarningService::checkAndWarnForStudents([(int)$studentId], $class);
        }

        return response()->json([
            'status' => true,
            'message' => 'បានកែប្រែវត្តមានសិស្សដោយជោគជ័យ!',
            'data' => [
                'id' => $attendance->id,
                'class_id' => $attendance->class_id,
                'student_id' => $attendance->user_id,
                'status' => $attendance->status,
                'date' => (string)$attendance->date,
                'scanned_at' => $attendance->scanned_at?->toIso8601String(),
                'note' => $attendance->note,
            ],
        ], 200);
    }
}
