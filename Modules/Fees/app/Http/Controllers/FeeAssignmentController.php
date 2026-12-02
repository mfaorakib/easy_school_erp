<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Support\GuardedTrash;
use Modules\Fees\Support\Search;

/**
 * Every fee assigned to a student, with what is paid and still due. "Delete" un-assigns a
 * fee that has no payment history (the model refuses otherwise); Restore re-assigns it.
 */
class FeeAssignmentController extends Controller implements HasMiddleware
{
    use GuardedTrash, ManagesTrash {
        GuardedTrash::restore insteadof ManagesTrash;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index']),
            new Middleware('permission:fees.collect', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly FeeService $service) {}

    protected function trashModel(): string
    {
        return FeeAssignment::class;
    }

    protected function trashName(Model $model): string
    {
        $model->loadMissing(['student', 'master.type']);

        return trim(($model->student?->full_name ?? '').' — '.($model->master?->type?->name ?? ''), ' —') ?: '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $assignments = $this->scopeTrash(FeeAssignment::query(), $request)
            ->with(['student', 'master.type', 'master.group', 'master.schoolClass', 'payments', 'discounts'])
            ->tap(fn ($q) => Search::apply($q, $request, ['student.full_name', 'student.admission_no', 'master.type.name']))
            ->when($request->integer('fee_master_id'), fn ($q, $id) => $q->where('fee_master_id', $id))
            ->when(in_array($request->query('status'), ['unpaid', 'partial', 'paid'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        $balances = $assignments->getCollection()->mapWithKeys(fn ($a) => [$a->id => $this->service->balance($a)]);

        return view('fees::assignments.index', [
            'assignments' => $assignments,
            'balances' => $balances,
            'masters' => FeeMaster::with(['type', 'group'])->latest()->get()
                ->mapWithKeys(fn ($m) => [$m->id => ($m->type?->name ?? '—').' · '.($m->group?->name ?? '—')]),
        ]);
    }

    public function destroy(FeeAssignment $assignment)
    {
        try {
            $assignment->delete();
        } catch (QueryException $e) {
            return back()->with('error', __('a4.assignment_has_payments'));
        }

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($assignment)]));
    }

    protected function bulkDelete(Model $model): void
    {
        $model->delete(); // refused by the model when payments exist (counted as skipped)
    }
}
