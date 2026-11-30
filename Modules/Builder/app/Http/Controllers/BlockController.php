<?php

namespace Modules\Builder\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Builder\Models\CmsBlock;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Services\BuilderService;
use Modules\Builder\Support\BlockData;
use Modules\Builder\Support\BlockType;

class BlockController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.pages.view', only: ['index']),
            new Middleware('permission:builder.pages.create', only: ['store', 'duplicate']),
            new Middleware('permission:builder.pages.edit', only: ['update', 'reorder', 'move']),
            new Middleware('permission:builder.pages.delete', only: ['destroy']),
        ];
    }

    public function index(CmsPage $page)
    {
        $page->load('blocks');
        $types = BlockType::grouped();

        return view('builder::blocks.index', compact('page', 'types'));
    }

    public function store(Request $request, CmsPage $page, BuilderService $builder)
    {
        $request->validate(['type' => ['required', 'string', Rule::in(BlockType::keys())]]);

        $block = $builder->addBlock($page, $request->type);

        return redirect()->route('builder.blocks.index', ['page' => $page->id, 'block' => $block->id])
            ->with('status', 'Section added.');
    }

    public function update(Request $request, CmsBlock $block, BuilderService $builder)
    {
        // The rules come from the block type's own field list, so a value of the
        // wrong type (text sent as an array, a string where rows belong), an
        // oversized one or an unsafe link is a 422 with a message, not a 500 -
        // and not stored to break the public page later.
        [$rules, $attributes] = BlockData::rules($block->type);
        $validated = $request->validate($rules, [], $attributes);

        // Only touch the parts the request actually carries: one that merely
        // flips visibility must not wipe the content.
        $builder->updateBlock(
            $block,
            $request->has('data') ? ($validated['data'] ?? []) : null,
            $request->boolean('is_visible'),
            $request->has('settings') ? ($validated['settings'] ?? []) : null,
        );

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('builder.blocks.index', ['page' => $block->page_id, 'block' => $block->id])
            ->with('status', 'Section saved.');
    }

    public function duplicate(CmsBlock $block, BuilderService $builder)
    {
        $copy = $builder->duplicateBlock($block);

        return redirect()->route('builder.blocks.index', ['page' => $block->page_id, 'block' => $copy->id])
            ->with('status', 'Section duplicated.');
    }

    /** Persist a new order from the drag-and-drop list. AJAX. */
    public function reorder(Request $request, CmsPage $page, BuilderService $builder)
    {
        $data = $request->validate([
            'order' => ['required', 'array', 'max:500'],
            'order.*' => ['integer', 'min:1'],
        ]);

        $builder->reorder($page, $data['order']);

        return response()->json(['ok' => true]);
    }

    public function move(Request $request, CmsBlock $block, BuilderService $builder)
    {
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        $builder->moveBlock($block, $data['direction']);

        return redirect()->route('builder.blocks.index', $block->page);
    }

    public function destroy(CmsBlock $block)
    {
        $page = $block->page;
        $block->delete();

        return redirect()->route('builder.blocks.index', $page)->with('status', 'Section removed.');
    }
}
