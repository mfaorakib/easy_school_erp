<?php

namespace Modules\Library\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Library\Models\BookCategory;

class BookCategoryController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:library.view', only: ['index', 'show']),
            new Middleware('permission:library.create', only: ['create', 'store']),
            new Middleware('permission:library.edit', only: ['edit', 'update']),
            new Middleware('permission:library.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return BookCategory::class;
    }

    public function index(Request $request)
    {
        $categories = $this->scopeTrash(BookCategory::query()->withCount('books'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('library::categories.index', compact('categories'));
    }

    public function show(BookCategory $category)
    {
        $category->loadCount('books');

        return view('library::categories.show', compact('category'));
    }

    public function create()
    {
        return view('library::categories.form', ['category' => new BookCategory(['is_active' => true])]);
    }

    public function store(Request $request)
    {
        $category = BookCategory::create($this->validated($request));

        return redirect()->route('library.categories.index')->with('status', __('a7.created', ['name' => $category->name]));
    }

    public function edit(BookCategory $category)
    {
        return view('library::categories.form', compact('category'));
    }

    public function update(Request $request, BookCategory $category)
    {
        $category->update($this->validated($request));

        return redirect()->route('library.categories.index')->with('status', __('a7.updated', ['name' => $category->name]));
    }

    public function destroy(BookCategory $category)
    {
        $category->delete();

        return redirect()->route('library.categories.index')->with('status', __('kit.trashed', ['name' => $category->name]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150']]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
