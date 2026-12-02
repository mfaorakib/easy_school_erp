<?php

namespace Modules\AcademicCore\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\AcademicCore\Models\Concerns\CareRecord;
use Modules\Documents\Services\DocumentService;

/** A person to call in an emergency and / or who may collect the student from school. */
class StudentContact extends Model
{
    use CareRecord;

    protected $fillable = [
        'student_id', 'name', 'relation', 'phone', 'alt_phone', 'address', 'is_emergency', 'can_pickup',
        'priority', 'id_no', 'photo', 'notes', 'recorded_by',
    ];

    protected $casts = ['is_emergency' => 'boolean', 'can_pickup' => 'boolean', 'priority' => 'integer'];

    public function careLoggableColumns(): array
    {
        return ['name', 'relation', 'is_emergency', 'can_pickup', 'priority'];
    }

    public function careLabel(): string
    {
        return $this->name.' ('.$this->relation.')';
    }

    public function photoUrl(): ?string
    {
        return DocumentService::media($this->photo);
    }

    /** The phone number(s) to show on one line. */
    public function phones(): string
    {
        return trim($this->phone.($this->alt_phone ? ' / '.$this->alt_phone : ''));
    }
}
