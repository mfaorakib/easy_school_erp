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
use Modules\Dormitory\Models\Dormitory;
use Modules\Dormitory\Models\DormitoryRoom;

class DormitoryController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public const TYPES = ['boys', 'girls', 'mixed'];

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
        return Dormitory::class;
    }

    public function index(Request $request)
    {
        $dormitories = $this->scopeTrash(Dormitory::query()->withCount('rooms'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'address']))
            ->when(in_array($request->query('type'), self::TYPES, true), fn ($q) => $q->where('type', $request->query('type')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('dormitory::dormitories.index', compact('dormitories'));
    }

    public function show(Dormitory $dormitory)
    {
        $dormitory->loadCount('rooms');

        $rooms = $dormitory->rooms()->with('type')->withCount('allocations')->orderBy('room_no')
            ->paginate(10, ['*'], 'rooms_page')->withQueryString();

        return view('dormitory::dormitories.show', compact('dormitory', 'rooms'));
    }

    public function create()
    {
        return view('dormitory::dormitories.form', ['dormitory' => new Dormitory(['type' => 'boys', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        Dormitory::create($this->validated($request));

        return redirect()->route('dormitory.dormitories.index')->with('status', __('a8.dormitory_added'));
    }

    public function edit(Dormitory $dormitory)
    {
        return view('dormitory::dormitories.form', ['dormitory' => $dormitory]);
    }

    public function update(Request $request, Dormitory $dormitory)
    {
        $dormitory->update($this->validated($request, $dormitory));

        return redirect()->route('dormitory.dormitories.index')->with('status', __('a8.dormitory_updated'));
    }

    public function destroy(Dormitory $dormitory)
    {
        $dormitory->delete();

        return redirect()->route('dormitory.dormitories.index')->with('status', __('kit.trashed', ['name' => $dormitory->name]));
    }

    /** "Delete forever" would cascade away every room (and each room's allocations). */
    protected function beforeForceDelete(Model $model): void
    {
        if (DormitoryRoom::withTrashed()->where('dormitory_id', $model->getKey())->exists()) {
            throw new QueryException('mysql', 'dormitory in use', [], new \RuntimeException('dormitory in use'));
        }
    }

    private function validated(Request $request, ?Dormitory $dormitory = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:'.implode(',', self::TYPES)],
            'address' => ['nullable', 'string', 'max:200'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($dormitory?->is_active ?? true);

        return $data;
    }
}
