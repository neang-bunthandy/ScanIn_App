<?php
// Announcement model for Master Admin / Sub-Admin school broadcasts.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'body',
        'target_role',
        'target_department',
        'target_year_level',
        'target_class_id',
        'target_generation',
        'sent_count',
    ];

    protected $casts = [
        'target_year_level' => 'integer',
        'target_class_id' => 'integer',
        'sent_count' => 'integer',
    ];

    public function sender()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function targetClass()
    {
        return $this->belongsTo(ClassModel::class, 'target_class_id');
    }

    public function reads()
    {
        return $this->hasMany(AnnouncementRead::class, 'announcement_id');
    }
}
