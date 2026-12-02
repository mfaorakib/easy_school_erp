<?php

namespace Modules\AcademicCore\Models;

use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentDocument extends Model
{
    use SoftDeletes;

    protected $fillable = ['student_id', 'document_type_id', 'title', 'file_path'];

    /** The authorised route that streams this document (never a /storage URL). */
    public function url(): string
    {
        return route('academic.students.documents.file', [$this->student_id, $this]);
    }

    /** A readable name for the download: the document's title with the stored file's extension. */
    public function downloadName(): string
    {
        return PrivateFile::nameFor($this->title, $this->file_path, 'document');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }
}
