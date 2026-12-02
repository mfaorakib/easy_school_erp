<?php

namespace Modules\Builder\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Builder\Models\CmsMenu;
use Modules\Builder\Models\CmsMenuItem;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Rules\SafeLink;

/**
 * The website's header and footer menus, managed as one list of menu items (each belongs to
 * one of the two menus). The `menus.items.*` routes are the original per-item endpoints and
 * keep working; the resource routes (`menus.create`, `menus.edit`, ...) are the same
 * operations as proper screens.
 */
class MenuController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** The two fixed menu locations and the title each is created with. */
    private const LOCATIONS = ['header' => 'Main Menu', 'footer' => 'Footer Menu'];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.settings.manage'),
        ];
    }

    protected function trashModel(): string
    {
        return CmsMenuItem::class;
    }

    // ------------------------------------------------------------------ Screens

    public function index(Request $request)
    {
        $this->menus();

        $items = $this->scopeTrash(CmsMenuItem::query()->with(['menu', 'page', 'pageAny']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['label', 'url']))
            ->when(
                in_array($request->query('menu'), array_keys(self::LOCATIONS), true),
                fn ($q) => $q->whereHas('menu', fn ($m) => $m->where('location', $request->query('menu')))
            )
            // Each menu in turn, each top-level item followed by its sub-items.
            ->orderBy('menu_id')
            ->orderByRaw('(select p.position from cms_menu_items p where p.id = coalesce(cms_menu_items.parent_id, cms_menu_items.id))')
            ->orderByRaw('coalesce(cms_menu_items.parent_id, cms_menu_items.id)')
            ->orderByRaw('cms_menu_items.parent_id is not null')
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('builder::menus.index', compact('items'));
    }

    public function show(CmsMenuItem $item)
    {
        $item->load(['menu', 'page', 'pageAny', 'parent']);

        return view('builder::menus.show', compact('item'));
    }

    public function create(Request $request)
    {
        $this->menus();

        $item = new CmsMenuItem;
        $item->menu_id = optional(CmsMenu::where('location', $request->query('menu'))->first())->id;

        return view('builder::menus.form', $this->formData($item));
    }

    public function edit(CmsMenuItem $item)
    {
        return view('builder::menus.form', $this->formData($item));
    }

    // ------------------------------------------------------------------ Writes

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['menu' => ['required', Rule::in(array_keys(self::LOCATIONS))]]);

        return $this->createItem($request, $this->menuAt($request->input('menu')));
    }

    public function update(Request $request, CmsMenuItem $item): RedirectResponse
    {
        return $this->updateItem($request, $item);
    }

    public function destroy(CmsMenuItem $item): RedirectResponse
    {
        return $this->removeItem($item);
    }

    /** Original endpoint: add an item to a menu. */
    public function addItem(Request $request, CmsMenu $menu): RedirectResponse
    {
        return $this->createItem($request, $menu);
    }

    public function updateItem(Request $request, CmsMenuItem $item): RedirectResponse
    {
        $data = $this->validated($request, $item->menu, $item);

        // Moving an item under a different parent puts it last among its new siblings.
        if ((int) $data['parent_id'] !== (int) $item->parent_id) {
            $data['position'] = (int) $item->menu->items()->where('parent_id', $data['parent_id'])->max('position') + 1;
        }

        $item->update($data);

        return redirect()->route('builder.menus.index')->with('status', __('a10.item_updated'));
    }

    public function moveItem(Request $request, CmsMenuItem $item): RedirectResponse
    {
        $dir = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        // Siblings only: items sharing this item's parent (or the roots).
        $siblings = $item->menu->items()
            ->where('parent_id', $item->parent_id)
            ->get()
            ->values();

        $idx = $siblings->search(fn ($x) => $x->id === $item->id);
        $swap = $dir === 'up' ? $idx - 1 : $idx + 1;

        if ($idx !== false && $swap >= 0 && $swap < $siblings->count()) {
            $order = $siblings->pluck('id')->all();
            [$order[$idx], $order[$swap]] = [$order[$swap], $order[$idx]];

            // Renumber rather than swap two values, so equal positions can't stall a move.
            DB::transaction(function () use ($order) {
                foreach ($order as $i => $id) {
                    CmsMenuItem::whereKey($id)->update(['position' => $i + 1]);
                }
            });
        }

        return redirect()->back();
    }

    public function removeItem(CmsMenuItem $item): RedirectResponse
    {
        // Children hang off this entry; leaving them behind would orphan them.
        $item->children()->get()->each->delete();
        $item->delete();

        return redirect()->route('builder.menus.index')->with('status', __('kit.trashed', ['name' => $item->label]));
    }

    // ------------------------------------------------------------------ Trash

    /** A bulk delete takes sub-items along, exactly as a single delete does. */
    protected function bulkDelete(Model $model): void
    {
        $model->children()->get()->each->delete();
        $model->delete();
    }

    /** Restoring an item brings its sub-items back with it; a sub-item needs its parent live first. */
    public function restore(Request $request, $id): RedirectResponse
    {
        $item = CmsMenuItem::withTrashed()->findOrFail($id);

        if ($item->parent_id && CmsMenuItem::onlyTrashed()->whereKey($item->parent_id)->exists()) {
            return back()->with('error', __('a10.restore_parent_first'));
        }

        if ($item->trashed()) {
            $item->restore();
            $item->children()->onlyTrashed()->get()->each->restore();
        }

        return back()->with('status', __('kit.restored', ['name' => $item->label]));
    }

    // ------------------------------------------------------------------ Helpers

    /** Both menus exist from the first visit on. @return array<string,CmsMenu> */
    private function menus(): array
    {
        $out = [];

        foreach (self::LOCATIONS as $location => $title) {
            $out[$location] = CmsMenu::firstOrCreate(['location' => $location], ['title' => $title]);
        }

        return $out;
    }

    private function menuAt(string $location): CmsMenu
    {
        return $this->menus()[$location];
    }

    private function createItem(Request $request, CmsMenu $menu): RedirectResponse
    {
        $data = $this->validated($request, $menu);

        $position = (int) $menu->items()->where('parent_id', $data['parent_id'])->max('position') + 1;

        $menu->items()->create($data + ['position' => $position]);

        return redirect()->route('builder.menus.index')->with('status', __('a10.item_added'));
    }

    /** @return array<string,mixed> */
    private function formData(CmsMenuItem $item): array
    {
        $menus = $this->menus();
        $roots = CmsMenuItem::whereNull('parent_id')
            ->when($item->exists, fn ($q) => $q->where('menu_id', $item->menu_id)->whereKeyNot($item->id))
            ->orderBy('menu_id')->orderBy('position')->orderBy('id')
            ->get()
            ->groupBy('menu_id');

        // Parent choices, grouped by the menu they belong to.
        $parents = [];
        foreach ($menus as $menu) {
            if ($roots->has($menu->id)) {
                $parents[$menu->title] = $roots->get($menu->id)->pluck('label', 'id')->all();
            }
        }

        return [
            'item' => $item,
            'menus' => collect($menus)->mapWithKeys(fn ($m, $loc) => [$loc => $m->title])->all(),
            'currentMenu' => $item->exists ? $item->menu : ($item->menu_id ? CmsMenu::find($item->menu_id) : null),
            'parents' => $parents,
            'pages' => CmsPage::orderBy('title')->get(),
            'hasChildren' => $item->exists && $item->children()->exists(),
        ];
    }

    /**
     * @return array{label:string,page_id:?int,url:?string,parent_id:?int,open_new_tab:bool}
     */
    private function validated(Request $request, CmsMenu $menu, ?CmsMenuItem $item = null): array
    {
        $validator = validator($request->all(), [
            'label' => ['required', 'string', 'max:120'],
            'page_id' => [
                'bail', 'nullable', 'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($item) {
                    if (! $value) {
                        return;
                    }

                    $page = CmsPage::find($value); // deleted pages aren't found

                    if (! $page) {
                        $fail('That page no longer exists.');
                    } elseif (! $page->is_published && (int) ($item?->page_id) !== (int) $page->id) {
                        // An existing link may stay while its page is a draft (the
                        // menu screen flags it); a new one would be a dead end.
                        $fail('That page is a draft, so the menu link would lead nowhere. Publish the page first.');
                    }
                },
            ],
            'url' => ['nullable', 'string', 'max:255', new SafeLink],
            'open_new_tab' => ['nullable', 'boolean'],
            'parent_id' => [
                'bail', 'nullable', 'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($menu, $item) {
                    if (! $value) {
                        return;
                    }

                    $parent = CmsMenuItem::where('menu_id', $menu->id)->find($value);

                    if (! $parent || $parent->parent_id !== null) {
                        $fail('Pick a top-level item of this menu as the parent.');
                    } elseif ($item && ($parent->id === $item->id || $item->children()->exists())) {
                        $fail('An item that has sub-items can\'t be placed under another item.');
                    }
                },
            ],
        ], [], ['page_id' => 'page', 'url' => 'URL', 'parent_id' => 'parent']);

        $validator->after(function ($v) use ($request) {
            if (! $request->filled('page_id') && ! $request->filled('url')) {
                $v->errors()->add('url', 'Pick a page or enter a URL.');
            } elseif ($request->filled('page_id') && $request->filled('url')) {
                // Both would silently ignore one of them (the page wins on the site).
                $v->errors()->add('url', __('a10.menu_page_or_url'));
            }
        });

        $data = $validator->validate();

        return [
            'label' => $data['label'],
            'page_id' => ! empty($data['page_id']) ? (int) $data['page_id'] : null,
            'url' => $data['url'] ?? null,
            'parent_id' => ! empty($data['parent_id']) ? (int) $data['parent_id'] : null,
            'open_new_tab' => (bool) ($data['open_new_tab'] ?? false),
        ];
    }
}
