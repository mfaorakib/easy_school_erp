<?php

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Services\ProxyService;

/**
 * The proxy board: pick a date, see who is away and which periods they leave uncovered, and give
 * every period a substitute who is actually free, all saved in one go.
 *
 * Assigning is `timetable.create`; changing or cancelling a proxy that is already saved from this
 * screen additionally needs `timetable.edit` (checked per row in the service).
 */
class ProxyBoardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:timetable.create'),
        ];
    }

    public function __construct(private readonly ProxyService $proxies) {}

    public function board(Request $request)
    {
        $date = $this->proxies->parseDate($request->query('date')) ?? now()->startOfDay();

        // "Add another absent teacher" posts one id; it joins the ones already added.
        $extra = $this->ids((array) $request->query('extra', []));
        if ($add = $this->ids([$request->query('add_teacher')])) {
            $extra = array_values(array_unique([...$extra, ...$add]));
        }

        $board = $this->proxies->board($date, $extra);

        return view('timetable::proxy.board', [
            'board' => $board,
            'date' => $date,
            'reasons' => $this->reasonOptions(),
            'canEdit' => (bool) $request->user()?->can('timetable.edit'),
            'yearBounds' => $this->proxies->yearBounds(),
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'extra' => ['nullable', 'array', 'max:60'],
            'extra.*' => ['integer', 'min:1'],
            'rows' => ['nullable', 'array', 'max:400'],
            'rows.*.substitute_id' => ['nullable', 'integer', 'min:1'],
            'rows.*.reason' => ['nullable', Rule::in(ProxyClass::REASONS)],
            'rows.*.notes' => ['nullable', 'string', 'max:'.ProxyService::NOTES_MAX],
            'rows.*.cancel' => ['nullable', 'boolean'],
            'mark_taken' => ['nullable', 'boolean'],
        ], [], [
            'date' => __('ui.date'),
            'rows.*.substitute_id' => __('p6.substitute'),
            'rows.*.reason' => __('p6.reason'),
            'rows.*.notes' => __('p6.notes'),
        ]);

        $date = $this->proxies->parseDate($data['date']);
        $extra = $this->ids($data['extra'] ?? []);

        $result = $this->proxies->saveBoard(
            $date,
            $data['rows'] ?? [],
            $extra,
            (bool) ($data['mark_taken'] ?? false),
            $request->user(),
            (bool) $request->user()?->can('timetable.edit'),
        );

        $total = $result['created'] + $result['updated'] + $result['cancelled'];

        return redirect()
            ->route('timetable.proxy.board', ['date' => $date->toDateString(), 'extra' => $extra ?: null])
            ->with('status', $total === 0
                ? __('p6.board_nothing_changed')
                : __('p6.board_saved', ['created' => $result['created'], 'updated' => $result['updated'], 'cancelled' => $result['cancelled']]));
    }

    /** @return array<string, string> reason value => translated label */
    private function reasonOptions(): array
    {
        return collect(ProxyClass::REASONS)->mapWithKeys(fn ($r) => [$r => __('p6.reason_'.$r)])->all();
    }

    /** Only whole positive numbers survive (a hand-edited ?extra[]= never reaches a query). */
    private function ids(array $values): array
    {
        return array_values(array_unique(array_map('intval', array_filter(
            $values,
            fn ($v) => (is_int($v) && $v > 0) || (is_string($v) && ctype_digit($v) && (int) $v > 0),
        ))));
    }
}
