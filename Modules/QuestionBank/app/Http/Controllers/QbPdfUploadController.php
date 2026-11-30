<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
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
    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('questionbank::uploads.index', [
            'uploads' => QbPdfUpload::with(['schoolClass', 'subject', 'chapter'])
                ->withCount('questions')
                ->orderByDesc('id')
                ->paginate(20),
        ]);
    }

    public function create()
    {
        return view('questionbank::uploads.form', [
            'chapters' => QbChapter::with(['schoolClass', 'subject'])->orderBy('name')->get(),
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

        return redirect()->route('qb.uploads.index')->with('status', 'Uploaded — question generation is running in the background, refresh this page shortly.');
    }

    public function show(QbPdfUpload $upload)
    {
        return view('questionbank::uploads.show', [
            'upload' => $upload->load(['schoolClass', 'subject', 'chapter']),
            'questions' => $upload->questions()->with('options')->orderBy('id')->get(),
        ]);
    }

    public function destroy(QbPdfUpload $upload)
    {
        Storage::delete($upload->file_path);
        $upload->delete();

        return redirect()->route('qb.uploads.index')->with('status', 'Upload removed.');
    }
}
