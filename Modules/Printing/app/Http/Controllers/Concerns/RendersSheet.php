<?php

namespace Modules\Printing\Http\Controllers\Concerns;

use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Modules\Printing\Support\RepostFields;

/**
 * Shared by the list-style print controllers: HTML for the browser (Print), or a real PDF when
 * the request carries ?format=pdf. The same view renders both; it only drops its screen toolbar
 * when $pdf is true.
 */
trait RendersSheet
{
    protected function renderSheet(Request $request, string $view, array $data, string $title, string $filename, string $orientation = 'P', ?string $backRoute = null)
    {
        if ($request->query('format') === 'pdf') {
            $html = view($view, $data + ['title' => $title, 'pdf' => true])->render();

            return BanglaPdf::stream($html, $filename, 'A4', $orientation);
        }

        return view($view, $data + [
            'title' => $title,
            'pdf' => false,
            'backUrl' => $backRoute ? route($backRoute) : route('printing.index'),
            'pdfUrl' => $request->url().'?format=pdf',
            'repost' => RepostFields::from($request->post()),
        ]);
    }
}
