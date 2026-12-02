<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Subject;
use Modules\QuestionBank\Models\QbChapter;
use Modules\QuestionBank\Models\QbPdfUpload;
use Modules\QuestionBank\Support\StillInUse;

class QbChapterController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['index', 'show']),
            new Middleware('permission:qbank.create', only: ['create', 'store']),
            new Middleware('permission:qbank.edit', only: ['edit', 'update']),
            new Middleware('permission:qbank.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return QbChapter::class;
    }

    public function index(Request $request)
    {
        $chapters = $this->scopeTrash(QbChapter::query()->with(['schoolClass', 'subject'])->withCount('questions'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'subject.name', 'schoolClass.name']))
            ->when($request->filled('class_id'), fn ($q) => $q->where('class_id', (int) $request->input('class_id')))
            ->when($request->filled('subject_id'), fn ($q) => $q->where('subject_id', (int) $request->input('subject_id')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('questionbank::chapters.index', [
            'chapters' => $chapters,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Request $request, QbChapter $chapter)
    {
        $chapter->load(['schoolClass', 'subject']);

        return view('questionbank::chapters.show', [
            'chapter' => $chapter,
            'questions' => $chapter->questions()->latest('id')->paginate(TableQuery::perPage($request, 10))->withQueryString(),
        ]);
    }

    public function create()
    {
        return view('questionbank::chapters.form', [
            'chapter' => new QbChapter,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $this->saveUnique($data, function () use ($data) {
            QbChapter::create($data);
        });

        return redirect()->route('qb.chapters.index')->with('status', __('a6.chapter_added'));
    }

    public function edit(QbChapter $chapter)
    {
        return view('questionbank::chapters.form', [
            'chapter' => $chapter,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
            'subjects' => Subject::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, QbChapter $chapter)
    {
        $data = $this->validated($request, $chapter);

        $this->saveUnique($data, function () use ($data, $chapter) {
            $chapter->update($data);

            // A question carries its own class/subject (copied from its chapter
            // when it was written). If the chapter moves, they must move with
            // it - otherwise the questions vanish from the paper builder, which
            // looks them up by class + subject.
            if ($chapter->wasChanged(['class_id', 'subject_id'])) {
                $chapter->questions()->withTrashed()->update([
                    'class_id' => $chapter->class_id,
                    'subject_id' => $chapter->subject_id,
                ]);
            }
        }, $chapter);

        return redirect()->route('qb.chapters.index')->with('status', __('a6.chapter_updated'));
    }

    public function destroy(QbChapter $chapter)
    {
        if ($chapter->questions()->exists()) {
            return redirect()->route('qb.chapters.index')
                ->with('error', 'Cannot delete a chapter that already has questions in it. Delete or move its questions first.');
        }

        $chapter->delete();

        return redirect()->route('qb.chapters.index')->with('status', __('kit.trashed', ['name' => $chapter->name]));
    }

    /** A bulk delete keeps destroy()'s rule: a chapter that still has questions stays. */
    protected function bulkDelete(Model $model): void
    {
        if ($model->questions()->exists()) {
            throw new StillInUse('chapter has questions');
        }

        $model->delete();
    }

    /**
     * Deleting a chapter for good cascades into its questions (and so into every saved
     * paper that used them) and its AI uploads - only a chapter with nothing left may go.
     */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->questions()->withTrashed()->exists()
            || QbPdfUpload::withTrashed()->where('qb_chapter_id', $model->getKey())->exists()) {
            throw new StillInUse('chapter still has questions or uploads');
        }
    }

    /**
     * Restoring a chapter whose name has since been taken by another (the unique index
     * counts trashed rows) is a message, not a database error.
     */
    public function restore(Request $request, $id): RedirectResponse
    {
        $chapter = QbChapter::onlyTrashed()->findOrFail($id);

        try {
            $chapter->restore();
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', __('a6.chapter_restore_clash', ['name' => $chapter->name]));
        }

        return back()->with('status', __('kit.restored', ['name' => $chapter->name]));
    }

    private function validated(Request $request, ?QbChapter $chapter = null): array
    {
        $classId = $this->intOrNull($request->input('class_id'));
        $subjectId = $this->intOrNull($request->input('subject_id'));

        return $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->whereNull('deleted_at')],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->whereNull('deleted_at')],
            'name' => [
                'required', 'string', 'max:150',
                // The table's unique index is class + subject + name. Checked
                // here (not just left to the database) so a duplicate is a
                // message on the form, not a 500. Soft-deleted rows are
                // excluded: they cannot be seen, so they must not block a name -
                // saveUnique() deals with the index still counting them.
                Rule::unique('qb_chapters', 'name')
                    ->where(fn ($q) => $q->where('class_id', $classId)->where('subject_id', $subjectId)->whereNull('deleted_at'))
                    ->ignore($chapter?->id),
            ],
        ], [
            'name.unique' => 'This class and subject already have a chapter with that name.',
        ]);
    }

    /**
     * Runs a create/rename so a clash with the table's unique index becomes a
     * form error instead of a 500.
     *
     * The unique index also counts SOFT-DELETED chapters. When one of those is
     * holding the wanted name, it is renamed out of the way ("Name [deleted #5]")
     * rather than force-deleted: its soft-deleted questions are still referenced
     * by already-printed papers, and a hard delete would cascade into them.
     */
    private function saveUnique(array $data, \Closure $save, ?QbChapter $self = null): void
    {
        try {
            DB::transaction(function () use ($data, $save, $self) {
                QbChapter::onlyTrashed()
                    ->where('class_id', $data['class_id'])
                    ->where('subject_id', $data['subject_id'])
                    ->where('name', $data['name'])
                    ->when($self, fn ($q) => $q->whereKeyNot($self->id))
                    ->get()
                    ->each(fn (QbChapter $old) => $old->forceFill(['name' => $old->name.' [deleted #'.$old->id.']'])->saveQuietly());

                $save();
            });
        } catch (UniqueConstraintViolationException) {
            // Two people saving the same name at the same instant.
            throw ValidationException::withMessages([
                'name' => 'This class and subject already have a chapter with that name.',
            ]);
        }
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_scalar($value) && filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : null;
    }
}
