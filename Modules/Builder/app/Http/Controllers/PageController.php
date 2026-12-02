<?php

namespace Modules\Builder\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\CmsPage;
use Modules\Builder\Services\BuilderService;

class PageController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.pages.view', only: ['index', 'show']),
            new Middleware('permission:builder.pages.create', only: ['create', 'store']),
            new Middleware('permission:builder.pages.edit', only: ['edit', 'update', 'makeHome']),
            new Middleware('permission:builder.pages.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return CmsPage::class;
    }

    public function index(Request $request)
    {
        $pages = $this->scopeTrash(CmsPage::query()->withCount('blocks'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'slug']))
            ->when($request->query('status') === 'published', fn ($q) => $q->where('is_published', true))
            ->when($request->query('status') === 'draft', fn ($q) => $q->where('is_published', false))
            ->orderByDesc('is_home')
            ->orderBy('title')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('builder::pages.index', compact('pages'));
    }

    public function show(CmsPage $page)
    {
        $page->loadCount('blocks');

        return view('builder::pages.show', compact('page'));
    }

    public function create()
    {
        return view('builder::pages.form', ['page' => new CmsPage]);
    }

    public function store(Request $request, BuilderService $builder)
    {
        $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:150'],
            'meta_description' => ['nullable', 'string', 'max:255'],
        ]);

        $slug = $builder->uniqueSlug($request->filled('slug') ? $request->slug : $request->title);

        $page = CmsPage::create([
            'title' => $request->title,
            'slug' => $slug,
            'is_published' => $request->boolean('is_published'),
            'meta_description' => $request->meta_description,
        ]);

        return redirect()->route('builder.blocks.index', $page)
            ->with('status', __('a10.page_created'));
    }

    public function edit(CmsPage $page)
    {
        return view('builder::pages.form', compact('page'));
    }

    public function update(Request $request, CmsPage $page, BuilderService $builder)
    {
        $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'meta_description' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:150'],
        ]);

        $slug = $request->filled('slug')
            ? $builder->uniqueSlug($request->slug, $page->id)
            : $page->slug;

        $page->update([
            'title' => $request->title,
            'slug' => $slug,
            'is_published' => $request->boolean('is_published'),
            'meta_description' => $request->meta_description,
        ]);

        return redirect()->route('builder.pages.index')->with('status', __('a10.page_updated'));
    }

    public function destroy(CmsPage $page)
    {
        $page->delete();

        return redirect()->route('builder.pages.index')->with('status', __('kit.trashed', ['name' => $page->title]));
    }

    public function makeHome(CmsPage $page, BuilderService $builder)
    {
        $builder->markHome($page);

        return redirect()->back()->with('status', __('a10.home_set'));
    }
}
