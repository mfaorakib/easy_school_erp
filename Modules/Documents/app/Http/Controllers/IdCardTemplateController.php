<?php

namespace Modules\Documents\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Documents\Models\IdCardTemplate;

class IdCardTemplateController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** Upload field => the column that holds its stored path. */
    private const UPLOADS = [
        'logo' => 'logo_path',
        'background_image' => 'background_image_path',
        'signature' => 'signature_path',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:documents.templates.view', only: ['index', 'show']),
            new Middleware('permission:documents.templates.create', only: ['create', 'store']),
            new Middleware('permission:documents.templates.edit', only: ['edit', 'update']),
            new Middleware('permission:documents.templates.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return IdCardTemplate::class;
    }

    public function index(Request $request)
    {
        $templates = $this->scopeTrash(IdCardTemplate::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'title']))
            ->when(in_array($request->query('holder_type'), ['student', 'staff'], true), fn ($q) => $q->where('holder_type', $request->query('holder_type')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('documents::id-card-templates.index', compact('templates'));
    }

    public function show(IdCardTemplate $idCardTemplate)
    {
        return view('documents::id-card-templates.show', ['template' => $idCardTemplate]);
    }

    public function create()
    {
        return view('documents::id-card-templates.form', ['template' => new IdCardTemplate]);
    }

    public function store(Request $request)
    {
        IdCardTemplate::create($this->data($request));

        return redirect()->route('documents.idCardTemplates.index')->with('status', __('a9.template_saved'));
    }

    public function edit(IdCardTemplate $idCardTemplate)
    {
        return view('documents::id-card-templates.form', ['template' => $idCardTemplate]);
    }

    public function update(Request $request, IdCardTemplate $idCardTemplate)
    {
        $data = $this->data($request, $idCardTemplate);

        $replaced = [];
        foreach (self::UPLOADS as $field => $column) {
            if ($request->hasFile($field) && $idCardTemplate->{$column}) {
                $replaced[] = $idCardTemplate->{$column};
            }
        }

        $idCardTemplate->update($data);

        foreach ($replaced as $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()->route('documents.idCardTemplates.index')->with('status', __('a9.template_saved'));
    }

    public function destroy(IdCardTemplate $idCardTemplate)
    {
        $idCardTemplate->delete();

        return redirect()->route('documents.idCardTemplates.index')
            ->with('status', __('kit.trashed', ['name' => $idCardTemplate->name]));
    }

    /** Forever-deleting a template also removes the artwork uploaded for it. */
    protected function beforeForceDelete(Model $model): void
    {
        foreach (array_values(self::UPLOADS) as $column) {
            if ($model->{$column}) {
                Storage::disk('public')->delete($model->{$column});
            }
        }
    }

    private function data(Request $request, ?IdCardTemplate $template = null): array
    {
        $hex = ['regex:/^#[0-9a-fA-F]{6}$/'];

        $request->validate([
            // Counts trashed templates too (a restore would otherwise bring back a twin).
            'name' => ['required', 'string', 'max:255', Rule::unique('id_card_templates', 'name')->ignore($template?->id)],
            'holder_type' => ['required', 'in:student,staff'],
            'title' => ['nullable', 'string', 'max:255'],
            'background_color' => array_merge(['required', 'string', 'max:20'], $hex),
            'text_color' => array_merge(['required', 'string', 'max:20'], $hex),
            'orientation' => ['required', 'in:portrait,landscape'],
            'footer_text' => ['nullable', 'string', 'max:255'],
            'signature_label' => ['nullable', 'string', 'max:100'],
            'fields' => ['nullable', 'array'],
            'fields.*' => ['string', Rule::in(IdCardTemplate::AVAILABLE_FIELDS)],
            'logo' => ['nullable', 'image', 'max:2048'],
            'background_image' => ['nullable', 'image', 'max:4096'],
            'signature' => ['nullable', 'image', 'max:2048'],
            'back_title' => ['nullable', 'string', 'max:255'],
            'back_background_color' => array_merge(['nullable', 'string', 'max:20'], $hex),
            'back_text_color' => array_merge(['nullable', 'string', 'max:20'], $hex),
            'back_fields' => ['nullable', 'array'],
            'back_fields.*' => ['string', Rule::in(IdCardTemplate::AVAILABLE_BACK_FIELDS)],
            'back_note' => ['nullable', 'string', 'max:1000'],
            'back_footer_text' => ['nullable', 'string', 'max:255'],
        ], [
            'name.unique' => __('a9.template_duplicate'),
            'background_color.regex' => __('a9.color_format'),
            'text_color.regex' => __('a9.color_format'),
            'back_background_color.regex' => __('a9.color_format'),
            'back_text_color.regex' => __('a9.color_format'),
        ]);

        $data = $request->only(
            'name',
            'holder_type',
            'title',
            'background_color',
            'text_color',
            'orientation',
            'footer_text',
            'signature_label',
            'back_title',
            'back_background_color',
            'back_text_color',
            'back_note',
            'back_footer_text'
        );

        $data['fields'] = $request->input('fields', []);
        $data['back_fields'] = $request->input('back_fields', []);
        $data['is_active'] = $request->boolean('is_active');
        $data['back_enabled'] = $request->boolean('back_enabled');

        foreach (self::UPLOADS as $field => $column) {
            if ($request->hasFile($field)) {
                $data[$column] = $request->file($field)->store('documents', 'public');
            }
        }

        return $data;
    }
}
