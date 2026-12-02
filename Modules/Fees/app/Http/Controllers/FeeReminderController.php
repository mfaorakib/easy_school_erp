<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Fees\Services\FeeReminderService;

/**
 * Fees -> Reminders: the school's reminder rules, who would be reminded right now, and a "send now".
 *
 * The same service the daily `fees:remind-due` uses, so what this screen previews is exactly what the
 * schedule would do tomorrow morning.
 */
class FeeReminderController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:fees.masters.edit')];
    }

    public function __construct(private readonly FeeReminderService $reminders) {}

    public function edit(Request $request)
    {
        $candidates = $this->reminders->candidates();

        $perPage = TableQuery::perPage($request);
        $page = max(1, $request->integer('page', 1));
        $rows = new LengthAwarePaginator(
            $candidates->forPage($page, $perPage)->values(), $candidates->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $reachable = $candidates->filter(fn ($c) => $c['users']->isNotEmpty());

        return view('fees::reminders.edit', [
            'enabled' => $this->reminders->enabled(),
            'beforeDays' => $this->reminders->beforeDays(),
            'repeatDays' => $this->reminders->repeatDays(),
            'minAmount' => $this->reminders->minAmount(),
            'rows' => $rows,
            'stats' => [
                'owing' => $candidates->count(),
                'overdue' => $candidates->where('overdue', true)->count(),
                'will_send' => $reachable->where('cooling', false)->count(),
                'no_account' => $candidates->count() - $reachable->count(),
                'total' => (float) $candidates->sum('due'),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'before_days' => ['required', 'integer', 'min:0', 'max:60'],
            'repeat_days' => ['required', 'integer', 'min:1', 'max:90'],
            'min_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
        ]);

        $this->reminders->save($request->boolean('enabled'), (int) $data['before_days'], (int) $data['repeat_days'], (float) $data['min_amount']);

        return redirect()->route('fees.reminders.edit')->with('status', __('fr.rem_saved'));
    }

    /** A deliberate "send now". It still respects "not again within N days", so pressing it twice is harmless. */
    public function send()
    {
        $result = $this->reminders->run();

        return redirect()->route('fees.reminders.edit')->with('status', __('fr.reminded_n', [
            'n' => $result['sent'], 'recent' => $result['recent'], 'none' => $result['no_account'],
        ]));
    }
}
