<?php

namespace Modules\Builder\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Modules\Builder\Models\CmsMenu;
use Modules\Builder\Models\CmsMenuItem;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Rules\SafeLink;

class MenuController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.settings.manage'),
        ];
    }

    public function index()
    {
        $header = CmsMenu::firstOrCreate(['location' => 'header'], ['title' => 'Main Menu']);
        $footer = CmsMenu::firstOrCreate(['location' => 'footer'], ['title' => 'Footer Menu']);

        // Root items first, each followed by its children (one level of nesting).
        foreach ([$header, $footer] as $menu) {
            $menu->load('items.pageAny');
        }

        $pages = CmsPage::orderBy('title')->get();

        return view('builder::menus.index', compact('header', 'footer', 'pages'));
    }

    public function addItem(Request $request, CmsMenu $menu)
    {
        $data = $this->validated($request, $menu);

        $position = (int) $menu->items()->where('parent_id', $data['parent_id'])->max('position') + 1;

        $menu->items()->create($data + ['position' => $position]);

        return redirect()->route('builder.menus.index')->with('status', 'Item added.');
    }

    public function updateItem(Request $request, CmsMenuItem $item)
    {
        $data = $this->validated($request, $item->menu, $item);

        // Moving an item under a different parent puts it last among its new siblings.
        if ((int) $data['parent_id'] !== (int) $item->parent_id) {
            $data['position'] = (int) $item->menu->items()->where('parent_id', $data['parent_id'])->max('position') + 1;
        }

        $item->update($data);

        return redirect()->route('builder.menus.index')->with('status', 'Item updated.');
    }

    public function moveItem(Request $request, CmsMenuItem $item)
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

        return redirect()->route('builder.menus.index');
    }

    public function removeItem(CmsMenuItem $item)
    {
        // Children hang off this entry; leaving them behind would orphan them.
        $item->children()->get()->each->delete();
        $item->delete();

        return redirect()->route('builder.menus.index')->with('status', 'Item removed.');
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
