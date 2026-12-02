# UI kit & data standards (read this before touching any list / form / delete)

Standards the owner set for the WHOLE system. Every resource must follow them.

1. **Every list page** is server-paginated (`paginate()`), numbered (serial `#` continues across pages), searchable, polished, and mobile-friendly (cards on phones).
2. **Every row has View, Edit, Delete** (icon buttons) — plus **Restore** and **Force Delete** when the row is in the Trash.
3. **Soft delete everywhere.** Delete = soft delete. Each list has an **Active | Trash** tab; Trash rows can be **Restored** or **Force Deleted** (permanent, confirm dialog, only from Trash). Bulk select (checkboxes) offers Delete selected / Restore selected / Delete forever.
4. **Every form is built from the shared form components** (`<x-form>` + `<x-form.*>`) — one design, no hand-written `<input>` markup.
5. **Every dropdown is searchable** (automatic — `resources/js/ui.js` upgrades every `<select>`; use `<x-form.select>`).
6. **Checkboxes where a checkbox is the right control** (yes/no flags, "pick several of a few", bulk select) — not `<select>` Yes/No, not `<select multiple>`.
7. **Mobile first**: usable at 390px wide, no horizontal page scroll, targets ≥ 44px (the kit handles this if you use it).

Reference implementation (copy its shape): **Fees → Fee Groups**
`Modules/Fees/app/Http/Controllers/FeeGroupController.php`, `Modules/Fees/routes/web.php`,
`Modules/Fees/resources/views/groups/{index,form,show}.blade.php`, test `Modules/Fees/tests/Feature/FeeGroupTrashTest.php`.

## Backend contract

