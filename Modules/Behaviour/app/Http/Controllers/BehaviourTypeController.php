<?php

namespace Modules\Behaviour\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Behaviour\Models\BehaviourType;

class BehaviourTypeController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:behaviour.view', only: ['index', 'show']),
            new Middleware('permission:behaviour.create', only: ['create', 'store']),
            new Middleware('permission:behaviour.edit', only: ['edit', 'update']),
            new Middleware('permission:behaviour.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('behaviour::types.index', ['types' => BehaviourType::orderBy('title')->get()]);
    }

    public function create()
    {
        return view('behaviour::types.form', ['type' => new BehaviourType]);
    }

    public function store(Request $request)
    {
        BehaviourType::create($this->validated($request));

        return redirect()->route('behaviour.types.index')->with('status', 'Behaviour type created.');
    }

    public function edit(BehaviourType $type)
    {
        return view('behaviour::types.form', compact('type'));
    }

    public function update(Request $request, BehaviourType $type)
    {
        $type->update($this->validated($request));

        return redirect()->route('behaviour.types.index')->with('status', 'Behaviour type updated.');
    }

    public function destroy(BehaviourType $type)
    {
        $type->delete();

        return redirect()->route('behaviour.types.index')->with('status', 'Behaviour type deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150',
                new UniqueScoped(BehaviourType::class, 'title', $request->route('type')?->id, 'A behaviour type with this title already exists.')],
            'point' => ['required', 'numeric', 'between:-1000,1000'],
        ]);
    }
}
