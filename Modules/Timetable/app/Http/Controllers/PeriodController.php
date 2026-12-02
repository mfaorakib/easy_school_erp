<?php

namespace Modules\Timetable\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Timetable\Models\ClassPeriod;

class PeriodController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as protected restoreFromTrash;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:timetable.view', only: ['index', 'show']),
            new Middleware('permission:timetable.create', only: ['create', 'store']),
            new Middleware('permission:timetable.edit', only: ['edit', 'update']),
            new Middleware('permission:timetable.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return ClassPeriod::class;
    }

    public function index(Request $request)
    {
        $periods = $this->scopeTrash(ClassPeriod::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->ordered()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('timetable::periods.index', compact('periods'));
    }

    public function show(ClassPeriod $period)
    {
        return view('timetable::periods.show', compact('period'));
    }

    public function create()
    {
        return view('timetable::periods.form', ['period' => new ClassPeriod]);
    }

    public function store(Request $request)
    {
        ClassPeriod::create($this->validated($request));

        return redirect()->route('timetable.periods.index')->with('status', 'Period saved.');
    }

    public function edit(ClassPeriod $period)
    {
        return view('timetable::periods.form', compact('period'));
    }

    public function update(Request $request, ClassPeriod $period)
    {
        $period->update($this->validated($request));

        return redirect()->route('timetable.periods.index')->with('status', 'Period saved.');
    }

    public function destroy(ClassPeriod $period)
    {
        $period->delete();

        return redirect()->route('timetable.periods.index')->with('status', __('kit.trashed', ['name' => $period->name]));
    }

    /** A period brought back from the trash must not land on top of one that has since taken its time. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $period = $this->trashQuery()->findOrFail($id);

        if ($period->trashed() && $period->is_active && ($clash = $this->clashWith($period->start_time, $period->end_time, $period->id))) {
            return back()->with('error', __('a5.period_restore_overlap', ['name' => $period->name, 'other' => $clash->name, 'time' => $clash->timeLabel()]));
        }

        return $this->restoreFromTrash($request, $id);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'position' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $data['is_break'] = $request->boolean('is_break');
        $data['is_active'] = $request->boolean('is_active');
        $data['position'] = $request->input('position') ?: 0;

        // Two live periods running at the same moment cannot both be on one routine.
        $clash = ! $data['is_active'] ? null : $this->clashWith($data['start_time'], $data['end_time'], $request->route('period')?->id);

        if ($clash) {
            throw ValidationException::withMessages([
                'start_time' => "This overlaps the period \"{$clash->name}\" ({$clash->timeLabel()}).",
            ]);
        }

        return $data;
    }

    private function clashWith(mixed $start, mixed $end, ?int $ignoreId): ?ClassPeriod
    {
        return ClassPeriod::query()
            ->where('is_active', true)
            ->whereKeyNot($ignoreId ?? 0)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->first();
    }
}
