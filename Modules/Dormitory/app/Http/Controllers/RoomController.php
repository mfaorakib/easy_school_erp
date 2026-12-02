<?php

namespace Modules\Dormitory\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\RoomType;
use Modules\Dormitory\Models\StudentDormitory;

class RoomController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:dormitory.view', only: ['index', 'show']),
            new Middleware('permission:dormitory.create', only: ['create', 'store']),
            new Middleware('permission:dormitory.edit', only: ['edit', 'update']),
            new Middleware('permission:dormitory.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return DormitoryRoom::class;
    }

    protected function trashName(Model $model): string
    {
        return __('a8.room_label', ['no' => $model->room_no]);
    }

    public function index(Request $request)
    {
        $rooms = $this->scopeTrash(DormitoryRoom::query()->with(['dormitory', 'type'])->withCount('allocations'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['room_no', 'dormitory.name', 'type.name']))
            ->when($request->integer('dormitory_id'), fn ($q, $id) => $q->where('dormitory_id', $id))
            ->when($request->integer('room_type_id'), fn ($q, $id) => $q->where('room_type_id', $id))
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('dormitory::rooms.index', [
            'rooms' => $rooms,
            'dormitories' => Dormitory::orderBy('name')->pluck('name', 'id'),
            'roomTypes' => RoomType::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(DormitoryRoom $room)
    {
        $room->load(['dormitory', 'type'])->loadCount('allocations');

        $allocations = $room->allocations()->with(['student.liveRecord.schoolClass', 'student.liveRecord.section'])
            ->latest('id')->paginate(10, ['*'], 'students_page')->withQueryString();

        return view('dormitory::rooms.show', compact('room', 'allocations'));
    }

    public function create()
    {
        return view('dormitory::rooms.form', $this->formData(new DormitoryRoom(['is_active' => true])));
    }

    public function store(Request $request)
    {
        DormitoryRoom::create($this->validated($request));

        return redirect()->route('dormitory.rooms.index')->with('status', __('a8.room_added'));
    }

    public function edit(DormitoryRoom $room)
    {
        return view('dormitory::rooms.form', $this->formData($room));
    }

    public function update(Request $request, DormitoryRoom $room)
    {
        $room->update($this->validated($request, $room));

        return redirect()->route('dormitory.rooms.index')->with('status', __('a8.room_updated'));
    }

    public function destroy(DormitoryRoom $room)
    {
        $room->delete();

        return redirect()->route('dormitory.rooms.index')->with('status', __('kit.trashed', ['name' => $this->trashName($room)]));
    }

    /** "Delete forever" would cascade away every student's allocation in the room. */
    protected function beforeForceDelete(Model $model): void
    {
        if (StudentDormitory::allYears()->withTrashed()->where('dormitory_room_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'room in use', [], new \RuntimeException('room in use'));
        }
    }

    private function formData(DormitoryRoom $room): array
    {
        return [
            'room' => $room,
            // The room's current dormitory / type stay selectable even if since switched off.
            'dormitories' => Dormitory::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $room->dormitory_id))->orderBy('name')->pluck('name', 'id'),
            'roomTypes' => RoomType::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $room->room_type_id))->orderBy('name')->pluck('name', 'id'),
        ];
    }

    private function validated(Request $request, ?DormitoryRoom $room = null): array
    {
        $data = $request->validate([
            'dormitory_id' => ['required', Rule::exists('dormitories', 'id')->whereNull('deleted_at')],
            'room_type_id' => ['nullable', Rule::exists('room_types', 'id')->whereNull('deleted_at')],
            'room_no' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:1000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($room?->is_active ?? true);

        return $data;
    }
}
