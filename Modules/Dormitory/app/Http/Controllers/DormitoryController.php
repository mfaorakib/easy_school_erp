<?php

namespace Modules\Dormitory\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Dormitory\Models\Dormitory;

class DormitoryController extends Controller implements HasMiddleware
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
        return view('dormitory::dormitories.index', ['dormitories' => Dormitory::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('dormitory::dormitories.form', ['dormitory' => new Dormitory]);
    }

    public function store(Request $request)
    {
        Dormitory::create($this->validated($request));

        return redirect()->route('dormitory.dormitories.index')->with('status', 'Dormitory added.');
    }

    public function edit(Dormitory $dormitory)
    {
        return view('dormitory::dormitories.form', ['dormitory' => $dormitory]);
    }

    public function update(Request $request, Dormitory $dormitory)
    {
        $dormitory->update($this->validated($request));

        return redirect()->route('dormitory.dormitories.index')->with('status', 'Dormitory updated.');
    }

    public function destroy(Dormitory $dormitory)
    {
        $dormitory->delete();

        return redirect()->route('dormitory.dormitories.index')->with('status', 'Dormitory deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name'    => ['required', 'string', 'max:150'],
            'type'    => ['required', 'in:boys,girls,mixed'],
            'address' => ['nullable', 'string', 'max:200'],
            'note'    => ['nullable', 'string', 'max:255'],
        ]);
    }
}
