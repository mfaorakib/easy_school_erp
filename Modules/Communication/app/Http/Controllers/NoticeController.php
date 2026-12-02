<?php

namespace Modules\Communication\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Communication\Models\Notice;

class NoticeController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        // One permission guards the whole notice board; restore / force / bulk ride on it too.
        return [
            new Middleware('permission:communication.notices'),
        ];
    }

    protected function trashModel(): string
    {
        return Notice::class;
    }

    public function index(Request $request)
    {
        $notices = $this->scopeTrash(Notice::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'description']))
            ->when($request->filled('published'), fn ($q) => $q->where('is_published', $request->boolean('published')))
            ->latest('notice_date')
            ->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('communication::notices.index', compact('notices'));
    }

    public function show(Notice $notice)
    {
        $notice->load('author');

        return view('communication::notices.show', compact('notice'));
    }

    public function create()
    {
        return view('communication::notices.form', ['notice' => new Notice]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();
        Notice::create($data);

        return redirect()->route('communication.notices.index')->with('status', __('a9.notice_created'));
    }

    public function edit(Notice $notice)
    {
        return view('communication::notices.form', ['notice' => $notice]);
    }

    public function update(Request $request, Notice $notice)
    {
        $notice->update($this->validated($request));

        return redirect()->route('communication.notices.index')->with('status', __('a9.notice_updated'));
    }

    public function destroy(Notice $notice)
    {
        $notice->delete();

        return redirect()->route('communication.notices.index')->with('status', __('kit.trashed', ['name' => $notice->title]));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'notice_date' => ['required', 'date', 'after:1999-12-31', 'before:2101-01-01'],
            'publish_date' => ['nullable', 'date', 'after:1999-12-31', 'before:2101-01-01'],
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*' => ['in:all,admin,teacher,student,parent'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        $data['is_published'] = $request->boolean('is_published');

        return $data;
    }
}
