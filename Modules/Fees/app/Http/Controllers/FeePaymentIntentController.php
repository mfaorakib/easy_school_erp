<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Support\ActivityLogger;
use Modules\Fees\Exceptions\OverpaymentException;
use Modules\Fees\Models\FeePaymentIntent;
use Modules\Fees\Services\FeePaymentIntentService;
use Modules\Fees\Support\PaymentChannel;
use Modules\Fees\Support\Search;

/**
 * Online / manual payment attempts waiting for the school to confirm. Confirming turns the
 * attempt into a real fee payment (through the one FeeService::collect path); an attempt
 * itself holds no money, so deleting one (or clearing it from the trash) is just housekeeping.
 */
class FeePaymentIntentController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index', 'show']),
            new Middleware('permission:fees.intents.confirm', only: ['confirm', 'reject', 'destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly FeePaymentIntentService $service) {}

    protected function trashModel(): string
    {
        return FeePaymentIntent::class;
    }

    protected function trashName(Model $model): string
    {
        return '#'.$model->getKey().' ('.number_format((float) $model->amount, 2).')';
    }

    public function index(Request $request)
    {
        // The queue defaults to what still needs an answer; "all" shows the history too.
        $status = $request->query('status', FeePaymentIntent::STATUS_PENDING);

        $intents = $this->scopeTrash(FeePaymentIntent::query(), $request)
            ->with(['assignment.student', 'assignment.master.type', 'method', 'initiator'])
            ->tap(fn ($q) => Search::apply($q, $request, ['gateway_reference', 'assignment.student.full_name', 'assignment.student.admission_no']))
            ->when(in_array($status, ['pending', 'completed', 'failed'], true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::intents.index', compact('intents', 'status'));
    }

    public function show(FeePaymentIntent $intent)
    {
        $intent->load(['assignment.student', 'assignment.master.type', 'assignment.master.group', 'method', 'initiator', 'payment']);

        return view('fees::intents.show', compact('intent'));
    }

    public function confirm(FeePaymentIntent $intent)
    {
        abort_unless($intent->isPending(), 422, 'Already processed.');

        // A manual payment by bank or mobile banking is only real once the guardian has
        // quoted the transaction reference; confirming one without it records money the
        // school cannot trace. Cash has no transaction to quote (QA A-5/A-6).
        if (blank($intent->gateway_reference) && PaymentChannel::needsReference($intent->method?->name)) {
            return back()->with('error', __('a4.intent_no_reference'));
        }

        try {
            $this->service->complete($intent, $intent->gateway_reference);
        } catch (OverpaymentException $e) {
            return back()->with('error', $e->getMessage().' '.__('a4.intent_overpay_hint'));
        }

        ActivityLogger::log(
            'fee_payment_intent.confirmed',
            "Confirmed payment intent #{$intent->id} (amount {$intent->amount}).",
            $intent,
            ['amount' => $intent->amount, 'gateway_reference' => $intent->gateway_reference]
        );

        return redirect()->route('fees.intents.index')->with('status', __('a4.intent_confirmed'));
    }

    public function reject(Request $request, FeePaymentIntent $intent)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        abort_unless($intent->isPending(), 422, 'Already processed.');

        $this->service->fail($intent, $data['reason']);

        ActivityLogger::log(
            'fee_payment_intent.rejected',
            "Rejected payment intent #{$intent->id}: {$data['reason']}",
            $intent,
            ['amount' => $intent->amount, 'reason' => $data['reason']]
        );

        return redirect()->route('fees.intents.index')->with('status', __('a4.intent_rejected'));
    }

    public function destroy(FeePaymentIntent $intent)
    {
        $intent->delete();

        return back()->with('status', __('kit.trashed', ['name' => $this->trashName($intent)]));
    }
}
