<?php

namespace Modules\QuestionBank\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QbQuestionOption extends Model
{
    protected $fillable = ['qb_question_id', 'option_text', 'is_correct', 'position'];

    protected $casts = [
        'is_correct' => 'boolean',
        'position'   => 'integer',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(QbQuestion::class, 'qb_question_id');
    }
}
