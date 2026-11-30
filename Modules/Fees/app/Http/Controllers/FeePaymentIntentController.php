<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Support\ActivityLogger;
use Modules\Fees\Exceptions\OverpaymentException;
use Modules\Fees\Models\FeePaymentIntent;
use Modules\Fees\Services\FeePaymentIntentService;

class FeePaymentIntentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view', only: ['index']),
            new Middleware('permission:fees.intents.confirm', only: ['confirm', 'reject']),
        ];
    }

    public function __construct(private readonly FeePaymentIntentService $service) {}

    public function index()
    {
        $intents = FeePaymentIntent::with(['assignment.student', 'assignment.master.type', 'method', 'initiator'])
            ->where('status', FeePaymentIntent::STATUS_PENDING)
            ->latest()
            ->paginate(20);

        return view('fees::intents.index', compact('intents'));
    }

    public function confirm(FeePaymentIntent $intent)
    {
        abort_unless($intent->isPending(), 422, 'Already processed.');

        // A manual payment is only real once the guardian has quoted the
        // transaction reference; confirming one without it records money the
        // school cannot trace.
        if (blank($intent->gateway_reference)) {
            return back()->with('error', 'The guardian has not submitted a transaction reference yet, so this payment cannot be confirmed.');
        }

        try {
            $this->service->complete($intent, $intent->gateway_reference);
        } catch (OverpaymentException $e) {
            return back()->with('error', $e->getMessage().' Reject this payment or have the guardian start a new one.');
        }

        ActivityLogger::log(
            'fee_payment_intent.confirmed',
            "Confirmed payment intent #{$intent->id} (amount {$intent->amount}).",
            $intent,
            ['amount' => $intent->amount, 'gateway_reference' => $intent->gateway_reference]
        );

        return redirect()->route('fees.intents.index')->with('status', 'Payment confirmed.');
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

        return redirect()->route('fees.intents.index')->with('status', 'Payment rejected.');
    }
}
