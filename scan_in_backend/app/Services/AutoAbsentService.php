<?php
// Marks active students who did not scan as 'absent' once a dated class session expires.

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClassModel;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class AutoAbsentService
{
    private const CACHE_LOCK_KEY = 'scanin_auto_absent_sync_lock';

    public static function syncExpiredClasses(bool $force = false): int
    {
        if (!$force && !Cache::add(self::CACHE_LOCK_KEY, true, 60)) {
            return 0;
        }

        $now = Carbon::now();
        $today = $now->toDateString();

        $pendingClasses = ClassModel::whereNotNull('class_date')
            ->whereNull('auto_absent_synced_at')
            ->whereDate('class_date', '<=', $today)
            ->get();

        if ($pendingClasses->isEmpty()) {
            return 0;
        }

        $totalInserted = 0;

        foreach ($pendingClasses as $class) {
            $classDateStr = Carbon::parse($class->class_date)->toDateString();

            if ($classDateStr === $today && !$class->isSessionEnded($now)) {
                continue;
            }

            $studentQuery = User::where('role', 'student')
                ->where(function ($q) {
                    $q->whereNull('status')->orWhere('status', 'active');
                });

            if (!empty($class->department)) {
                $studentQuery->where('department', trim((string)$class->department));
            }
            if (!empty($class->year_level)) {
                $studentQuery->where('year_level', (int)$class->year_level);
            }

            $candidates = $studentQuery->get(['id', 'generation']);

            if (!empty($class->generation)) {
                $candidates = $candidates->filter(function ($student) use ($class) {
                    return ClassModel::matchesGeneration($student->generation, $class->generation);
                });
            }

            if ($candidates->isNotEmpty()) {
                $existingUserIds = Attendance::where('class_id', $class->id)
                    ->whereDate('date', $classDateStr)
                    ->pluck('user_id')
                    ->flip();

                $rows = [];
                foreach ($candidates as $student) {
                    if ($existingUserIds->has($student->id)) {
                        continue;
                    }
                    $rows[] = [
                        'class_id' => $class->id,
                        'user_id' => $student->id,
                        'status' => 'absent',
                        'check_in_method' => 'auto',
                        'date' => $classDateStr,
                        'note' => 'Auto-absent (មិនបានស្កេន)',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if (!empty($rows)) {
                    Attendance::insert($rows);
                    $totalInserted += count($rows);
                }
            }

            if ($class->is_qr_active) {
                $class->is_qr_active = false;
            }
            $class->auto_absent_synced_at = $now;
            $class->save();
        }

        return $totalInserted;
    }
}
