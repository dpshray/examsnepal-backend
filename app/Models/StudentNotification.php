<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentNotification extends Model
{
    //
    protected $fillable = [
        'student_profile_id',
        'title',
        'body',
        'type',
        'is_read',
        'exam_id'
    ];

    public function reads()
    {
        return $this->hasMany(StudentNotificationRead::class);
    }

    function exam()
    {
        return $this->belongsTo(Exam::class);
    }
    public function exams()
    {
        return $this->belongsToMany(
            ExamType::class,
            'student_notification_exams',
            'notification_id',
            'exam_id'
        );
    }
}
