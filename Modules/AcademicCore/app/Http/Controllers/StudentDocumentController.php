<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AcademicCore\Models\DocumentType;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentDocument;
use Modules\Foundation\Support\GuardsRestore;

class StudentDocumentController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:students.view', only: ['index', 'file']),
            new Middleware('permission:students.edit', only: ['store']),
            new Middleware('permission:students.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return StudentDocument::class;
    }

    public function index(Request $request, Student $student)
    {
        $documents = $this->scopeTrash(StudentDocument::query()->where('student_id', $student->id)->with('type'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'type.name']))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $types = DocumentType::active()->pluck('name', 'id')->all();

        return view('academiccore::students.documents', compact('student', 'documents', 'types'));
    }

    public function store(Request $request, Student $student)
    {
        $data = $request->validate([
            'document_type_id' => ['nullable', 'integer', 'exists:document_types,id'],
            'title' => ['required_without:document_type_id', 'nullable', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $path = PrivateFile::store($request->file('file'), 'students/documents'); // private disk, streamed by students.documents.file

        $title = $data['title'] ?? null;

        if (! empty($data['document_type_id'])) {
            $type = DocumentType::find($data['document_type_id']);
            $title = $title ?: $type->name;
        }

        StudentDocument::create([
            'student_id' => $student->id,
            'document_type_id' => $data['document_type_id'] ?? null,
            'title' => $title,
            'file_path' => $path,
        ]);

        return redirect()->route('academic.students.documents.index', $student->id)
            ->with('status', 'Document uploaded.');
    }

    /**
     * The only way to open a stored document (QA item D-1): the file sits on the private
     * disk, so /storage/students/documents/... is not reachable. Same rule as the list.
     */
    public function file(Student $student, StudentDocument $document)
    {
        abort_unless((int) $document->student_id === (int) $student->id, 404);

        return PrivateFile::response($document->file_path, $document->downloadName());
    }

    public function destroy(Student $student, StudentDocument $document)
    {
        abort_unless((int) $document->student_id === (int) $student->id, 404);

        $document->delete();

        return redirect()->route('academic.students.documents.index', $student->id)
            ->with('status', __('kit.trashed', ['name' => $document->title ?: __('ui.student_documents')]));
    }

    /** Remove the stored file with the row - unless an admission application still shows the same file. */
    protected function beforeForceDelete(Model $model): void
    {
        $path = $model->file_path;

        if (! $path) {
            return;
        }

        $shared = Schema::hasTable('admission_application_documents') && DB::table('admission_application_documents')->where('file_path', $path)->exists();

        if (! $shared) {
            PrivateFile::delete($path);
        }
    }
}
