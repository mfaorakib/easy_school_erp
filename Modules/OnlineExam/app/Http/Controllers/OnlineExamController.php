<?php

namespace Modules\OnlineExam\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Subject;
use Modules\OnlineExam\Models\OnlineExam;
use Modules\OnlineExam\Models\QuestionBank;
use Modules\OnlineExam\Models\QuestionGroup;
use Modules\OnlineExam\Services\OnlineExamService;
use Modules\OnlineExam\Support\StillInUse;

class OnlineExamController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:online_exam.view', only: ['index', 'show', 'questions']),
            new Middleware('permission:online_exam.create', only: ['create', 'store']),
            new Middleware('permission:online_exam.edit', only: ['edit', 'update', 'syncQuestions']),
            new Middleware('permission:online_exam.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return OnlineExam::class;
    }

    public function index(Request $request)
    {
        $exams = $this->scopeTrash(OnlineExam::query(), $request)
            ->with(['schoolClass', 'section', 'subject'])
            ->withCount('questions')
            ->withSum('questions as total_marks_sum', 'question_banks.marks')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'subject.name']))
            ->when($request->filled('class_id'), fn ($q) => $q->where('class_id', (int) $request->input('class_id')))
            ->when($request->filled('section_id'), fn ($q) => $q->where('section_id', (int) $request->input('section_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', (int) $request->input('subject_id')))
            ->when($request->filled('published'), fn ($q) => $q->where('is_published', $request->input('published') === '1'))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('onlineexam::exams.index', [
            'exams' => $exams,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'sections' => Section::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, OnlineExam $exam)
    {
        $exam->load(['schoolClass', 'section', 'subject']);
        $exam->loadCount('attempts');

        $questions = $exam->questions()->paginate(TableQuery::perPage($request, 10))->withQueryString();

        return view('onlineexam::exams.show', [
            'exam' => $exam,
            'questions' => $questions,
            'totalMarks' => $exam->totalMarks(),
            'questionCount' => $exam->questionCount(),
        ]);
    }

    public function create()
    {
        return view('onlineexam::exams.form', $this->formData(new OnlineExam(['auto_mark' => true])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['auto_mark'] = $request->boolean('auto_mark');
        // A brand-new exam has no questions yet, so it cannot be published.
        $this->guardPublish($request, null);
        $data['is_published'] = false;
        $data['created_by'] = auth()->id();

        OnlineExam::create($data);

        return redirect()->route('onlineexam.exams.index')->with('status', __('a6.exam_created'));
    }

    public function edit(OnlineExam $exam)
    {
        return view('onlineexam::exams.form', $this->formData($exam));
    }

    public function update(Request $request, OnlineExam $exam)
    {
        $data = $this->validated($request);
        $data['auto_mark'] = $request->boolean('auto_mark');
        $this->guardPublish($request, $exam);
        $data['is_published'] = $request->boolean('is_published');

        $exam->update($data);

        return redirect()->route('onlineexam.exams.index')->with('status', __('a6.exam_updated'));
    }

    public function destroy(OnlineExam $exam)
    {
        $exam->delete();

        return redirect()->route('onlineexam.exams.index')->with('status', __('kit.trashed', ['name' => $exam->title]));
    }

    /** Deleting an exam for good would erase every student's attempt and answers with it. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->attempts()->withTrashed()->exists()) {
            throw new StillInUse('exam has student attempts');
        }
    }

    public function questions(Request $request, OnlineExam $exam)
    {
        $groups = QuestionGroup::orderBy('title')->pluck('title', 'id');

        $available = QuestionBank::active()
            ->with('group')
            ->where(function ($q) use ($exam) {
                $q->where('class_id', $exam->class_id)->orWhereNull('class_id');
            })
            ->tap(fn ($q) => TableQuery::search($q, $request, ['question']))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('question_group_id'), fn ($q) => $q->where('question_group_id', (int) $request->input('question_group_id')))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $assignedIds = $exam->questions()->pluck('question_banks.id')->all();

        return view('onlineexam::exams.questions', [
            'exam' => $exam,
            'available' => $available,
            'assignedIds' => $assignedIds,
            'groups' => $groups,
            'assignedMarks' => $exam->questionMarks(),
        ]);
    }

    public function syncQuestions(Request $request, OnlineExam $exam, OnlineExamService $service)
    {
        $request->validate([
            'question_ids' => ['array', 'max:1000'],
            'question_ids.*' => ['integer', Rule::exists('question_banks', 'id')->whereNull('deleted_at')],
            'page_ids' => ['array', 'max:1000'],
            'page_ids.*' => ['integer'],
        ]);

        $checked = array_values(array_unique(array_map('intval', (array) $request->input('question_ids', []))));
        $pageIds = array_values(array_unique(array_map('intval', (array) $request->input('page_ids', []))));

        // Only active questions of this exam's class (or of no class) can be attached.
        $allowed = QuestionBank::active()
            ->whereIn('id', $checked)
            ->where(fn ($q) => $q->where('class_id', $exam->class_id)->orWhereNull('class_id'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (count($allowed) !== count($checked)) {
            throw ValidationException::withMessages(['question_ids' => __('a6.question_not_for_exam')]);
        }

        // The assign screen is paginated/filterable: it sends `scoped` so that a page showing
        // nothing (an empty search) never clears the exam's whole question list.
        if ($pageIds !== [] || $request->has('scoped')) {
            $service->assignQuestionsOnPage($exam, $pageIds, $checked);
        } else {
            $service->assignQuestions($exam, $checked);
        }

        $message = __('a6.questions_updated');

        // A published exam must keep questions worth some marks, or students are offered an empty paper.
        if ($exam->is_published && ! $exam->canBePublished()) {
            $exam->update(['is_published' => false]);
            $message .= ' '.__('a6.unpublished_empty');
        }

        return redirect()->route('onlineexam.exams.questions', array_filter([
            'exam' => $exam->id,
            'page' => $request->input('return_page'),
            'per_page' => $request->input('return_per_page'),
        ]))->with('status', $message);
    }

    private function formData(OnlineExam $exam): array
    {
        return [
            'exam' => $exam,
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::active()->orderBy('name')->pluck('name', 'id'),
        ];
    }

    /** QA O-3: an exam with no questions (or only 0-mark ones) must not be published, so no student sees "Take exam" on it. */
    private function guardPublish(Request $request, ?OnlineExam $exam): void
    {
        if (! $request->boolean('is_published')) {
            return;
        }

        if (! $exam || ! $exam->canBePublished()) {
            throw ValidationException::withMessages(['is_published' => __('a6.cannot_publish_empty')]);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'class_id' => ['required', 'exists:classes,id'],
            'section_id' => ['required', 'exists:sections,id'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'title' => ['required', 'string', 'max:255'],
            // A strict format stops "99999-01-01" reaching the DATE column; the bounds stop 1999 / 2999.
            'exam_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31', 'required_with:start_time,end_time'],
            // date_format stops a malformed time reaching MySQL as SQL 1292
            // (a 500); an exam sitting cannot end before it starts.
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            // QA O-3 / VAL-1: 0 minutes is no exam and 99999999 overflowed the SMALLINT column (a 500).
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'instruction' => ['nullable', 'string', 'max:5000'],
        ], [
            'exam_date.required_with' => __('a6.exam_date_required'),
        ]);
    }
}
