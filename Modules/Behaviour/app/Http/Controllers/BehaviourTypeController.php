<?php

namespace Modules\Behaviour\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;

class BehaviourTypeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:behaviour.view', only: ['index', 'show']),
            new Middleware('permission:behaviour.create', only: ['create', 'store']),
            new Middleware('permission:behaviour.edit', only: ['edit', 'update']),
            new Middleware('permission:behaviour.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return BehaviourType::class;
    }

    public function index(Request $request)
    {
        $types = $this->scopeTrash(BehaviourType::query()->withCount('records'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title']))
            ->when(in_array($request->query('kind'), ['reward', 'penalty'], true),
                fn ($q) => $q->where('point', $request->query('kind') === 'reward' ? '>=' : '<', 0))
            ->orderBy('title')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('behaviour::types.index', compact('types'));
    }

    public function show(BehaviourType $type)
    {
        $records = $type->records()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section'])
            ->latest('incident_date')->latest('id')->paginate(10, ['*'], 'records_page')->withQueryString();

        return view('behaviour::types.show', compact('type', 'records'));
    }

    public function create()
    {
        return view('behaviour::types.form', ['type' => new BehaviourType(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        BehaviourType::create($this->validated($request));

        return redirect()->route('behaviour.types.index')->with('status', __('a8.type_created'));
    }

    public function edit(BehaviourType $type)
    {
        return view('behaviour::types.form', compact('type'));
    }

    public function update(Request $request, BehaviourType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('behaviour.types.index')->with('status', __('a8.type_updated'));
    }

    public function destroy(BehaviourType $type)
    {
        $type->delete();

        return redirect()->route('behaviour.types.index')->with('status', __('kit.trashed', ['name' => $type->title]));
    }

    /** "Delete forever" would cascade away every record logged with this type. */
    protected function beforeForceDelete(Model $model): void
    {
        if (BehaviourRecord::allYears()->withTrashed()->where('behaviour_type_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'behaviour type in use', [], new \RuntimeException('behaviour type in use'));
        }
    }

    private function validated(Request $request, ?BehaviourType $type = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150', Rule::unique('behaviour_types', 'title')->ignore($type?->id)],
            'point' => ['required', 'numeric', 'between:-1000,1000'],
        ], [
            'title.unique' => __('a8.type_title_taken'),
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($type?->is_active ?? true);

        return $data;
    }
}
