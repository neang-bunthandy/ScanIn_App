<?php
// ClassModel Eloquent model and generation matching helpers.

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClassModel extends Model
{
    use HasFactory;

    protected $table = 'classes';

    protected $fillable = [
        'user_id',
        'subject_name',
        'subject_code',
        'department',
        'generation',
        'year_level',
        'shift',
        'room',
        'day_of_week',
        'time',
        'class_date',
        'semester',
        'academic_year',
        'student_count',
        'completed_sessions',
        'total_sessions',
        'description',
        'is_qr_active',
        'qr_token',
        'previous_qr_token',
        'qr_rotated_at',
        'auto_absent_synced_at',
    ];

    protected $casts = [
        'is_qr_active' => 'boolean',
        'class_date' => 'date:Y-m-d',
        'qr_rotated_at' => 'datetime',
        'auto_absent_synced_at' => 'datetime',
        'student_count' => 'integer',
        'completed_sessions' => 'integer',
        'total_sessions' => 'integer',
    ];

    public function lecturer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected static function booted(): void
    {
        static::saving(function (ClassModel $classModel) {
            if ($classModel->subject_code !== null) {
                $classModel->subject_code = strtoupper(trim((string) self::toArabicDigits((string) $classModel->subject_code)));
            }
            if ($classModel->generation !== null) {
                $classModel->generation = self::normalizeGeneration((string) $classModel->generation);
            }
            if ($classModel->room !== null) {
                $classModel->room = self::toArabicDigits(trim((string) $classModel->room));
            }
            if ($classModel->time !== null) {
                $classModel->time = self::toArabicDigits(trim((string) $classModel->time));
            }
            if ($classModel->semester !== null) {
                $classModel->semester = self::toArabicDigits(trim((string) $classModel->semester));
            }
            if ($classModel->academic_year !== null) {
                $classModel->academic_year = self::toArabicDigits(trim((string) $classModel->academic_year));
            }
            if ($classModel->year_level !== null && !is_int($classModel->year_level)) {
                $yearStr = (string) self::toArabicDigits((string) $classModel->year_level);
                if (preg_match('/(\d+)/', $yearStr, $matches)) {
                    $classModel->year_level = (int) $matches[1];
                }
            }
            if ($classModel->shift !== null) {
                $classModel->shift = self::normalizeShift((string) $classModel->shift);
            }
        });
    }

    public static function toArabicDigits(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $khmer = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];
        $arabic = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace($khmer, $arabic, $value);
    }

    public static function normalizeGeneration(?string $gen): ?string
    {
        if ($gen === null) {
            return null;
        }
        $clean = trim($gen);
        if ($clean === '') {
            return null;
        }
        return self::toArabicDigits($clean);
    }

    public static function extractGenNumber(?string $gen): ?int
    {
        if (!$gen) return null;
        $khmer = ['០', '១', '២', '៣', '៤', '៥', '៦', '៧', '៨', '៩'];
        $arabic = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $arabicStr = str_replace($khmer, $arabic, $gen);
        if (preg_match('/\b(\d+)\b/', $arabicStr, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    public static function matchesGeneration(?string $genA, ?string $genB): bool
    {
        $a = trim((string)($genA ?? ''));
        $b = trim((string)($genB ?? ''));
        if ($a === '' || $b === '') return true;
        if ($a === $b) return true;
        $numA = self::extractGenNumber($a);
        $numB = self::extractGenNumber($b);
        if ($numA !== null && $numB !== null) {
            return $numA === $numB;
        }
        return false;
    }

    public static function normalizeShift(?string $shift): ?string
    {
        if ($shift === null) {
            return null;
        }
        $clean = strtolower(trim($shift));
        if ($clean === '') {
            return null;
        }

        if (
            $clean === 'weekend' ||
            str_contains($clean, 'weekend') ||
            str_contains($clean, 'sat') ||
            str_contains($clean, 'sun') ||
            str_contains($clean, 'សៅរ៍') ||
            str_contains($clean, 'អាទិត្យ') ||
            str_contains($clean, 'ចុងសប្តាហ៍')
        ) {
            return 'weekend';
        }

        if (
            $clean === 'weekday_morning' ||
            $clean === 'morning' ||
            str_contains($clean, 'morning') ||
            str_contains($clean, 'ព្រឹក')
        ) {
            return 'weekday_morning';
        }

        if (
            $clean === 'weekday_afternoon' ||
            $clean === 'afternoon' ||
            str_contains($clean, 'afternoon') ||
            str_contains($clean, 'រសៀល')
        ) {
            return 'weekday_afternoon';
        }

        if (
            $clean === 'weekday_evening' ||
            $clean === 'evening' ||
            $clean === 'night' ||
            str_contains($clean, 'evening') ||
            str_contains($clean, 'night') ||
            str_contains($clean, 'យប់') ||
            str_contains($clean, 'ល្ងាច')
        ) {
            return 'weekday_evening';
        }

        return null;
    }

    public static function shiftLabel(?string $shift): string
    {
        $norm = self::normalizeShift($shift);
        if ($norm === 'weekday_morning') {
            return 'ចន្ទ–សុក្រ (ព្រឹក)';
        }
        if ($norm === 'weekday_afternoon') {
            return 'ចន្ទ–សុក្រ (រសៀល)';
        }
        if ($norm === 'weekday_evening') {
            return 'ចន្ទ–សុក្រ (យប់)';
        }
        if ($norm === 'weekend') {
            return 'សៅរ៍–អាទិត្យ';
        }
        return '';
    }

    public static function matchesShift(?string $studentShift, ?string $classShift): bool
    {
        $normClass = self::normalizeShift($classShift);
        if ($normClass === null) {
            return true;
        }
        $normStudent = self::normalizeShift($studentShift);
        if ($normStudent === null) {
            return false;
        }
        return $normStudent === $normClass;
    }

    public function getDurationHours(): float
    {
        $bounds = $this->parseTimeBounds();
        if ($bounds !== null) {
            $minutes = $bounds['start']->diffInMinutes($bounds['end']);
            if ($minutes > 0) {
                return round($minutes / 60.0, 2);
            }
        }
        if ($this->shift === 'weekend') {
            return 3.0;
        }
        return 1.5;
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'class_id');
    }

    /**
     * Parse start and end Carbon timestamps for this class's `time` string (e.g. "07:00 - 08:30") on $dateStr.
     *
     * @return array{start: \Carbon\Carbon, end: \Carbon\Carbon}|null
     */
    public function parseTimeBounds(?string $dateStr = null): ?array
    {
        $raw = trim((string)($this->time ?? ''));
        if ($raw === '') {
            return null;
        }

        if (!preg_match_all('/(\d{1,2}):(\d{2})\s*(AM|PM|am|pm)?/', $raw, $matches, PREG_SET_ORDER)) {
            return null;
        }

        $baseDate = $dateStr ?: \Carbon\Carbon::today()->toDateString();

        $toCarbon = function (array $m) use ($baseDate): \Carbon\Carbon {
            $hour = (int)$m[1];
            $minute = (int)$m[2];
            $ampm = isset($m[3]) ? strtoupper(trim($m[3])) : '';
            if ($ampm === 'PM' && $hour < 12) {
                $hour += 12;
            } elseif ($ampm === 'AM' && $hour === 12) {
                $hour = 0;
            }
            return \Carbon\Carbon::createFromFormat('Y-m-d H:i', sprintf('%s %02d:%02d', $baseDate, $hour, $minute));
        };

        try {
            $start = $toCarbon($matches[0]);
            $end = isset($matches[1]) ? $toCarbon($matches[1]) : $start->copy()->addMinutes(90);
            if ($end->lte($start)) {
                $end->addDay();
            }
            return ['start' => $start, 'end' => $end];
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Returns true if the class's scheduled date is in the past OR today's session end time has passed.
     */
    public function isSessionEnded(?\Carbon\Carbon $now = null): bool
    {
        $now = $now ?? \Carbon\Carbon::now();
        $today = $now->copy()->startOfDay();

        if (!empty($this->class_date)) {
            $sessionDay = \Carbon\Carbon::parse($this->class_date)->startOfDay();
            if ($sessionDay->lt($today)) {
                return true;
            }
            if ($sessionDay->gt($today)) {
                return false;
            }
        }

        $bounds = $this->parseTimeBounds($now->toDateString());
        if ($bounds !== null && $now->gt($bounds['end'])) {
            return true;
        }

        return false;
    }

    /**
     * Returns a Khmer error message if it is too early to open QR or scan (more than $earlyMinutes before start, or future date).
     */
    public function tooEarlyMessage(?\Carbon\Carbon $now = null, int $earlyMinutes = 15): ?string
    {
        $now = $now ?? \Carbon\Carbon::now();
        $today = $now->copy()->startOfDay();

        if (!empty($this->class_date)) {
            $sessionDay = \Carbon\Carbon::parse($this->class_date)->startOfDay();
            if ($sessionDay->gt($today)) {
                return 'មិនទាន់ដល់ថ្ងៃរៀនទេ (ថ្ងៃទី ' . $sessionDay->toDateString() . ')!';
            }
        }

        $bounds = $this->parseTimeBounds($now->toDateString());
        if ($bounds !== null && $now->lt($bounds['start']->copy()->subMinutes($earlyMinutes))) {
            return 'មិនទាន់ដល់ម៉ោងរៀនទេ (' . $this->time . ')! អាចបើក ឬស្កេន QR បានមុនម៉ោងចូលរៀន ' . $earlyMinutes . ' នាទី។';
        }

        return null;
    }
}
