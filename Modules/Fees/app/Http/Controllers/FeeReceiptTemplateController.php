<?php

namespace Modules\Fees\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeeReceiptTemplate;

class FeeReceiptTemplateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.view', only: ['edit', 'preview']),
            new Middleware('permission:fees.masters.edit', only: ['update']),
        ];
    }

    public function edit()
    {
        return view('fees::receipt-template.form', ['template' => FeeReceiptTemplate::current()]);
    }

    public function update(Request $request)
    {
        $data = $this->data($request);

        $template = FeeReceiptTemplate::current();

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('fees', 'public');
        }

        $template->update($data);

        return redirect()->route('fees.receiptTemplate.edit')->with('status', __('a4.receipt_saved'));
    }

    /**
     * Render a sample receipt with the form's CURRENT (possibly unsaved)
     * values — reached via the form's "Preview" button (formaction/formtarget
     * on the same <form>, so a just-picked but not-yet-saved logo comes along).
     */
    public function preview(Request $request)
    {
        $data = $this->data($request);

        $template = FeeReceiptTemplate::current()->replicate();
        $template->fill($data);

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $template->logo_path = 'data:'.$file->getMimeType().';base64,'.base64_encode(file_get_contents($file->getRealPath()));
        }

        $payment = FeePayment::with(['assignment.student', 'assignment.master.type', 'receiver'])
            ->latest()
            ->first() ?? $this->samplePayment();

        return view('fees::payments.receipt', ['payment' => $payment, 'template' => $template, 'preview' => true]);
    }

    private function data(Request $request): array
    {
        $request->validate([
            // QA RC-1: the colour is printed straight into the receipt's CSS, so it must be a hex value and nothing else.
            'accent_color' => ['nullable', 'string', 'regex:/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'font_family' => ['nullable', 'in:sans,serif,elegant'],
            'footer_note' => ['nullable', 'string', 'max:255'],
            'signature_label' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ], [
            'accent_color.regex' => __('a4.accent_hex'),
        ]);

        return [
            'accent_color' => $request->input('accent_color') ?: FeeReceiptTemplate::DEFAULT_ACCENT,
            'font_family' => $request->input('font_family', 'sans'),
            'footer_note' => $request->input('footer_note'),
            'signature_label' => $request->input('signature_label'),
            'show_signature_line' => $request->boolean('show_signature_line'),
        ];
    }

    private function samplePayment(): FeePayment
    {
        $payment = new FeePayment([
            'receipt_no' => 'SAMPLE-0001',
            'amount' => 1000,
            'fine' => 0,
            'discount' => 0,
            'method' => 'Cash',
            'paid_on' => now(),
        ]);
        $payment->id = 0;
        $payment->created_at = now();

        return $payment;
    }
}
