<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentNotificationExam extends Model
{
    //
    protected $fillable = [
        'exam_id',
        'notification_id',
    ];
}
