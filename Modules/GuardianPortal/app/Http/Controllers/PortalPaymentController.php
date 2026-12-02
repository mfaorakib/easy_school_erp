<?php

namespace Modules\GuardianPortal\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Fees\Exceptions\OverpaymentException;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeePaymentIntent;
use Modules\Fees\Services\FeePaymentIntentService;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Support\PaymentChannel;
use Modules\GuardianPortal\Services\GuardianPortalService;
use Modules\GuardianPortal\Services\PortalOverviewService;
use Modules\Settings\Models\PaymentMethod;

/**
 * Guardian-only payment flow: start a gateway checkout, handle the return,
 * accept a manual reference, and show payment history/receipts. Every action
 * tied to a specific fee assignment or payment must be verified against
 * GuardianPortalService::children() first — see the abort_unless() checks in
 * start() and receipt() — so a guardian can never touch another family's
 * fee data by guessing an id in the URL.
 */
class PortalPaymentController extends Controller
{
    public function __construct(
        private readonly GuardianPortalService $portal,
        private readonly FeePaymentIntentService $intents,
        private readonly FeeService $fees,
        private readonly PortalOverviewService $overview,
    ) {}

    public function start(Request $request)
    {
        $data = $request->validate([
            'fee_assignment_id' => ['required', 'integer', 'exists:fee_assignments,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            // Optional: the page posts the amount in a hidden field, which a
            // guardian can edit. It is only ever treated as a request to pay
            // *less* than the balance; the server decides the ceiling.
            'amount' => ['nullable', 'numeric', 'min:0.01'],
        ]);

        $assignment = FeeAssignment::findOrFail($data['fee_assignment_id']);
        $ownChildIds = $this->portal->children($request->user())->pluck('id');
        abort_unless($ownChildIds->contains($assignment->student_id), 403);

        $method = PaymentMethod::findOrFail($data['payment_method_id']);

        $due = (float) $this->fees->balance($assignment)['due'];
        $amount = isset($data['amount']) ? (float) $data['amount'] : $due;

        // A misconfigured/placeholder gateway (e.g. test keys not yet replaced with real
        // ones) must never crash the guardian's browser with a raw error page.
        try {
            $result = $this->intents->start($assignment, $method, $amount, $request->user());
        } catch (OverpaymentException $e) {
            return redirect()->route('portal.children.show', $assignment->student_id)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Payment checkout failed to start', ['method' => $method->name, 'error' => $e->getMessage()]);

            return redirect()->route('portal.children.show', $assignment->student_id)
                ->with('error', "We couldn't start the payment with {$method->name} right now. Please try another method or contact the school office.");
        }

        return redirect()->away($result['redirect_url']);
    }

    public function return(string $token, Request $request)
    {
        try {
            $result = $this->intents->resolveReturn($token, $request);
        } catch (\Throwable $e) {
            Log::error('Payment verification failed', ['token' => $token, 'error' => $e->getMessage()]);

            return redirect()->route('portal.dashboard')
                ->with('error', "We couldn't confirm this payment automatically — if you were charged, please contact the school office with your reference.");
        }

        if ($result['success']) {
            return redirect()->route('portal.payments.index')->with('status', 'Payment successful! Your receipt is ready below.');
        }

        return redirect()->route('portal.dashboard')->with('error', $result['message'] ?? 'Payment was not completed.');
    }

    public function manualForm(string $token, Request $request)
    {
        $intent = FeePaymentIntent::with(['assignment.master.type', 'method'])->where('token', $token)->firstOrFail();
        $this->ownIntentOrFail($intent, $request);

        $needsReference = PaymentChannel::needsReference($intent->method?->name);

        return view('guardianportal::pay-manual', compact('intent', 'needsReference'));
    }

    public function manualSubmit(string $token, Request $request)
    {
        $intent = FeePaymentIntent::with('method')->where('token', $token)->firstOrFail();
        $this->ownIntentOrFail($intent, $request);

        // Cash is handed over at the school office: there is no transaction reference to type.
        // Every other method (bank, bKash, cheque ...) must leave one.
        $needsReference = PaymentChannel::needsReference($intent->method?->name);
        $data = $request->validate([
            'reference' => [$needsReference ? 'required' : 'nullable', 'string', 'max:100'],
        ]);

        abort_unless($intent->isPending(), 422, 'This payment has already been processed.');

        $intent->update(['gateway_reference' => $needsReference ? $data['reference'] : null]);

        return redirect()->route('portal.dashboard')
            ->with('status', $needsReference
                ? 'Thanks! We have received your reference and will confirm your payment shortly.'
                : 'Thanks! Please pay the amount at the school office; we will confirm it once received.');
    }

    /** The payment link carries a secret token, but it must still belong to one of the signed-in guardian's children. */
    private function ownIntentOrFail(FeePaymentIntent $intent, Request $request): void
    {
        $ownChildIds = $this->portal->children($request->user())->pluck('id');
        abort_unless($ownChildIds->contains($intent->assignment?->student_id), 403);
    }

    public function history(Request $request)
    {
        $payments = $this->overview->paginate($this->portal->paymentHistory($request->user()), 15, $request);

        // Lets the page link straight to the child whose fees to pay.
        $activeChild = $this->overview->activeChild($this->portal->children($request->user()), $request);

        return view('guardianportal::payments', compact('payments', 'activeChild'));
    }

    public function receipt(FeePayment $payment, Request $request)
    {
        $ownChildIds = $this->portal->children($request->user())->pluck('id');
        abort_unless($ownChildIds->contains($payment->assignment->student_id), 403);

        return view('guardianportal::receipt', compact('payment'));
    }
}
