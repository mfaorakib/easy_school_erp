<?php

namespace Modules\Dormitory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Dormitory\Models\RoomType;

class RoomTypeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:dormitory.view', only: ['index', 'show']),
            new Middleware('permission:dormitory.create', only: ['create', 'store']),
            new Middleware('permission:dormitory.edit', only: ['edit', 'update']),
            new Middleware('permission:dormitory.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('dormitory::room_types.index', ['roomTypes' => RoomType::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('dormitory::room_types.form', ['roomType' => new RoomType]);
    }

    public function store(Request $request)
    {
        RoomType::create($this->validated($request));

        return redirect()->route('dormitory.room-types.index')->with('status', 'Room type added.');
    }

    public function edit(RoomType $roomType)
    {
        return view('dormitory::room_types.form', ['roomType' => $roomType]);
    }

    public function update(Request $request, RoomType $roomType)
    {
        $roomType->update($this->validated($request));

        return redirect()->route('dormitory.room-types.index')->with('status', 'Room type updated.');
    }

    public function destroy(RoomType $roomType)
    {
        $roomType->delete();

        return redirect()->route('dormitory.room-types.index')->with('status', 'Room type deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);
    }
}
