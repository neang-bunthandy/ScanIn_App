<?php
// User Eloquent model (Admin, Sub-Admin, Lecturer, Student).

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{

    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'latin_name',
        'email',
        'password',
        'must_change_password',
        'role',
        'student_code',
        'gender',
        'date_of_birth',
        'staff_id',
        'department',
        'generation',
        'intake_year',
        'year_level',
        'shift',
        'status',
        'phone',
        'avatar_url',
        'device_id',
        'fcm_token',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'avatar_data',
        'avatar_mime',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->student_code !== null) {
                $cleanCode = trim((string) ClassModel::toArabicDigits((string) $user->student_code));
                $user->student_code = $cleanCode !== '' ? strtoupper($cleanCode) : null;
            }
            if ($user->staff_id !== null) {
                $cleanStaff = trim((string) ClassModel::toArabicDigits((string) $user->staff_id));
                $user->staff_id = $cleanStaff !== '' ? $cleanStaff : null;
            }
            if ($user->generation !== null) {
                $user->generation = ClassModel::normalizeGeneration((string) $user->generation);
            }
            if ($user->intake_year !== null) {
                $cleanIntake = trim((string) ClassModel::toArabicDigits((string) $user->intake_year));
                $user->intake_year = $cleanIntake !== '' ? $cleanIntake : null;
            }
            if ($user->phone !== null) {
                $cleanPhone = trim((string) ClassModel::toArabicDigits((string) $user->phone));
                $user->phone = $cleanPhone !== '' ? $cleanPhone : null;
            }
            if ($user->date_of_birth !== null) {
                $cleanDob = trim((string) ClassModel::toArabicDigits((string) $user->date_of_birth));
                $user->date_of_birth = $cleanDob !== '' ? $cleanDob : null;
            }
            if ($user->year_level !== null && !is_int($user->year_level)) {
                $yearStr = (string) ClassModel::toArabicDigits((string) $user->year_level);
                if (preg_match('/(\d+)/', $yearStr, $matches)) {
                    $user->year_level = (int) $matches[1];
                }
            }
            if ($user->shift !== null) {
                $user->shift = ClassModel::normalizeShift((string) $user->shift);
            }
        });
    }

    public function classes()
    {
        return $this->hasMany(ClassModel::class, 'user_id');
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'user_id');
    }

    public function isMasterAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isAcademicAdmin(): bool
    {
        return in_array($this->role, ['admin', 'sub_admin']);
    }
}
