<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\QuestionBank\Jobs\GenerateQuestionsFromPdfJob;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbPdfUpload;

class QbPdfUploadController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return QbPdfUpload::class;
    }

    protected function trashName(Model $model): string
    {
        return (string) $model->getAttribute('original_filename');
    }

    public function index(Request $request)
    {
        $uploads = $this->scopeTrash(QbPdfUpload::query()->with(['schoolClass', 'subject', 'chapter'])->withCount('questions'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['original_filename', 'chapter.name']))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('questionbank::uploads.index', [
            'uploads' => $uploads,
            // QA AI-1: say so when generation cannot be progressing (no queue worker running).
            'stalled' => $uploads->getCollection()->contains(fn (QbPdfUpload $u) => $u->stalledReason() === 'not_started'),
        ]);
    }

    public function create()
    {
        return view('questionbank::uploads.form', [
            'chapters' => QbChapter::with(['schoolClass', 'subject'])->orderBy('name')->get()
                ->mapWithKeys(fn ($c) => [$c->id => ($c->schoolClass->name ?? '').' — '.($c->subject->name ?? '').' — '.$c->name]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'qb_chapter_id' => ['required', 'integer', Rule::exists('qb_chapters', 'id')->whereNull('deleted_at')],
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
            'question_type' => ['required', 'in:mcq,theory,mixed'],
            'requested_count' => ['required', 'integer', 'min:1', 'max:30'],
            'difficulty' => ['required', 'in:easy,medium,hard,mixed'],
        ]);

        $chapter = QbChapter::findOrFail($data['qb_chapter_id']);
        $path = $request->file('file')->store('question-bank-pdfs');

        $upload = QbPdfUpload::create([
            'class_id' => $chapter->class_id,
            'subject_id' => $chapter->subject_id,
            'qb_chapter_id' => $chapter->id,
            'file_path' => $path,
            // qb_pdf_uploads.original_filename is a VARCHAR(255); a longer client
            // name would be a 500 after the file was already stored.
            'original_filename' => mb_substr($request->file('file')->getClientOriginalName(), 0, 255),
            'question_type' => $data['question_type'],
            'requested_count' => $data['requested_count'],
            'difficulty' => $data['difficulty'],
            'status' => 'pending',
            'created_by' => auth()->id(),
        ]);

        GenerateQuestionsFromPdfJob::dispatch($upload->id);

        return redirect()->route('qb.uploads.index')->with('status', __('a6.upload_queued'));
    }

    public function show(QbPdfUpload $upload)
    {
        return view('questionbank::uploads.show', [
            'upload' => $upload->load(['schoolClass', 'subject', 'chapter']),
            'questions' => $upload->questions()->with('options')->orderBy('id')->paginate(TableQuery::perPage(request(), 10))->withQueryString(),
        ]);
    }

    /** Soft delete keeps the file, so a restored upload still has its PDF. */
    public function destroy(QbPdfUpload $upload)
    {
        $upload->delete();

        return redirect()->route('qb.uploads.index')->with('status', __('kit.trashed', ['name' => $upload->original_filename]));
    }

    /** The stored PDF goes with the record, and only then. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->file_path) {
            Storage::delete($model->file_path);
        }
    }
}
