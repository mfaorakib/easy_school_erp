<?php

namespace Modules\Fees\Support;

use Illuminate\Http\Request;

/** The "why was this money row voided" text: what the user typed, else who did it and when. */
trait ResolvesVoidReason
{
    protected function voidReason(Request $request): string
    {
        $typed = trim((string) $request->input('reason', ''));

        return $typed !== ''
            ? mb_substr($typed, 0, 255)
            : __('a4.voided_by', ['name' => $request->user()?->name ?? '—', 'date' => now()->format('d M Y')]);
    }
}
