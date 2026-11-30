<?php

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\Timetable\Models\ClassPeriod;

class PeriodController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:timetable.view', only: ['index']),
            new Middleware('permission:timetable.create', only: ['create', 'store']),
            new Middleware('permission:timetable.edit', only: ['edit', 'update']),
            new Middleware('permission:timetable.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $periods = ClassPeriod::ordered()->get();

        return view('timetable::periods.index', compact('periods'));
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

        return redirect()->route('timetable.periods.index')->with('status', 'Period deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        $data['is_break'] = $request->boolean('is_break');
        $data['is_active'] = $request->boolean('is_active');
        $data['position'] = $request->input('position', 0);

        // Two live periods running at the same moment cannot both be on one routine.
        $clash = ! $data['is_active'] ? null : ClassPeriod::query()
            ->where('is_active', true)
            ->whereKeyNot($request->route('period')?->id ?? 0)
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->first();

        if ($clash) {
            throw ValidationException::withMessages([
                'start_time' => "This overlaps the period \"{$clash->name}\" ({$clash->timeLabel()}).",
            ]);
        }

        return $data;
    }
}
