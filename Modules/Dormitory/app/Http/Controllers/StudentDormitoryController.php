<?php

namespace Modules\Dormitory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\Student;
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\StudentDormitory;
use Modules\Dormitory\Services\DormitoryService;
use RuntimeException;

/**
 * A student's room for the active year. "Delete" takes the student out of the room
 * (soft delete); the Trash tab lists the removed ones and Restore puts them back,
 * as long as the room still has a free bed.
 */
class StudentDormitoryController extends Controller implements HasMiddleware
{
    use ManagesTrash {
        restore as private baseRestore;
        bulk as private baseBulk;
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:dormitory.view', only: ['index', 'show']),
            new Middleware('permission:dormitory.edit', only: ['create', 'store', 'edit', 'update', 'unassign']),
            new Middleware('permission:dormitory.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    public function __construct(private readonly DormitoryService $service) {}

    protected function trashModel(): string
    {
        return StudentDormitory::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->student?->full_name ?? '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $allocations = $this->scopeTrash(
            StudentDormitory::query()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'room.dormitory']),
            $request
        )
            ->tap(fn ($q) => TableQuery::search($q, $request, ['student.full_name', 'student.admission_no', 'room.room_no', 'room.dormitory.name']))
            ->when($request->integer('dormitory_id'), fn ($q, $id) => $q->whereHas('room', fn ($r) => $r->where('dormitory_id', $id)))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('dormitory::students.index', [
            'allocations' => $allocations,
            'dormitories' => Dormitory::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(StudentDormitory $allocation)
    {
        $allocation->load(['student.liveRecord.schoolClass', 'student.liveRecord.section', 'student.gender', 'room.dormitory', 'room.type']);

        return view('dormitory::students.show', compact('allocation'));
    }

    public function create()
    {
        return view('dormitory::students.form', ['allocation' => new StudentDormitory] + $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id' => ['required', Rule::exists('students', 'id')->whereNull('deleted_at')],
            'dormitory_room_id' => ['required', Rule::exists('dormitory_rooms', 'id')->whereNull('deleted_at')],
        ]);

        return $this->place((int) $data['student_id'], (int) $data['dormitory_room_id']);
    }

    public function edit(StudentDormitory $allocation)
    {
        $allocation->load('student');

        return view('dormitory::students.form', compact('allocation') + $this->formData());
    }

    public function update(Request $request, StudentDormitory $allocation)
    {
        $data = $request->validate([
            'dormitory_room_id' => ['required', Rule::exists('dormitory_rooms', 'id')->whereNull('deleted_at')],
        ]);

        return $this->place($allocation->student_id, (int) $data['dormitory_room_id']);
    }

    public function destroy(StudentDormitory $allocation)
    {
        $allocation->delete();

        return redirect()->route('dormitory.students.index')->with('status', __('kit.trashed', ['name' => $this->trashName($allocation)]));
    }

    /** The older "Unassign" button posts the student's id. */
    public function unassign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required'],
        ]);

        $this->service->unassignStudent((int) $data['student_id']);

        return redirect()->back()->with('status', __('a8.removed'));
    }

    /** Restore puts the student back in the room, so the bed count and the gender rule still apply. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $row = $this->trashQuery()->findOrFail($id);

        if ($row->trashed() && ($why = $this->cannotRestore($row))) {
            return back()->with('error', $why);
        }

        return $this->baseRestore($request, $id);
    }

    public function bulk(Request $request): RedirectResponse
    {
        if ($request->input('action') !== 'restore') {
            return $this->baseBulk($request);
        }

        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['required'],
        ], ['ids.required' => __('kit.bulk_none')]);

        $done = $skipped = 0;
        foreach ($this->trashQuery()->whereKey($request->input('ids'))->get() as $row) {
            if (! $row->trashed() || $this->cannotRestore($row)) {
                $skipped++;

                continue;
            }
            $row->restore();
            $done++;
        }

        $back = back()->with('status', __('kit.bulk_restored', ['n' => $done]));

        return $skipped > 0 ? $back->with('error', __('kit.bulk_skipped', ['n' => $skipped])) : $back;
    }

    private function cannotRestore(StudentDormitory $row): ?string
    {
        $room = $row->room;

        if (! $room || $room->trashed()) {
            return __('a8.restore_room_first', ['name' => $room?->room_no ?? '#'.$row->dormitory_room_id]);
        }

        if ($room->free_beds < 1) {
            return __('a8.room_full', ['room' => $room->room_no, 'capacity' => $room->capacity]);
        }

        return null;
    }

    private function place(int $studentId, int $roomId): RedirectResponse
    {
        try {
            $this->service->assignStudent($studentId, $roomId);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['dormitory_room_id' => $e->getMessage()]);
        }

        return redirect()->route('dormitory.students.index')->with('status', __('a8.student_allocated'));
    }

    /** @return array<string, mixed> */
    private function formData(): array
    {
        return [
            'hasStudents' => Student::where('is_active', true)->exists(),
            // Rooms of a dormitory in the trash cannot take anyone.
            'rooms' => DormitoryRoom::where('is_active', true)->whereHas('dormitory')->with('dormitory')->withCount('allocations')->get(),
        ];
    }
}
