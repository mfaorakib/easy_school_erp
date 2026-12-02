<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\StipendDisbursement;
use Modules\Fees\Services\StipendService;
use Modules\Fees\Support\GuardedTrash;
use Modules\Fees\Support\ResolvesVoidReason;

/**
 * A stipend payment is money out: "Delete" is a VOID (the auto-posted expense leaves the
 * books, the row stays with its reason) and Restore re-applies it — QA ST-A.
 */
class StipendDisbursementController extends Controller implements HasMiddleware
{
    use GuardedTrash, ManagesTrash {
        GuardedTrash::restore insteadof ManagesTrash;
    }
    use ResolvesVoidReason;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:stipends.manage'),
        ];
    }

    public function __construct(private readonly StipendService $service) {}

    protected function trashModel(): string
    {
        return StipendDisbursement::class;
    }

    protected function trashName(Model $model): string
    {
        return number_format((float) $model->amount, 2).($model->period ? ' ('.$model->period.')' : '');
    }

    public function destroy(Request $request, StipendDisbursement $disbursement)
    {
        $this->service->voidDisbursement($disbursement, $this->voidReason($request));

        return back()->with('status', __('a4.disbursement_voided', ['name' => $this->trashName($disbursement)]));
    }

    protected function bulkDelete(Model $model): void
    {
        $this->service->voidDisbursement($model, __('a4.voided_by', ['name' => request()->user()?->name ?? '—', 'date' => now()->format('d M Y')]));
    }
}
