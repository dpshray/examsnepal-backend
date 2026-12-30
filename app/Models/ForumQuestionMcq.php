<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ForumQuestionMcq extends Model
{
    //
    protected $fillable = [
        'forum_question_id',
        'option',
        'is_correct',
    ];
    public function forum_question()
    {
        return $this->belongsTo(ForumQuestion::class);
    }
    public function answers()
    {
        return $this->hasMany(
            ForumAnswer::class,
            'forum_question_mcqs'
        );
    }
}
