<?php

namespace Modules\FrontOffice\Models;

use App\Core\Concerns\BelongsToAcademicYear;
use App\Core\Concerns\LogsActivity;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A postal dispatch or receive record. Year-scoped. */
class PostalRecord extends Model
{
    use BelongsToAcademicYear, LogsActivity, SoftDeletes;

    public const TYPE_DISPATCH = 'dispatch';

    public const TYPE_RECEIVE = 'receive';

    protected $fillable = [
        'type', 'title', 'party', 'reference_no', 'address',
        'postal_date', 'note', 'attachment_path', 'academic_year_id',
    ];

    protected $casts = ['postal_date' => 'date'];

    /** The authorised route that streams the attachment (never a /storage URL). */
    public function attachmentUrl(): ?string
    {
        return filled($this->attachment_path) ? route('frontoffice.postal.attachment', $this) : null;
    }

    public function attachmentName(): string
    {
        return PrivateFile::nameFor($this->title, $this->attachment_path, 'postal');
    }

    public function scopeType($q, string $type)
    {
        return $q->where('type', $type);
    }
}
