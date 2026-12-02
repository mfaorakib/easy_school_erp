<?php

namespace App\Http\Controllers;

use App\Support\MenuPins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pin / unpin a menu page. JSON only: the star in the top bar and the "Pinned" lists call it from the page, and the
 * answer is the whole current list so every place that shows pins can redraw itself from one response.
 */
class MenuPinController extends Controller
{
    public function index(MenuPins $pins): JsonResponse
    {
        return response()->json(['pins' => $this->shape($pins->pinned())]);
    }

    public function toggle(Request $request, MenuPins $pins): JsonResponse
    {
        $data = $request->validate(['key' => ['required', 'string', 'max:80']]);

        $result = $pins->toggle($data['key']);

        return response()->json(['pinned' => $result['pinned'], 'pins' => $this->shape($result['pins'])]);
    }

    /** Only what the page needs to draw a pin - no keywords or other menu internals. */
    private function shape($pins): array
    {
        return $pins->map(fn ($p) => [
            'key' => $p['key'], 'label' => $p['label'], 'path' => $p['path'], 'url' => $p['url'], 'icon' => $p['icon'],
        ])->values()->all();
    }
}
