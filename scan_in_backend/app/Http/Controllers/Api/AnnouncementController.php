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

        $query = Announcement::with(['sender:id,name,role', 'targetClass:id,subject_name,user_id'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($user && !$user->isAcademicAdmin()) {
            $role = strtolower(trim((string)$user->role));
            $dept = trim((string)($user->department ?? ''));
            $yearLevel = $user->year_level !== null ? (int)$user->year_level : null;
            $gen = trim((string)($user->generation ?? ''));

            $query->where(function ($q) use ($role) {
                $q->where('target_role', 'all')
                  ->orWhere('target_role', $role);
            });

            if ($role === 'lecturer') {
                $query->where(function ($q) use ($user, $dept) {
                    $q->where(function ($q2) use ($dept) {
                        $q2->whereNull('target_class_id')
                           ->where(function ($qd) use ($dept) {
                               $qd->whereNull('target_department')
                                  ->orWhere('target_department', '');
                               if ($dept !== '') {
                                   $qd->orWhere('target_department', $dept);
                               }
                           });
                    })->orWhereHas('targetClass', function ($qc) use ($user) {
                        $qc->where('user_id', $user->id);
                    });
                });
            } else {
                $query->where(function ($q) use ($dept) {
                    $q->whereNull('target_department')
                      ->orWhere('target_department', '');
                    if ($dept !== '') {
                        $q->orWhere('target_department', $dept);
                    }
                });

                $query->where(function ($q) use ($yearLevel) {
                    $q->whereNull('target_year_level');
                    if ($yearLevel !== null) {
                        $q->orWhere('target_year_level', $yearLevel);
                    }
                });

                $query->where(function ($q) use ($gen) {
                    $q->whereNull('target_generation')
                      ->orWhere('target_generation', '');
                    if ($gen !== '') {
                        $q->orWhere('target_generation', $gen);
                        $genNum = ClassModel::extractGenNumber($gen);
                        if ($genNum !== null) {
                            $khmerNum = str_replace(
                                ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
                                ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'],
                                (string)$genNum
                            );
                            $q->orWhere('target_generation', 'like', "%{$genNum}%")
                              ->orWhere('target_generation', 'like', "%{$khmerNum}%");
                        }
                    }
                });
            }
        }

        $announcements = $query->limit(100)->get();
        $readIds = AnnouncementRead::where('user_id', $user->id)
            ->whereIn('announcement_id', $announcements->pluck('id'))
            ->pluck('announcement_id')
            ->flip();

        $unreadCount = 0;
        $data = $announcements->map(function ($a) use ($readIds, &$unreadCount) {
            $isRead = $readIds->has($a->id);
            if (!$isRead) {
                $unreadCount++;
            }
            return [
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
        })->values();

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
            'target_year_level' => 'nullable|integer|min:1|max:12',
            'target_class_id' => 'nullable|integer|exists:classes,id',
            'target_generation' => 'nullable|string|max:100',
        ]);

        $targetClass = !empty($validated['target_class_id'])
            ? ClassModel::find($validated['target_class_id'])
            : null;

        $targetDept = $targetClass
            ? ($targetClass->department ?: null)
            : (isset($validated['target_department']) && trim($validated['target_department']) !== ''
                ? trim($validated['target_department'])
                : null);
        $targetYear = $targetClass
            ? ($targetClass->year_level !== null ? (int)$targetClass->year_level : null)
            : ($validated['target_year_level'] ?? null);
        $targetGen = $targetClass
            ? ($targetClass->generation ? trim((string)$targetClass->generation) : null)
            : (isset($validated['target_generation']) && trim($validated['target_generation']) !== ''
                ? trim($validated['target_generation'])
                : null);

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

        $recipientQuery = User::whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'active');
            });

        $applyGenFilter = function ($q) use ($targetGen) {
            $genNum = ClassModel::extractGenNumber($targetGen);
            $q->where('generation', $targetGen);
            if ($genNum !== null) {
                $khmerNum = str_replace(
                    ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
                    ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'],
                    (string)$genNum
                );
                $q->orWhere('generation', 'like', "%{$genNum}%")
                  ->orWhere('generation', 'like', "%{$khmerNum}%");
            }
        };

        if ($targetClass) {
            $recipientQuery->where(function ($q) use ($validated, $targetClass, $targetDept, $targetYear, $targetGen, $applyGenFilter) {
                if (in_array($validated['target_role'], ['all', 'student'], true)) {
                    $q->orWhere(function ($qs) use ($targetDept, $targetYear, $targetGen, $applyGenFilter) {
                        $qs->where('role', 'student');
                        if ($targetDept !== null) {
                            $qs->where('department', $targetDept);
                        }
                        if ($targetYear !== null) {
                            $qs->where('year_level', (int)$targetYear);
                        }
                        if ($targetGen !== null) {
                            $qs->where($applyGenFilter);
                        }
                    });
                }
                if (in_array($validated['target_role'], ['all', 'lecturer'], true) && $targetClass->user_id) {
                    $q->orWhere('id', $targetClass->user_id);
                }
            });
        } else {
            if ($validated['target_role'] === 'all') {
                $recipientQuery->whereIn('role', ['student', 'lecturer']);
            } else {
                $recipientQuery->where('role', $validated['target_role']);
            }

            if ($targetDept !== null) {
                $recipientQuery->where('department', $targetDept);
            }
            if ($targetYear !== null) {
                $recipientQuery->where('year_level', (int)$targetYear);
            }
            if ($targetGen !== null) {
                $recipientQuery->where($applyGenFilter);
            }
        }

        $tokens = $recipientQuery->pluck('fcm_token')->all();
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
}
