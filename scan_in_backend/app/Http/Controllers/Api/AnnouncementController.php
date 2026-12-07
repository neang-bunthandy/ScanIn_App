<?php
// Handles school-wide announcements from Master Admin / Sub-Admin and FCM token registration.

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\ClassModel;
use App\Models\User;
use App\Services\FcmService;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function registerToken(Request $request)
    {
        $request->validate([
            'fcm_token' => 'required|string|max:512',
        ]);

        $user = $request->user();
        $user->fcm_token = trim($request->fcm_token);
        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'បានរក្សាទុក FCM Token ដោយជោគជ័យ!',
        ], 200);
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $allAnnouncements = Announcement::with(['sender:id,name,role', 'targetClass:id,subject_name,user_id'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $readIds = AnnouncementRead::where('user_id', $user->id)
            ->pluck('announcement_id')
            ->toArray();

        $unreadCount = 0;
        $data = [];

        foreach ($allAnnouncements as $a) {
            if ($user && $user->isAcademicAdmin()) {
                if ($a->target_user_id !== null) {
                    continue;
                }
            } elseif ($user) {
                if (!$this->canUserSeeAnnouncement($user, $a)) {
                    continue;
                }
            }

            $isRead = in_array($a->id, $readIds);
            if (!$isRead) {
                $unreadCount++;
            }

            $data[] = [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'target_role' => $a->target_role,
                'target_department' => $a->target_department,
                'target_year_level' => $a->target_year_level,
                'target_class_id' => $a->target_class_id,
                'target_class_name' => $a->targetClass?->subject_name,
                'target_generation' => $a->target_generation,
                'sent_count' => (int)$a->sent_count,
                'sender_name' => $a->sender?->name ?? 'អ្នកគ្រប់គ្រង',
                'sender_role' => $a->sender?->role ?? 'admin',
                'is_read' => $isRead,
                'created_at' => $a->created_at?->toIso8601String(),
            ];
        }

        return response()->json([
            'status' => true,
            'unread_count' => $unreadCount,
            'data' => $data,
        ], 200);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែ Master Admin ឬ Sub-Admin ប៉ុណ្ណោះដែលអាចផ្ញើសេចក្ដីជូនដំណឹងបាន!',
            ], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:200',
            'body' => 'required|string|max:2000',
            'target_role' => 'required|in:all,student,lecturer',
            'target_department' => 'nullable|string|max:255',
            'target_year_level' => 'nullable|integer|min:1|max:5',
            'target_class_id' => 'nullable|integer|exists:classes,id',
            'target_generation' => 'nullable|string|max:100',
        ]);

        $targetClass = null;
        if (!empty($validated['target_class_id'])) {
            $targetClass = ClassModel::find($validated['target_class_id']);
        }

        $targetDept = null;
        $targetYear = null;
        $targetGen = null;

        if ($targetClass !== null) {
            if (!empty($targetClass->department)) {
                $targetDept = trim((string)$targetClass->department);
            }
            if ($targetClass->year_level !== null) {
                $targetYear = (int)$targetClass->year_level;
            }
            if (!empty($targetClass->generation)) {
                $targetGen = ClassModel::normalizeGeneration((string)$targetClass->generation);
            }
        } else {
            if (isset($validated['target_department']) && trim($validated['target_department']) !== '') {
                $targetDept = trim($validated['target_department']);
            }
            if (isset($validated['target_year_level'])) {
                $targetYear = (int)$validated['target_year_level'];
            }
            if (isset($validated['target_generation']) && trim($validated['target_generation']) !== '') {
                $targetGen = ClassModel::normalizeGeneration($validated['target_generation']);
            }
        }

        $announcement = Announcement::create([
            'user_id' => $user->id,
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
            'target_role' => $validated['target_role'],
            'target_department' => $targetDept,
            'target_year_level' => $targetYear,
            'target_class_id' => $targetClass?->id,
            'target_generation' => $targetGen,
            'sent_count' => 0,
        ]);

        $usersWithTokens = User::whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '')
            ->get();

        $tokens = [];
        foreach ($usersWithTokens as $recipient) {
            $status = strtolower(trim((string)($recipient->status ?? 'active')));
            if ($status !== '' && $status !== 'active') {
                continue;
            }

            if ($this->shouldUserReceivePush($recipient, $validated['target_role'], $targetClass, $targetDept, $targetYear, $targetGen)) {
                $tokens[] = $recipient->fcm_token;
            }
        }

        $sentCount = FcmService::sendToTokens(
            $tokens,
            $announcement->title,
            $announcement->body,
            [
                'type' => 'announcement',
                'announcement_id' => (string)$announcement->id,
            ]
        );

        $announcement->sent_count = $sentCount;
        $announcement->save();

        return response()->json([
            'status' => true,
            'message' => 'បានផ្ញើសេចក្ដីជូនដំណឹងដោយជោគជ័យ!',
            'data' => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'target_role' => $announcement->target_role,
                'target_department' => $announcement->target_department,
                'target_year_level' => $announcement->target_year_level,
                'target_class_id' => $announcement->target_class_id,
                'target_class_name' => $targetClass?->subject_name,
                'target_generation' => $announcement->target_generation,
                'sent_count' => $sentCount,
                'sender_name' => $user->name,
                'sender_role' => $user->role,
                'created_at' => $announcement->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function markRead(Request $request, $id)
    {
        $announcement = Announcement::find($id);
        if (!$announcement) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញសេចក្ដីជូនដំណឹងនេះទេ!',
            ], 404);
        }

        AnnouncementRead::firstOrCreate(
            [
                'announcement_id' => $announcement->id,
                'user_id' => $request->user()->id,
            ],
            [
                'read_at' => now(),
            ]
        );

        return response()->json([
            'status' => true,
            'message' => 'បានសម្គាល់ថាអានរួច',
        ], 200);
    }

    public function markAllRead(Request $request)
    {
        $user = $request->user();
        $ids = Announcement::pluck('id');
        foreach ($ids as $aid) {
            AnnouncementRead::firstOrCreate(
                [
                    'announcement_id' => $aid,
                    'user_id' => $user->id,
                ],
                [
                    'read_at' => now(),
                ]
            );
        }

        return response()->json([
            'status' => true,
            'message' => 'បានសម្គាល់ថាអានទាំងអស់រួចរាល់',
        ], 200);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !$user->isAcademicAdmin()) {
            return response()->json([
                'status' => false,
                'message' => 'មានតែ Master Admin ឬ Sub-Admin ប៉ុណ្ណោះដែលអាចលុបសេចក្ដីជូនដំណឹងបាន!',
            ], 403);
        }

        $announcement = Announcement::find($id);
        if (!$announcement) {
            return response()->json([
                'status' => false,
                'message' => 'រកមិនឃើញសេចក្ដីជូនដំណឹងនេះទេ!',
            ], 404);
        }

        $announcement->delete();

        return response()->json([
            'status' => true,
            'message' => 'បានលុបសេចក្ដីជូនដំណឹងដោយជោគជ័យ!',
        ], 200);
    }

    private function canUserSeeAnnouncement(User $user, Announcement $a): bool
    {
        if ($a->target_user_id !== null) {
            return (int)$user->id === (int)$a->target_user_id;
        }

        $role = strtolower(trim((string)$user->role));

        if ($a->target_role !== 'all' && $a->target_role !== $role) {
            return false;
        }

        if ($role === 'lecturer') {
            if ($a->target_class_id !== null) {
                return $a->targetClass !== null && (int)$a->targetClass->user_id === (int)$user->id;
            }
            if (!empty($a->target_department)) {
                return trim((string)$user->department) === trim((string)$a->target_department);
            }
            return true;
        }

        // Student check
        if (!empty($a->target_department)) {
            if (trim((string)$user->department) !== trim((string)$a->target_department)) {
                return false;
            }
        }

        if ($a->target_year_level !== null) {
            if ((int)$user->year_level !== (int)$a->target_year_level) {
                return false;
            }
        }

        if (!empty($a->target_generation)) {
            if (!ClassModel::matchesGeneration($user->generation, $a->target_generation)) {
                return false;
            }
        }

        return true;
    }

    private function shouldUserReceivePush(
        User $recipient,
        string $targetRole,
        ?ClassModel $targetClass,
        ?string $targetDept,
        ?int $targetYear,
        ?string $targetGen
    ): bool {
        $role = strtolower(trim((string)$recipient->role));

        if ($role !== 'student' && $role !== 'lecturer') {
            return false;
        }

        if ($targetRole !== 'all' && $targetRole !== $role) {
            return false;
        }

        if ($targetClass !== null) {
            if ($role === 'lecturer') {
                return (int)$recipient->id === (int)$targetClass->user_id;
            }
        }

        if ($targetDept !== null && trim((string)$recipient->department) !== $targetDept) {
            return false;
        }

        if ($role === 'student') {
            if ($targetYear !== null && (int)$recipient->year_level !== $targetYear) {
                return false;
            }
            if ($targetGen !== null && !ClassModel::matchesGeneration($recipient->generation, $targetGen)) {
                return false;
            }
        }

        return true;
    }
}
