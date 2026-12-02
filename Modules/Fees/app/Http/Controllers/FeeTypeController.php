<?php

namespace Modules\Fees\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Support\PaymentChannel;

class FeeTypeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:fees.masters.view', only: ['index', 'show']),
            new Middleware('permission:fees.masters.create', only: ['create', 'store']),
            new Middleware('permission:fees.masters.edit', only: ['edit', 'update']),
            new Middleware('permission:fees.masters.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return FeeType::class;
    }

    public function index(Request $request)
    {
        $types = $this->scopeTrash(FeeType::query()->withCount('masters'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code', 'description']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::types.index', compact('types'));
    }

    public function show(FeeType $type)
    {
        $masters = $type->masters()->with(['group', 'schoolClass'])->latest()->paginate(10, pageName: 'fees_page');

        return view('fees::types.show', compact('type', 'masters'));
    }

    public function create()
    {
        return view('fees::types.form', ['type' => new FeeType(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        FeeType::create($this->validated($request));

        return redirect()->route('fees.types.index')->with('status', __('a4.type_created'));
    }

    public function edit(FeeType $type)
    {
        return view('fees::types.form', compact('type'));
    }

    public function update(Request $request, FeeType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('fees.types.index')->with('status', __('a4.type_updated'));
    }

    public function destroy(FeeType $type)
    {
        if ($this->inUse($type)) {
            return back()->with('error', __('a4.type_has_fees', ['name' => $type->name]));
        }

        $type->delete();

        return back()->with('status', __('kit.trashed', ['name' => $type->name]));
    }

    /** A type with fee-structure rows would leave them nameless — same guard as a single delete. */
    protected function bulkDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            throw PaymentChannel::inUse('type has fee structure rows');
        }

        $model->delete();
    }

    /** fee_masters cascade-delete with their type (and with them assignments + payments), so a type that has fees is never force-deleted. */
    protected function beforeForceDelete(Model $model): void
    {
        if ($model->masters()->allYears()->withTrashed()->exists()) {
            throw PaymentChannel::inUse('type has fee structure rows');
        }
    }

    private function inUse(Model $type): bool
    {
        return $type->masters()->allYears()->exists();
    }

    /** `$type` is the row being edited, so its own name/code don't clash with themselves. */
    private function validated(Request $request, ?FeeType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('fee_types', 'name')->ignore($type?->id)],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('fee_types', 'code')->ignore($type?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'name.unique' => __('a4.unique_check_trash'),
            'code.unique' => __('a4.unique_check_trash'),
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($type?->is_active ?? true);

        return $data;
    }
}
