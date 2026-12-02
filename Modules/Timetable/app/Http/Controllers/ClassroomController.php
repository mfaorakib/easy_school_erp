<?php

namespace Modules\Timetable\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Timetable\Models\Classroom;

class ClassroomController extends Controller implements HasMiddleware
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
        return Classroom::class;
    }

    public function index(Request $request)
    {
        $classrooms = $this->scopeTrash(Classroom::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['room_no']))
            ->orderBy('room_no')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('timetable::classrooms.index', compact('classrooms'));
    }

    public function show(Classroom $classroom)
    {
        return view('timetable::classrooms.show', compact('classroom'));
    }

    public function create()
    {
        return view('timetable::classrooms.form', ['classroom' => new Classroom]);
    }

    public function store(Request $request)
    {
        Classroom::create($this->validated($request));

        return redirect()->route('timetable.classrooms.index')->with('status', 'Classroom saved.');
    }

    public function edit(Classroom $classroom)
    {
        return view('timetable::classrooms.form', compact('classroom'));
    }

    public function update(Request $request, Classroom $classroom)
    {
        $classroom->update($this->validated($request, $classroom));

        return redirect()->route('timetable.classrooms.index')->with('status', 'Classroom saved.');
    }

    public function destroy(Classroom $classroom)
    {
        $classroom->delete();

        return redirect()->route('timetable.classrooms.index')->with('status', __('kit.trashed', ['name' => $classroom->room_no]));
    }

    /** A room that has since had its number taken by another room cannot come back as a twin of it. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $room = $this->trashQuery()->findOrFail($id);

        if ($room->trashed() && Classroom::where('room_no', $room->room_no)->whereKeyNot($room->id)->exists()) {
            return back()->with('error', __('a5.room_restore_exists', ['name' => $room->room_no]));
        }

        return $this->restoreFromTrash($request, $id);
    }

    /** `$classroom` is the row being edited (null on create) so an unchanged save doesn't collide with itself. */
    private function validated(Request $request, ?Classroom $classroom = null): array
    {
        $data = $request->validate([
            // Two rooms sharing a number can't be told apart on the timetable.
            'room_no' => ['required', 'string', 'max:50',
                new UniqueScoped(Classroom::class, 'room_no', $classroom?->id, 'A classroom with this room number already exists.')],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
