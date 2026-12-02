<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\FrontOffice\Models\Complaint;
use Modules\FrontOffice\Models\ComplaintType;

class ComplaintTypeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index', 'show']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update']),
            new Middleware('permission:front_office.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return ComplaintType::class;
    }

    public function index(Request $request)
    {
        $types = $this->scopeTrash(ComplaintType::query()->withCount('complaints'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->when(in_array($request->query('status'), ['active', 'inactive'], true),
                fn ($q) => $q->where('is_active', $request->query('status') === 'active'))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('frontoffice::complaint-types.index', compact('types'));
    }

    public function show(ComplaintType $complaintType)
    {
        $complaints = $complaintType->complaints()->with('assignee')->latest('complaint_date')->latest('id')
            ->paginate(10, ['*'], 'complaints_page')->withQueryString();

        return view('frontoffice::complaint-types.show', ['type' => $complaintType, 'complaints' => $complaints]);
    }

    public function create()
    {
        return view('frontoffice::complaint-types.form', ['type' => new ComplaintType(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        ComplaintType::create($this->validated($request));

        return redirect()->route('frontoffice.complaintTypes.index')->with('status', __('a8.complaint_type_saved'));
    }

    public function edit(ComplaintType $complaintType)
    {
        return view('frontoffice::complaint-types.form', ['type' => $complaintType]);
    }

    public function update(Request $request, ComplaintType $complaintType)
    {
        $complaintType->update($this->validated($request, $complaintType));

        return redirect()->route('frontoffice.complaintTypes.index')->with('status', __('a8.complaint_type_saved'));
    }

    public function destroy(ComplaintType $complaintType)
    {
        $complaintType->delete();

        return redirect()->route('frontoffice.complaintTypes.index')->with('status', __('kit.trashed', ['name' => $complaintType->name]));
    }

    /** A type still used by complaints stays: "Delete forever" would blank the type on each of them. */
    protected function beforeForceDelete(Model $model): void
    {
        if (Complaint::allYears()->withTrashed()->where('complaint_type_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'complaint type in use', [], new \RuntimeException('complaint type in use'));
        }
    }

    private function validated(Request $request, ?ComplaintType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
        ]);

        // Missing field: keep the current state (a new type starts active).
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($type?->is_active ?? false);

        return $data;
    }
}
