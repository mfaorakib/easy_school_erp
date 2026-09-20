<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeeReceiptTemplate;

class FeePaymentReceiptController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.view'),
        ];
    }

    public function show(FeePayment $payment)
    {
        $payment->load(['assignment.student', 'assignment.master.type', 'receiver']);

        return view('fees::payments.receipt', [
            'payment'  => $payment,
            'template' => FeeReceiptTemplate::current(),
        ]);
    }
}
