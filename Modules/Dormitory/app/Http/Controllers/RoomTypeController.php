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
use Modules\Dormitory\Models\DormitoryRoom;
use Modules\Dormitory\Models\RoomType;

class RoomTypeController extends Controller implements HasMiddleware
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
        return RoomType::class;
    }

    public function index(Request $request)
    {
        $roomTypes = $this->scopeTrash(RoomType::query()->withCount('rooms'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('dormitory::room_types.index', compact('roomTypes'));
    }

    public function show(RoomType $roomType)
    {
        $rooms = $roomType->rooms()->with('dormitory')->withCount('allocations')->orderBy('room_no')
            ->paginate(10, ['*'], 'rooms_page')->withQueryString();

        return view('dormitory::room_types.show', compact('roomType', 'rooms'));
    }

    public function create()
    {
        return view('dormitory::room_types.form', ['roomType' => new RoomType(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        RoomType::create($this->validated($request));

        return redirect()->route('dormitory.room-types.index')->with('status', __('a8.room_type_added'));
    }

    public function edit(RoomType $roomType)
    {
        return view('dormitory::room_types.form', ['roomType' => $roomType]);
    }

    public function update(Request $request, RoomType $roomType)
    {
        $roomType->update($this->validated($request, $roomType));

        return redirect()->route('dormitory.room-types.index')->with('status', __('a8.room_type_updated'));
    }

    public function destroy(RoomType $roomType)
    {
        $roomType->delete();

        return redirect()->route('dormitory.room-types.index')->with('status', __('kit.trashed', ['name' => $roomType->name]));
    }

    /** A room keeps its type until someone changes it, so a type still in use stays. */
    protected function beforeForceDelete(Model $model): void
    {
        if (DormitoryRoom::withTrashed()->where('room_type_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'room type in use', [], new \RuntimeException('room type in use'));
        }
    }

    private function validated(Request $request, ?RoomType $roomType = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($roomType?->is_active ?? true);

        return $data;
    }
}
