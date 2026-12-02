<?php

namespace Modules\Lesson\Models;

use App\Core\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LessonTopic extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['lesson_id', 'title', 'is_complete', 'completed_on', 'position'];

    protected $casts = ['is_complete' => 'boolean', 'completed_on' => 'date'];

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }
}
