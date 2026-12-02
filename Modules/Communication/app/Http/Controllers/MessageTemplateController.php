<?php

namespace Modules\Communication\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\Communication\Models\MessageTemplate;

/** Reusable wording for "Send message", with the standard Active | Trash lifecycle. */
class MessageTemplateController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [new Middleware('permission:communication.notices')];
    }

    protected function trashModel(): string
    {
        return MessageTemplate::class;
    }

    public function index(Request $request)
    {
        $templates = $this->scopeTrash(MessageTemplate::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'title', 'body']))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('communication::templates.index', [
            'templates' => $templates,
            'categories' => $this->categories(),
        ]);
    }

    public function show(MessageTemplate $template)
    {
        return view('communication::templates.show', ['template' => $template, 'categories' => $this->categories()]);
    }

    public function create()
    {
        return view('communication::templates.form', ['template' => new MessageTemplate(['is_active' => true]), 'categories' => $this->categories()]);
    }

    public function store(Request $request)
    {
        $template = MessageTemplate::create($this->validated($request));

        return redirect()->route('communication.templates.index')->with('status', __('bc.template_created', ['name' => $template->name]));
    }

    public function edit(MessageTemplate $template)
    {
        return view('communication::templates.form', ['template' => $template, 'categories' => $this->categories()]);
    }

    public function update(Request $request, MessageTemplate $template)
    {
        $template->update($this->validated($request));

        return redirect()->route('communication.templates.index')->with('status', __('bc.template_updated', ['name' => $template->name]));
    }

    public function destroy(MessageTemplate $template)
    {
        $template->delete();

        return back()->with('status', __('kit.trashed', ['name' => $template->name]));
    }

    /**
     * Four ready-made starting points (fee due, absent today, exam result, holiday), written in the
     * language the person is using now. A button, not a seeder: nothing appears until someone asks for it,
     * and re-pressing it never duplicates a template that is already there.
     */
    public function samples()
    {
        $made = 0;
        foreach (['fee_due', 'absent', 'result', 'holiday'] as $key) {
            $made += MessageTemplate::firstOrCreate(
                ['name' => __('bc.sample_'.$key.'_name')],
                [
                    'category' => ['fee_due' => 'fee', 'absent' => 'attendance', 'result' => 'exam', 'holiday' => 'notice'][$key],
                    'title' => __('bc.sample_'.$key.'_title'), 'body' => __('bc.sample_'.$key.'_body'), 'is_active' => true,
                ],
            )->wasRecentlyCreated ? 1 : 0;
        }

        return redirect()->route('communication.templates.index')->with('status', __('bc.samples_added', ['n' => $made]));
    }

    /** @return array<string,string> */
    private function categories(): array
    {
        return collect(MessageTemplate::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('bc.cat_'.$c)])->all();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(MessageTemplate::CATEGORIES)],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
