<?php
// LeaveRequest Eloquent model for student leave applications.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequest extends Model
{
    protected $fillable = [
        'user_id',
        'class_id',
        'leave_date',
        'reason',
        'attachment_url',
        'attachment_data',
        'attachment_mime',
        'status',
        'reviewed_by',
        'review_note',
        'reviewed_at',
    ];

    protected $hidden = [
        'attachment_data',
        'attachment_mime',
    ];

    protected $casts = [
        'leave_date' => 'date:Y-m-d',
        'reviewed_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function classModel()
    {
        return $this->belongsTo(ClassModel::class, 'class_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
