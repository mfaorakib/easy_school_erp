<?php

namespace Modules\Examination\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Examination\Models\ExamType;

class ExamTypeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:examination.view', only: ['index', 'show']),
            new Middleware('permission:examination.create', only: ['create', 'store']),
            new Middleware('permission:examination.edit', only: ['edit', 'update']),
            new Middleware('permission:examination.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return ExamType::class;
    }

    public function index(Request $request)
    {
        $types = $this->scopeTrash(ExamType::query()->withCount('exams'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('examination::types.index', compact('types'));
    }

    public function show(ExamType $type)
    {
        $type->loadCount('exams');

        return view('examination::types.show', compact('type'));
    }

    public function create()
    {
        return view('examination::types.form', ['type' => new ExamType]);
    }

    public function store(Request $request)
    {
        ExamType::create($this->validated($request));

        return redirect()->route('exam.types.index')->with('status', 'Exam type created.');
    }

    public function edit(ExamType $type)
    {
        return view('examination::types.form', compact('type'));
    }

    public function update(Request $request, ExamType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('exam.types.index')->with('status', 'Exam type updated.');
    }

    public function destroy(ExamType $type)
    {
        $type->delete();

        return redirect()->route('exam.types.index')->with('status', __('kit.trashed', ['name' => $type->name]));
    }

    /** `$type` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?ExamType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100',
                new UniqueScoped(ExamType::class, 'name', $type?->id, __('a5.exam_type_exists'))],
            'is_active' => ['nullable', 'boolean'],
        ]);

        // A client that never sends the flag (the old form, an API call) keeps the
        // type active on create and unchanged on update.
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($type?->is_active ?? true);

        return $data;
    }
}
