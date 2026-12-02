<?php

namespace Modules\Accounting\Http\Controllers;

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
use Modules\Accounting\Http\Controllers\Concerns\GuardsBulkDelete;
use Modules\Accounting\Models\AccountHead;
use Modules\Accounting\Services\AccountingService;

class AccountHeadController extends Controller implements HasMiddleware
{
    use GuardsBulkDelete;
    use ManagesTrash { bulk as protected trashBulk; }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['index', 'show']),
            new Middleware('permission:accounting.create', only: ['create', 'store']),
            new Middleware('permission:accounting.edit', only: ['edit', 'update']),
            new Middleware('permission:accounting.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return AccountHead::class;
    }

    public function index(Request $request, AccountingService $accounting)
    {
        // The heads the other modules post to exist from the first visit (QA A-4).
        $accounting->ensureSystemHeads();

        $type = in_array($request->input('type'), ['income', 'expense'], true) ? $request->input('type') : null;

        $heads = $this->scopeTrash(AccountHead::query()->withCount('transactions'), $request)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'description']))
            ->orderBy('type')
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('accounting::heads.index', compact('heads', 'type'));
    }

    public function show(AccountHead $head)
    {
        $head->loadCount('transactions');

        $recent = $head->transactions()->with('bankAccount')->orderByDesc('transaction_date')->orderByDesc('id')->limit(10)->get();

        return view('accounting::heads.show', compact('head', 'recent'));
    }

    public function create()
    {
        return view('accounting::heads.form', ['head' => new AccountHead]);
    }

    public function store(Request $request)
    {
        AccountHead::create($this->validated($request));

        return redirect()->route('accounting.heads.index')->with('status', __('a3.head_saved'));
    }

    public function edit(AccountHead $head)
    {
        return view('accounting::heads.form', compact('head'));
    }

    public function update(Request $request, AccountHead $head)
    {
        $data = $this->validated($request, $head);

        // A head with history keeps its type: moving it would turn past income into expense.
        if ($data['type'] !== $head->type && $head->transactions()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['type' => __('a3.head_type_locked')]);
        }

        $head->update($data);

        return redirect()->route('accounting.heads.index')->with('status', __('a3.head_saved'));
    }

    public function destroy(AccountHead $head): RedirectResponse
    {
        if ($reason = $this->deleteBlocker($head)) {
            return back()->with('error', $reason);
        }

        $head->delete();

        return redirect()->route('accounting.heads.index')->with('status', __('kit.trashed', ['name' => $head->name]));
    }

    public function bulk(Request $request): RedirectResponse
    {
        return $this->guardedBulk($request, fn () => $this->trashBulk($request));
    }

    protected function deleteBlocker(Model $model): ?string
    {
        return $model->transactions()->withTrashed()->exists() ? __('a3.head_in_use') : null;
    }

    private function validated(Request $request, ?AccountHead $head = null): array
    {
        $type = $request->input('type');

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:200',
                Rule::unique('account_heads', 'name')->where('type', in_array($type, ['income', 'expense'], true) ? $type : 'x')->ignore($head?->id),
            ],
            'type' => ['required', 'in:income,expense'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.unique' => __('a3.head_name_taken'),
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
