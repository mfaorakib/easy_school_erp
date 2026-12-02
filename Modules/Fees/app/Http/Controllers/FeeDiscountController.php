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
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Support\PaymentChannel;

class FeeDiscountController extends Controller implements HasMiddleware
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
        return FeeDiscount::class;
    }

    public function index(Request $request)
    {
        $discounts = $this->scopeTrash(FeeDiscount::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code']))
            ->when(in_array($request->query('amount_type'), ['percentage', 'fixed'], true), fn ($q) => $q->where('amount_type', $request->query('amount_type')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('fees::discounts.index', compact('discounts'));
    }

    public function show(FeeDiscount $discount)
    {
        $applied = $discount->assignments()->with(['student', 'master.type'])->latest('fee_assignment_discount.id')
            ->paginate(10, pageName: 'applied_page');

        return view('fees::discounts.show', compact('discount', 'applied'));
    }

    public function create()
    {
        return view('fees::discounts.form', ['discount' => new FeeDiscount(['amount_type' => 'fixed', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        FeeDiscount::create($this->validated($request));

        return redirect()->route('fees.discounts.index')->with('status', __('a4.discount_created'));
    }

    public function edit(FeeDiscount $discount)
    {
        return view('fees::discounts.form', compact('discount'));
    }

    public function update(Request $request, FeeDiscount $discount)
    {
        $discount->update($this->validated($request, $discount));

        return redirect()->route('fees.discounts.index')->with('status', __('a4.discount_updated'));
    }

    public function destroy(FeeDiscount $discount)
    {
        if ($this->inUse($discount)) {
            return back()->with('error', __('a4.discount_in_use', ['name' => $discount->name]));
        }

        $discount->delete();

        return back()->with('status', __('kit.trashed', ['name' => $discount->name]));
    }

    /**
     * A discount that is applied to students' fees is part of what they owe: trashing
     * it would silently raise every one of those balances. Same guard in bulk.
     */
    protected function bulkDelete(Model $model): void
    {
        if ($this->inUse($model)) {
            throw PaymentChannel::inUse('discount is applied to fees');
        }

        $model->delete();
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($model->assignments()->withoutGlobalScopes()->exists()) {
            throw PaymentChannel::inUse('discount is applied to fees');
        }
    }

    private function inUse(Model $discount): bool
    {
        return $discount->assignments()->withoutGlobalScopes()->exists();
    }

    /** QA DC-1: percentage 1-100, amount above zero and capped, unique code. */
    private function validated(Request $request, ?FeeDiscount $discount = null): array
    {
        $isPercent = $request->input('amount_type') === 'percentage';

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('fee_discounts', 'code')->ignore($discount?->id)],
            'amount_type' => ['required', 'in:percentage,fixed'],
            // decimal(12,2) column; a percentage above 100 would discount more than the bill.
            'amount' => ['required', 'numeric', 'gt:0', $isPercent ? 'max:100' : 'max:9999999.99'],
        ], [
            'code.unique' => __('a4.unique_check_trash'),
            'amount.gt' => __('a4.amount_gt_zero'),
        ]);

        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : ($discount?->is_active ?? true);

        return $data;
    }
}
