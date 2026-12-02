<?php

namespace Modules\Documents\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\RichTextSanitizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Services\DocumentSerials;
use Modules\Documents\Services\DocumentService;

class CertificateTemplateController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    /** Upload field => the column that holds its stored path. */
    private const UPLOADS = [
        'header_image' => 'header_image_path',
        'background_image' => 'background_image_path',
        'signature_left' => 'signature_left_path',
        'signature_right' => 'signature_right_path',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:documents.templates.view', only: ['index', 'show', 'preview']),
            new Middleware('permission:documents.templates.create', only: ['create', 'store']),
            new Middleware('permission:documents.templates.edit', only: ['edit', 'update']),
            new Middleware('permission:documents.templates.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return CertificateTemplate::class;
    }

    public function index(Request $request)
    {
        $templates = $this->scopeTrash(CertificateTemplate::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'heading']))
            ->when(in_array($request->query('holder_type'), ['student', 'staff', 'general'], true), fn ($q) => $q->where('holder_type', $request->query('holder_type')))
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('documents::certificate-templates.index', compact('templates'));
    }

    public function show(CertificateTemplate $certificateTemplate)
    {
        return view('documents::certificate-templates.show', ['template' => $certificateTemplate]);
    }

    public function create(DocumentService $documents)
    {
        return view('documents::certificate-templates.form', [
            'template' => new CertificateTemplate,
            'placeholders' => $documents->placeholders(),
        ]);
    }

    public function store(Request $request, DocumentService $documents)
    {
        $data = $this->data($request, $documents);

        CertificateTemplate::create($data);

        return redirect()->route('documents.certificateTemplates.index')->with('status', __('a9.template_saved'));
    }

    public function edit(CertificateTemplate $certificateTemplate, DocumentService $documents)
    {
        return view('documents::certificate-templates.form', [
            'template' => $certificateTemplate,
            'placeholders' => $documents->placeholders(),
        ]);
    }

    public function update(Request $request, CertificateTemplate $certificateTemplate, DocumentService $documents)
    {
        $data = $this->data($request, $documents, $certificateTemplate);
        $replaced = $this->replacedPaths($request, $certificateTemplate);

        $certificateTemplate->update($data);

        foreach ($replaced as $path) {
            Storage::disk('public')->delete($path);
        }

        return redirect()->route('documents.certificateTemplates.index')->with('status', __('a9.template_saved'));
    }

    public function destroy(CertificateTemplate $certificateTemplate)
    {
        $certificateTemplate->delete();

        // (This used to say "Template saved." - QA item CERT-1.)
        return redirect()->route('documents.certificateTemplates.index')
            ->with('status', __('kit.trashed', ['name' => $certificateTemplate->name]));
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

    /**
     * Render the certificate with the form's CURRENT (possibly unsaved) values
     * against sample data - never touches DocumentIssuance/document numbering.
     * Reached via the form's "Preview" button (a formaction/formtarget="_blank"
     * on the same <form>, so every field - including a just-picked but
     * not-yet-saved image file - comes along in this one request).
     */
    public function preview(Request $request, DocumentService $documents)
    {
        // (no name rule: the preview shows the form as typed, and an edit's own name is not a duplicate of itself)
        $request->validate(Arr::except($this->rules(null), 'name') + ['template_id' => ['nullable', 'integer']]);

        $template = new CertificateTemplate($request->only(
            'holder_type', 'document_prefix', 'heading', 'body', 'orientation',
            'accent_color', 'font_family', 'border_style',
            'signature_left_label', 'signature_right_label',
        ));
        $template->name = 'Preview';

        $existing = $request->integer('template_id')
            ? CertificateTemplate::find($request->integer('template_id'))
            : null;

        foreach (self::UPLOADS as $field => $column) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $template->{$column} = 'data:'.$file->getMimeType().';base64,'.base64_encode(file_get_contents($file->getRealPath()));
            } elseif ($existing) {
                $template->{$column} = $existing->{$column};
            }
        }

        return view('documents::print.certificate', [
            'template' => $template,
            'documents' => [[
                'name' => 'Preview',
                'body' => $documents->previewBody($template),
                // a sample number, so a template with no {{serial_no}} of its own previews its footer line too (nothing is minted)
                'serial' => app(DocumentSerials::class)->format((int) date('Y'), 1),
            ]],
        ]);
    }

    /** Stored paths the incoming upload(s) are about to replace. */
    private function replacedPaths(Request $request, CertificateTemplate $template): array
    {
        $paths = [];

        foreach (self::UPLOADS as $field => $column) {
            if ($request->hasFile($field) && $template->{$column}) {
                $paths[] = $template->{$column};
            }
        }

        return $paths;
    }

    private function rules(?CertificateTemplate $template): array
    {
        return [
            // Counts trashed templates too (a restore would otherwise bring back a twin).
            'name' => ['required', 'string', 'max:255', Rule::unique('certificate_templates', 'name')->ignore($template?->id)],
            'holder_type' => ['required', 'in:student,staff,general'],
            'document_prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9_-]+$/'],
            'heading' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
            'orientation' => ['required', 'in:portrait,landscape'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'font_family' => ['nullable', 'in:serif,sans,elegant'],
            'border_style' => ['nullable', 'in:classic,simple,none'],
            'signature_left_label' => ['nullable', 'string', 'max:100'],
            'signature_right_label' => ['nullable', 'string', 'max:100'],
            'header_image' => ['nullable', 'image', 'max:4096'],
            'background_image' => ['nullable', 'image', 'max:4096'],
            'signature_left' => ['nullable', 'image', 'max:2048'],
            'signature_right' => ['nullable', 'image', 'max:2048'],
        ];
    }

    private function data(Request $request, DocumentService $documents, ?CertificateTemplate $template = null): array
    {
        $request->validate($this->rules($template), [
            'name.unique' => __('a9.template_duplicate'),
            'document_prefix.regex' => __('a9.prefix_format'),
            'accent_color.regex' => __('a9.color_format'),
        ]);

        // A mis-typed {{placeholder}} would print as a silent blank gap (CERT-1): say so now.
        $unknown = $documents->unknownPlaceholders($request->input('body'));
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'body' => __('a9.unknown_placeholders', ['list' => implode(', ', array_map(fn ($k) => '{{'.$k.'}}', $unknown))]),
            ]);
        }

        $data = $request->only(
            'name',
            'holder_type',
            'document_prefix',
            'heading',
            'orientation',
            'accent_color',
            'font_family',
            'border_style',
            'signature_left_label',
            'signature_right_label'
        );

        // The body is printed as raw HTML, so strip scripts/handlers when it is SAVED (XS-1);
        // it is sanitised again whenever it is rendered.
        $body = RichTextSanitizer::clean($request->input('body'));
        $data['body'] = $body === '' ? null : $body;

        $data['is_active'] = $request->boolean('is_active');

        foreach (self::UPLOADS as $field => $column) {
            if ($request->hasFile($field)) {
                $data[$column] = $request->file($field)->store('documents', 'public');
            }
        }

        return $data;
    }
}