```php
use App\Core\Concerns\ManagesTrash;        // restore(), forceDestroy(), bulk()
use App\Core\Support\TableQuery;           // perPage(), search()

class FooController extends Controller implements HasMiddleware {
    use ManagesTrash;
    public static function middleware(): array { return [
        new Middleware('permission:foo.view',   only: ['index', 'show']),
        new Middleware('permission:foo.create', only: ['create', 'store']),
        new Middleware('permission:foo.edit',   only: ['edit', 'update']),
        new Middleware('permission:foo.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
    ]; }
    protected function trashModel(): string { return Foo::class; }   // model MUST use SoftDeletes

    public function index(Request $request) {
        $items = $this->scopeTrash(Foo::query(), $request)            // ?trashed=1 -> onlyTrashed()
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'code', 'student.name']))
            ->latest()
            ->paginate(TableQuery::perPage($request))                  // 10/20/50/100, default 20
            ->withQueryString();                                        // keeps ?q= ?trashed= ?per_page= across pages
        return view('foo::index', compact('items'));
    }
    public function destroy(Foo $foo) { $foo->delete(); return back()->with('status', __('kit.trashed', ['name' => $foo->name])); }
    protected function bulkDelete(Model $m): void { /* same guard as destroy(), if destroy() has one */ $m->delete(); }
    protected function beforeForceDelete(Model $m): void { /* unlink stored files etc. */ }
}
```
Routes (inside the module's existing group, BEFORE the resource so `bulk` is not read as an id):
```php
Route::trashRoutes('foos', FooController::class, 'foos');   // foos.bulk, foos.restore, foos.force
Route::resource('foos', FooController::class);               // include `show`
```
Rules
- Reuse existing permission names (`x.view/create/edit/delete`). Restore/force/bulk ride on `.delete`. Do NOT invent permissions; if one is truly missing, list it in your report.
- A model without `deleted_at`: add a migration in your module (`$table->softDeletes()`, guarded by `Schema::hasColumn`) and `use SoftDeletes` on the model. ~25 user-data tables were already done in `database/migrations/2026_11_30_200000_add_soft_deletes_to_user_data_tables.php`. Never soft-delete log/audit/pivot tables.
- Unique rules: Laravel's `unique` also counts trashed rows — keep that (DB unique indexes stay), and word the error so the user knows to check Trash.
- A "delete" that has a business guard (class has students, book is issued...) keeps its guard in `destroy()` AND `bulkDelete()`.
- Pivot/child rows owned by a parent are not listed on their own — no trash UI for them.
- Money / ledger / audit entries (payments, transactions, payslips, logs): "Delete" must not silently corrupt totals — either don't offer it (void/reverse instead, with a reason) or make it reverse the effect. Offer View always.
- Controllers with an unbounded `->get()`/`->all()` feeding a table → `paginate()`. (Dropdown option lists may stay `->get()`.)

## Blade: lists

```blade
<x-ui.page-head :title="__('ui.fee_groups')" :subtitle="optional" :back="optional url">
    <x-ui.btn-add :href="route('fees.groups.create')" can="fees.masters.create" />
</x-ui.page-head>

<x-ui.table :paginator="$items" search trash selectable :bulk="route('fees.groups.bulk')" bulk-can="fees.masters.delete">
    <x-slot:filters>   {{-- optional GET filters; they auto-submit on change --}}
        <x-form.select name="class_id" :options="$classes" :value="request('class_id')" placeholder="All classes" />
    </x-slot:filters>
    <x-slot:head><th>Name</th><th class="col-num">Amount</th><th>Status</th><th class="col-actions">Actions</th></x-slot:head>
    @foreach($items as $m)
        <x-ui.tr :loop="$loop" :row="$m">          {{-- adds the serial # and the bulk checkbox cells for you --}}
            <td><div class="ui-cell-title">{{ $m->name }}</div><div class="ui-cell-sub">{{ $m->code }}</div></td>
            <td class="col-num">{{ number_format($m->amount, 2) }}</td>
            <td><x-ui.badge :status="$m->status" /></td>
            <td class="ui-actions-cell">
                <x-ui.row-actions :view="route('x.show',$m)" view-can="x.view" :edit="route('x.edit',$m)" edit-can="x.edit"
                    :delete="route('x.destroy',$m)" delete-can="x.delete" :restore="route('x.restore',$m->id)" :force="route('x.force',$m->id)"
                    :trashed="$m->trashed()" :name="$m->name" />
            </td>
        </x-ui.tr>
    @endforeach
</x-ui.table>
```
- Props: `paginator`, `title`, `search` (true or placeholder), `trash`, `selectable`+`bulk`+`bulk-can` (one permission, or `:bulk-can="['a','b']"` = holding ANY shows the bar; add `bulk-delete-can` when the bar also carries non-delete actions, so the delete/restore/force buttons follow their own permission), `serial` (false to drop `#`), `per-page`. Omit `selectable` for tables with no bulk delete (money/ledger/child tables).
- **Number every row via `<x-ui.tr :loop="$loop">`** — keep the `<td>` count equal to the `<th>` count (mobile cards rely on it). Use `<x-slot:head>` for headings. Add `class="col-num"` for numbers, `col-fit` for narrow cells.
- Tables that are genuinely matrices/grids (timetable, marks entry, attendance sheet, report cross-tabs) keep their own `<table>`; add class `no-stack` if the mobile card layout would break them. They still get the page-head, form components, searchable selects and pagination where they list records.
- Tables NOT driven by a model list (report rows) may use `<x-ui.table>` without `trash`/`selectable`.
- Row actions: show only what applies; for a live row the kit shows View/Edit/Delete (icons on desktop, labelled buttons on phones). Extra buttons (Print, Approve...) go in the slot of `<x-ui.row-actions>` as `<a class="ui-act is-extra" title="…"><i class="fa-solid fa-print"></i><span>Print</span></a>`.
- Status words → `<x-ui.badge :status="…" />` (auto colour) or `tone="success|warning|danger|info|muted"`.
- Person/entity cells: `<div class="ui-cell-main"><span class="ui-avatar">A</span><div><div class="ui-cell-title">…</div><div class="ui-cell-sub">…</div></div></div>`.
- Detail ("View") page: `<x-ui.page-head :title :back>` + `<x-ui.detail :items="[label => value]" />` (slot for rich tiles) + related tables with `<x-ui.table>`.
- Empty state is automatic. Don't hand-write `.empty` divs.

## Blade: forms

```blade
<x-ui.page-head :title="…" :back="route('foo.index')" />
<x-form :action="$m->exists ? route('foo.update',$m) : route('foo.store')" :method="$m->exists ? 'PUT' : 'POST'"
        :model="$m" :cancel="route('foo.index')" :files="true">
    <x-form.section title="Basics" />
    <x-form.input name="name" label="Name" required maxlength="150" col="6" />
    <x-form.input type="date" name="date" label="Date" col="3" />
    <x-form.input name="amount" label="Amount" type="number" step="0.01" min="0" max="9999999" prefix="৳" col="3" />
    <x-form.select name="class_id" label="Class" :options="$classes" required col="6" />
    <x-form.select name="subject_ids[]" label="Subjects" :options="$subjects" multiple />       {{-- long lists: searchable multi-select --}}
    <x-form.checkbox-group name="days[]" label="Weekly off" :options="$days" :value="$m->days" />   {{-- short lists: checkboxes --}}
    <x-form.radio name="gender" label="Gender" :options="['male'=>'Male','female'=>'Female']" />
    <x-form.checkbox name="is_active" label="Active" :checked="$m->is_active ?? true" />
    <x-form.textarea name="notes" label="Notes" />
    <x-form.file name="photo" label="Photo" accept="image/*" :current="$m->photoUrl()" />
</x-form>
```
- `<x-form>` renders the card, CSRF, `@method`, error summary, a 12-col grid (`col="1..12"`, full width on phones) and the Save/Cancel bar. `:model` lets inputs read their value (old() wins). Pass `grid="false"` if you must lay out the body yourself (still use `<x-form.*>` controls inside).
- A form that only filters (GET) is a filter bar, not `<x-form>`: use the table's `filters` slot.
- Inline mini-forms (an "add" row above a table) must also use the components (`<x-form :card="false" …>`).
- Data-entry grids (one input per student per row) may keep their `<table>` but their cells still use real `<input>`/`<select>` (the kit enhances every select).
- Every number input gets `min`/`max` and the controller gets the matching `max:` rule (the QA report found many 500s from oversized numbers). Every date gets a sane range rule.

## Translation
Create `lang/{en,bn,ar}/<yourmodule>.php` for your own new strings (never edit `lang/*/ui.php` / `kit.php` — other agents work in parallel). Kit strings: `__('kit.*')`. Existing keys: `__('ui.*')`.

## Testing (mandatory)
- Your own test DB (never `easyschool_erp`, never the shared `easyschool_erp_test`): `DB_DATABASE=<yours> php artisan test --filter=...` (the DB already exists; RefreshDatabase migrates it).
- Per resource you convert: a trash-lifecycle test shaped like `FeeGroupTrashTest` (delete → trash tab → restore → force; bulk; pagination+serial; permission denied).
- Per bug you fix: a test that fails before the fix (verify the bug is STILL present first — many QA items were already fixed in earlier commits; skip and note those).
- Smoke: a test that GETs every index/create/show/edit page of your module as `super-admin` and asserts 200 — Blade errors are otherwise invisible to you.
- Do NOT run `php artisan migrate` on the dev DB, do NOT run `npm run build`, do NOT touch the user's Chrome. The lead does those.
