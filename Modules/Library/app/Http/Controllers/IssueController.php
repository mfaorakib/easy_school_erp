<?php

namespace Modules\Library\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\Library\Models\Book;
use Modules\Library\Models\BookIssue;
use Modules\Library\Models\LibraryMember;
use Modules\Library\Services\LibraryService;

/**
 * Book circulation. Ledger-like: an issue's dates are never edited back-dated, and deleting
 * one is a void — an open loan gives its copy back to the shelf (Restore takes it again, and
 * is refused if no copy is free). An issue whose fine was already collected cannot be deleted.
 */
class IssueController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:library.view', only: ['index', 'history', 'fineReceipt', 'show']),
            new Middleware('permission:library.issue', only: ['store', 'returnBook', 'collectFine', 'edit', 'update']),
            new Middleware('permission:library.delete', only: ['destroy', 'restore', 'forceDestroy']),
        ];
    }

    public function __construct(private readonly LibraryService $service) {}

    protected function trashModel(): string
    {
        return BookIssue::class;
    }

    protected function trashName(Model $model): string
    {
        return ($model->book?->title ?? '#'.$model->book_id).' → '.($model->member?->user?->name ?? '#'.$model->library_member_id);
    }

    public function index(Request $request)
    {
        $request->validate([
            'member_type' => ['nullable', 'in:student,staff'], 'class_id' => ['nullable', 'integer'], 'section_id' => ['nullable', 'integer'],
        ]);

        $memberType = $request->query('member_type');
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $sectionId = $request->query('section_id') ? (int) $request->query('section_id') : null;
        $staffSearch = $request->query('staff_search') ? trim($request->query('staff_search')) : null;

        $open = $this->scopeTrash(BookIssue::with(['book', 'member.user']), $request)
            ->when(! $request->boolean('trashed'), fn ($q) => $q->where('is_returned', false))
            ->tap(fn ($q) => $this->service->searchIssues($q, (string) $request->query('q', '')))
            ->orderBy('due_date')->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $members = $this->service->filterMembers($memberType, $classId, $sectionId, $staffSearch)
            ->mapWithKeys(fn ($m) => [$m->id => $m->displayLabel()]);

        return view('library::issue.index', [
            'open' => $open,
            'fines' => $open->getCollection()->mapWithKeys(fn ($i) => [$i->id => $this->service->fineFor($i)]),
            'books' => Book::available()->where('is_active', true)->orderBy('title')->get()
                ->mapWithKeys(fn ($b) => [$b->id => $b->title.' ('.$b->available.' '.__('ui.available').')']),
            'members' => $members,
            'dueHint' => now()->addDays($this->service->loanDays())->toDateString(),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'memberType' => $memberType,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'staffSearch' => $staffSearch,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'book_id' => ['required', 'integer', 'exists:books,id,deleted_at,NULL'],
            'library_member_id' => ['required', 'integer', 'exists:library_members,id,deleted_at,NULL'],
            // A loan cannot already be overdue when it starts, nor run for decades (2090 was accepted).
            'due_date' => ['nullable', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
        ], [
            'due_date.before_or_equal' => __('a7.due_within_year'),
        ]);

        try {
            $this->service->issue(
                Book::findOrFail($data['book_id']),
                LibraryMember::findOrFail($data['library_member_id']),
                $data['due_date'] ?? null,
            );
        } catch (\RuntimeException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('library.issue.index', $request->only(['member_type', 'class_id', 'section_id', 'staff_search']))
            ->with('status', __('a7.book_issued'));
    }

    public function show(BookIssue $issue)
    {
        $issue->load(['book', 'member.user', 'issuedBy']);

        return view('library::issue.show', [
            'issue' => $issue,
            'fine' => $issue->is_returned ? (float) $issue->fine : $this->service->fineFor($issue),
        ]);
    }

    public function edit(BookIssue $issue)
    {
        abort_if($issue->is_returned, 404);
        $issue->load(['book', 'member.user']);

        return view('library::issue.form', compact('issue'));
    }

    /** Only the due date of a loan that is still out (extend / correct it). */
    public function update(Request $request, BookIssue $issue)
    {
        abort_if($issue->is_returned, 404);

        $data = $request->validate([
            'due_date' => ['required', 'date', 'after_or_equal:'.$issue->issue_date->toDateString(),
                'before_or_equal:'.now()->addYear()->toDateString()],
        ], [
            'due_date.before_or_equal' => __('a7.due_within_year'),
            'due_date.after_or_equal' => __('a7.due_after_issue'),
        ]);

        $issue->update($data);

        return redirect()->route('library.issue.index')->with('status', __('a7.updated', ['name' => $this->trashName($issue)]));
    }

    public function destroy(BookIssue $issue)
    {
        if ($issue->fine_collected) {
            return back()->with('error', __('a7.issue_fine_collected'));
        }

        $issue->delete();

        return back()->with('status', __('a7.voided_loan', ['name' => $this->trashName($issue)]));
    }

    /** Restoring an open loan takes a copy off the shelf again: check and write under the book lock. */
    public function restore(Request $request, $id): RedirectResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $issue = $this->trashQuery()->findOrFail($id);
            Book::withTrashed()->lockForUpdate()->find($issue->book_id);

            return $this->restoreFromTrash($request, $id);
        });
    }

    public function returnBook(BookIssue $issue)
    {
        $this->service->returnBook($issue);

        return redirect()->route('library.issue.index')
            ->with('status', 'Book returned'.($issue->fresh()->fine > 0 ? " (fine {$issue->fresh()->fine})." : '.'));
    }

    public function collectFine(BookIssue $issue)
    {
        try {
            $this->service->collectFine($issue);
        } catch (\RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('library.issue.history')->with('status', 'Fine collected.');
    }

    public function fineReceipt(BookIssue $issue)
    {
        abort_unless($issue->fine_collected, 404);

        return view('library::issue.fine_receipt', ['issue' => $issue->load(['book', 'member.user', 'member.student.records.schoolClass', 'member.student.records.section', 'member.staff.designation', 'member.staff.department'])]);
    }

    public function history(Request $request)
    {
        $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'member_type' => ['nullable', 'in:student,staff'], 'status' => ['nullable', 'in:open,returned'],
        ]);

        $memberType = $request->query('member_type');
        $classId = $request->query('class_id') ? (int) $request->query('class_id') : null;
        $sectionId = $request->query('section_id') ? (int) $request->query('section_id') : null;
        $staffSearch = $request->query('staff_search') ? trim($request->query('staff_search')) : null;
        $bookId = $request->query('book_id') ? (int) $request->query('book_id') : null;
        $status = $request->query('status') ? trim($request->query('status')) : null;
        $from = $request->query('from') ? trim($request->query('from')) : null;
        $to = $request->query('to') ? trim($request->query('to')) : null;

        $filters = [
            'member_type' => $memberType,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'staff_search' => $staffSearch,
            'book_id' => $bookId,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'trashed' => $request->boolean('trashed'),
            'q' => trim((string) $request->query('q', '')),
            'per_page' => TableQuery::perPage($request),
        ];

        return view('library::issue.history', [
            'issues' => $this->service->issueHistory($filters),
            'books' => Book::orderBy('title')->pluck('title', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
            'memberType' => $memberType,
            'classId' => $classId,
            'sectionId' => $sectionId,
            'staffSearch' => $staffSearch,
            'bookId' => $bookId,
            'status' => $status,
            'from' => $from,
            'to' => $to,
        ]);
    }
}
