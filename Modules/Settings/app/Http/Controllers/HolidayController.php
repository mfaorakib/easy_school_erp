<?php

namespace Modules\Settings\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Settings\Models\Holiday;

class HolidayController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** The longest single holiday. A year-sized "holiday" is a typo, not a holiday. */
    public const MAX_DAYS = 120;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings.view', only: ['index', 'show']),
            new Middleware('permission:settings.manage', only: ['create', 'store', 'edit', 'update', 'destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Holiday::class;
    }

    public function index(Request $request)
    {
        $holidays = $this->scopeTrash(Holiday::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'description']))
            ->orderByDesc('from_date')
            ->orderByDesc('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('settings::holidays.index', compact('holidays'));
    }

    public function show(Holiday $holiday)
    {
        return view('settings::holidays.show', compact('holiday'));
    }

    public function create()
    {
        return view('settings::holidays.form', ['holiday' => new Holiday]);
    }

    public function store(Request $request)
    {
        Holiday::create($this->validated($request));

        return redirect()->route('settings.holidays.index')->with('status', __('a10.holiday_saved'));
    }

    public function edit(Holiday $holiday)
    {
        return view('settings::holidays.form', compact('holiday'));
    }

    public function update(Request $request, Holiday $holiday)
    {
        $holiday->update($this->validated($request, $holiday));

        return redirect()->route('settings.holidays.index')->with('status', __('a10.holiday_saved'));
    }

    public function destroy(Holiday $holiday)
    {
        $holiday->delete();

        return redirect()->route('settings.holidays.index')->with('status', __('kit.trashed', ['name' => $holiday->title]));
    }

    private function validated(Request $request, ?Holiday $holiday = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'from_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date', 'before_or_equal:2100-12-31'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $from = Carbon::parse($data['from_date'])->startOfDay();
        $to = Carbon::parse($data['to_date'])->startOfDay();

        if ($from->diffInDays($to) + 1 > self::MAX_DAYS) {
            $this->fail('to_date', __('a10.holiday_too_long', ['max' => self::MAX_DAYS]));
        }

        // Two holidays on the same day would be counted twice (days off, attendance).
        $clash = Holiday::query()
            ->when($holiday, fn ($q) => $q->whereKeyNot($holiday->id))
            ->whereDate('from_date', '<=', $to)
            ->whereDate('to_date', '>=', $from)
            ->orderBy('from_date')
            ->first();

        if ($clash) {
            $this->fail('from_date', __('a10.holiday_overlaps', [
                'title' => $clash->title,
                'from' => $clash->from_date->format('d M Y'),
                'to' => $clash->to_date->format('d M Y'),
            ]));
        }

        return $data;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
