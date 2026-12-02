<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\Section;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Services\FeeService;

/** "Assign Fees": push a fee from the structure onto every live student of its class (or one section). */
class FeeAssignController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index']),
            new Middleware('permission:fees.collect', only: ['store']),
        ];
    }

    public function __construct(private readonly FeeService $service) {}

    public function index(Request $request)
    {
        $masters = FeeMaster::assignable()->with(['group', 'type', 'schoolClass'])
            ->withCount('assignments')
            ->tap(fn ($q) => TableQuery::search($q, $request, ['type.name', 'group.name', 'schoolClass.name']))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::assign.index', [
            'masters' => $masters,
            'masterOptions' => FeeMaster::assignable()->with(['group', 'type', 'schoolClass'])->latest()->get()
                ->mapWithKeys(fn ($m) => [$m->id => ($m->type?->name ?? '—').' · '.($m->group?->name ?? '—').' · '.($m->schoolClass?->name ?? __('a4.any_class')).' · '.number_format((float) $m->amount, 2)]),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'fee_master_id' => ['required', 'integer', 'exists:fee_masters,id'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ]);

        $master = FeeMaster::assignable()->findOrFail($data['fee_master_id']);
        $count = $this->service->assignToClass($master, $data['section_id'] ?? null);

        return redirect()->route('fees.assign.index')
            ->with('status', __('a4.assigned_n', ['n' => $count]));
    }
}
