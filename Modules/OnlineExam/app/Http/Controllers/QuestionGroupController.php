<?php

namespace Modules\OnlineExam\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\Context;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\OnlineExam\Models\QuestionGroup;

/** MCQ groups: the categories MCQ questions are filed under. */
class QuestionGroupController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:online_exam.view', only: ['index', 'show']),
            new Middleware('permission:online_exam.create', only: ['create', 'store']),
            new Middleware('permission:online_exam.edit', only: ['edit', 'update']),
            new Middleware('permission:online_exam.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return QuestionGroup::class;
    }

    public function index(Request $request)
    {
        $groups = $this->scopeTrash(QuestionGroup::query()->withCount('questions'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title']))
            ->orderBy('title')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('onlineexam::groups.index', compact('groups'));
    }

    public function show(Request $request, QuestionGroup $group)
    {
        $questions = $group->questions()
            ->latest('id')
            ->paginate(TableQuery::perPage($request, 10))
            ->withQueryString();

        return view('onlineexam::groups.show', compact('group', 'questions'));
    }

    public function create()
    {
        return view('onlineexam::groups.form', ['group' => new QuestionGroup(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');

        QuestionGroup::create($data);

        return redirect()->route('onlineexam.groups.index')->with('status', __('a6.group_created'));
    }

    public function edit(QuestionGroup $group)
    {
        return view('onlineexam::groups.form', ['group' => $group]);
    }

    public function update(Request $request, QuestionGroup $group)
    {
        $data = $this->validated($request, $group);
        $data['is_active'] = $request->boolean('is_active');

        $group->update($data);

        return redirect()->route('onlineexam.groups.index')->with('status', __('a6.group_updated'));
    }

    public function destroy(QuestionGroup $group)
    {
        $group->delete();

        return redirect()->route('onlineexam.groups.index')->with('status', __('kit.trashed', ['name' => $group->title]));
    }

    private function validated(Request $request, ?QuestionGroup $group = null): array
    {
        return $request->validate([
            'title' => [
                'required', 'string', 'max:200',
                // QA MCQG-1: two groups with the same title made the question form's
                // dropdown ambiguous. Groups belong to a year, so the check is per
                // year; the rule also sees trashed groups (the message says where to look).
                Rule::unique('question_groups', 'title')
                    ->where('academic_year_id', Context::academicYearId())
                    ->ignore($group?->id),
            ],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.unique' => __('a6.group_title_taken'),
        ]);
    }
}
