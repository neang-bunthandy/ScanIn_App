<?php
// Handles student leave requests, optional photo attachments, and lecturer/admin approvals.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\AttendanceAuditLog;
use App\Models\ClassModel;
use App\Models\LeaveRequest;
use App\Services\FcmService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class LeaveRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = LeaveRequest::with([
            'student:id,name,latin_name,student_code,department,year_level,generation',
            'classModel:id,user_id,subject_name,subject_code,room,time',
            'reviewer:id,name,role',
        ])->orderByDesc('created_at')->orderByDesc('id');

        if ($user->role === 'student') {
            $query->where('user_id', $user->id);
        } elseif ($user->role === 'lecturer') {
            $lecturerClassIds = ClassModel::where('user_id', $user->id)->pluck('id')->toArray();
            $query->whereIn('class_id', $lecturerClassIds);
        }

        if ($request->filled('status')) {
            $status = trim((string)$request->input('status'));
            if (in_array($status, ['pending', 'approved', 'rejected'])) {
                $query->where('status', $status);
            }
        }

        $paginator = null;
        if ($request->has('per_page') || $request->has('page') || $request->boolean('paginate')) {
            $perPage = (int) $request->input('per_page', 30);
            if ($perPage < 1) {
                $perPage = 30;
            }
            if ($perPage > 100) {
                $perPage = 100;
            }
            $paginator = $query->paginate($perPage);
            $items = $paginator->items();
        } else {
            $items = $query->limit(150)->get();
        }

        $data = [];

        foreach ($items as $item) {
            $data[] = $this->formatLeaveRequest($item);
        }

        $response = [
            'status' => true,
            'data' => $data,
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
        $user = $request->user();
        if (!$user || $user->role !== 'student') {
            return response()->json([
                'status' => false,
                'message' => 'មានតែសិស្សប៉ុណ្ណោះដែលអាចដាក់ពាក្យសុំច្បាប់បាន!',
            ], 403);
        }

        $validated = $request->validate([
            'class_id' => 'required|integer|exists:classes,id',
            'leave_date' => 'required|date',
            'reason' => 'required|string|max:1000',
            'attachment' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $class = ClassModel::with('lecturer:id,name,fcm_token')->find($validated['class_id']);
        $leaveDate = Carbon::parse($validated['leave_date'])->toDateString();

        $duplicate = LeaveRequest::where('user_id', $user->id)
            ->where('class_id', $class->id)
            ->whereDate('leave_date', $leaveDate)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($duplicate) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកបានដាក់ពាក្យសុំច្បាប់សម្រាប់ថ្នាក់ និងថ្ងៃនេះរួចហើយ!',
            ], 422);
        }

        $attachmentUrl = null;
        $attachmentData = null;
        $attachmentMime = null;
        if ($request->hasFile('attachment')) {
            $uploadedFile = $request->file('attachment');
            $path = $uploadedFile->store('leave_attachments', 'public');
            $attachmentUrl = '/storage/' . $path;
            $rawBytes = @file_get_contents($uploadedFile->getRealPath());
            if ($rawBytes !== false) {
                $attachmentData = base64_encode($rawBytes);
                $attachmentMime = $uploadedFile->getMimeType() ?: 'image/jpeg';
            }
        }

        $leaveRequest = LeaveRequest::create([
            'user_id' => $user->id,
            'class_id' => $class->id,
            'leave_date' => $leaveDate,
            'reason' => trim($validated['reason']),
            'attachment_url' => $attachmentUrl,
            'attachment_data' => $attachmentData,
            'attachment_mime' => $attachmentMime,
            'status' => 'pending',
        ]);

        $leaveRequest->load([
            'student:id,name,latin_name,student_code,department,year_level,generation',
            'classModel:id,user_id,subject_name,subject_code,room,time',
            'reviewer:id,name,role',
        ]);

        // Notify lecturer via FCM if available
        if ($class->lecturer && !empty($class->lecturer->fcm_token)) {
            FcmService::sendToTokens(
                [$class->lecturer->fcm_token],
                'មានសំណើសុំច្បាប់ថ្មី',
                $user->name . ' សុំច្បាប់ថ្នាក់ ' . $class->subject_name . ' (' . $leaveDate . ')',
                [
                    'type' => 'leave_request',
                    'leave_request_id' => (string)$leaveRequest->id,
                ]
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'បានដាក់ពាក្យសុំច្បាប់ដោយជោគជ័យ!',
            'data' => $this->formatLeaveRequest($leaveRequest),
        ], 201);
    }

    public function review(Request $request, $id)
    {
        $user = $request->user();
        $leaveRequest = LeaveRequest::with(['student:id,name,fcm_token', 'classModel'])->find($id);

        if (!$leaveRequest) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញសំណើសុំច្បាប់នេះទេ!',
            ], 404);
        }

        $isAdmin = $user && $user->isAcademicAdmin();
        $isClassLecturer = $user && $user->role === 'lecturer' && $leaveRequest->classModel && (int)$leaveRequest->classModel->user_id === (int)$user->id;

        if (!$isAdmin && !$isClassLecturer) {
            return response()->json([
                'status' => false,
                'message' => 'អ្នកគ្មានសិទ្ធិអនុម័តសំណើសុំច្បាប់នេះឡើយ!',
            ], 403);
        }

        $validated = $request->validate([
            'status' => 'required|in:approved,rejected',
            'review_note' => 'nullable|string|max:500',
        ]);

        $leaveRequest->status = $validated['status'];
        $leaveRequest->reviewed_by = $user->id;
        $leaveRequest->review_note = isset($validated['review_note']) ? trim($validated['review_note']) : null;
        $leaveRequest->reviewed_at = now();
        $leaveRequest->save();

        $leaveDate = Carbon::parse($leaveRequest->leave_date)->toDateString();

        // Automatically mark attendance as 'excused' when approved
        if ($validated['status'] === 'approved') {
            $attendance = Attendance::where('class_id', $leaveRequest->class_id)
                ->where('user_id', $leaveRequest->user_id)
                ->whereDate('date', $leaveDate)
                ->first();

            $noteText = 'មានច្បាប់៖ ' . $leaveRequest->reason;
            if (mb_strlen($noteText) > 250) {
                $noteText = mb_substr($noteText, 0, 247) . '...';
            }

            $oldStatus = $attendance ? $attendance->status : null;

            if ($attendance) {
                $attendance->status = 'excused';
                $attendance->note = $noteText;
                $attendance->save();
            } else {
                $attendance = Attendance::create([
                    'class_id' => $leaveRequest->class_id,
                    'user_id' => $leaveRequest->user_id,
                    'status' => 'excused',
                    'check_in_method' => 'manual',
                    'date' => $leaveDate,
                    'note' => $noteText,
                ]);
            }

            if ($oldStatus !== 'excused') {
                AttendanceAuditLog::create([
                    'attendance_id' => $attendance->id,
                    'class_id' => $leaveRequest->class_id,
                    'student_id' => $leaveRequest->user_id,
                    'changed_by' => $user->id,
                    'old_status' => $oldStatus,
                    'new_status' => 'excused',
                    'note' => $noteText,
                ]);
            }
        }

        // Notify student via FCM if available
        if ($leaveRequest->student && !empty($leaveRequest->student->fcm_token)) {
            $subjectName = $leaveRequest->classModel ? $leaveRequest->classModel->subject_name : '';
            if ($validated['status'] === 'approved') {
                $pushTitle = 'សំណើសុំច្បាប់ត្រូវបានអនុញ្ញាត';
                $pushBody = 'ច្បាប់ឈប់សម្រាកថ្នាក់ ' . $subjectName . ' (' . $leaveDate . ') ត្រូវបានអនុម័ត!';
            } else {
                $pushTitle = 'សំណើសុំច្បាប់ត្រូវបានបដិសេធ';
                $pushBody = 'ច្បាប់ឈប់សម្រាកថ្នាក់ ' . $subjectName . ' (' . $leaveDate . ') មិនត្រូវបានអនុម័តទេ។';
            }

            FcmService::sendToTokens(
                [$leaveRequest->student->fcm_token],
                $pushTitle,
                $pushBody,
                [
                    'type' => 'leave_review',
                    'leave_request_id' => (string)$leaveRequest->id,
                ]
            );
        }

        $leaveRequest->load([
            'student:id,name,latin_name,student_code,department,year_level,generation',
            'classModel:id,user_id,subject_name,subject_code,room,time',
            'reviewer:id,name,role',
        ]);

        return response()->json([
            'status' => true,
            'message' => $validated['status'] === 'approved'
                ? 'បានអនុញ្ញាតសំណើសុំច្បាប់ និងកត់ជា «មានច្បាប់» ដោយជោគជ័យ!'
                : 'បានបដិសេធសំណើសុំច្បាប់រួចរាល់!',
            'data' => $this->formatLeaveRequest($leaveRequest),
        ], 200);
    }

    private function formatLeaveRequest(LeaveRequest $item): array
    {
        return [
            'id' => $item->id,
            'user_id' => $item->user_id,
            'student_name' => $item->student?->name ?? '',
            'student_latin_name' => $item->student?->latin_name,
            'student_code' => $item->student?->student_code,
            'department' => $item->student?->department,
            'year_level' => $item->student?->year_level,
            'class_id' => $item->class_id,
            'class_name' => $item->classModel?->subject_name ?? '',
            'subject_code' => $item->classModel?->subject_code ?? '',
            'leave_date' => $item->leave_date ? Carbon::parse($item->leave_date)->toDateString() : '',
            'reason' => $item->reason,
            'attachment_url' => $item->attachment_url,
            'status' => $item->status,
            'reviewed_by' => $item->reviewed_by,
            'reviewer_name' => $item->reviewer?->name,
            'review_note' => $item->review_note,
            'reviewed_at' => $item->reviewed_at?->toIso8601String(),
            'created_at' => $item->created_at?->toIso8601String(),
        ];
    }
}
