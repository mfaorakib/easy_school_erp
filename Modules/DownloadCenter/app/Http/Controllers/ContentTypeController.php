<?php

namespace Modules\DownloadCenter\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\DownloadCenter\Models\ContentType;

class ContentTypeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:download_center.view', only: ['index', 'show']),
            new Middleware('permission:download_center.create', only: ['create', 'store']),
            new Middleware('permission:download_center.edit', only: ['edit', 'update']),
            new Middleware('permission:download_center.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return ContentType::class;
    }

    public function index(Request $request)
    {
        $types = $this->scopeTrash(ContentType::query()->withCount('contents'), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('downloadcenter::types.index', compact('types'));
    }

    public function show(ContentType $type)
    {
        $type->loadCount('contents');

        return view('downloadcenter::types.show', compact('type'));
    }

    public function create()
    {
        return view('downloadcenter::types.form', ['type' => new ContentType]);
    }

    public function store(Request $request)
    {
        ContentType::create($this->validated($request));

        return redirect()->route('downloadcenter.types.index')->with('status', __('a9.type_created'));
    }

    public function edit(ContentType $type)
    {
        return view('downloadcenter::types.form', compact('type'));
    }

    public function update(Request $request, ContentType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('downloadcenter.types.index')->with('status', __('a9.type_updated'));
    }

    public function destroy(ContentType $type)
    {
        $type->delete();

        return redirect()->route('downloadcenter.types.index')->with('status', __('kit.trashed', ['name' => $type->name]));
    }

    private function validated(Request $request, ?ContentType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('content_types', 'name')->ignore($type?->id)],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.unique' => __('a9.type_duplicate'),
        ]);

        // An unticked box posts nothing; the create form's default stays "active".
        $data['is_active'] = $request->has('is_active') ? $request->boolean('is_active') : true;

        return $data;
    }
}
