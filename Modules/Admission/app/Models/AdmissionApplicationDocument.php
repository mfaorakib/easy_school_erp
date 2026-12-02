<?php

namespace Modules\Admission\Models;

use App\Core\Concerns\LogsActivity;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\AcademicCore\Models\DocumentType;

/** A document uploaded with a still-pending public application (see AdmissionApplication::documents()). */
class AdmissionApplicationDocument extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = ['admission_application_id', 'document_type_id', 'file_path'];

    /** The authorised route that streams this document (never a /storage URL). */
    public function url(): string
    {
        return route('admission.admin.applications.documents.file', [$this->admission_application_id, $this]);
    }

    /** A readable name for the download: the document type with the stored file's extension. */
    public function downloadName(): string
    {
        return PrivateFile::nameFor($this->type?->name, $this->file_path, 'document');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function activityLabel(): string
    {
        return ($this->application?->fullName() ?? '#'.$this->admission_application_id).' — document';
    }
}
