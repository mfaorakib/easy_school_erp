<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Access\Support\ActivityLogger;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Services\FeeService;
use RuntimeException;

class FeeRefundController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.collect'),
        ];
    }

    public function store(Request $request, FeePayment $payment, FeeService $fees)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999.99'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $fees->refund($payment, (float) $data['amount'], $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors($e->getMessage());
        }

        ActivityLogger::log(
            'fee_payment.refunded',
            "Refunded {$data['amount']} on payment #{$payment->id}: {$data['reason']}",
            $payment,
            $data
        );

        return redirect()->route('fees.payments.receipt', $payment)->with('status', __('a4.refund_recorded'));
    }
}
