<?php

namespace Modules\AcademicCore\Http\Controllers;

use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\AcademicCore\Models\DocumentType;
use Modules\Foundation\Support\GuardsRestore;

class DocumentTypeController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:academic.view', only: ['index', 'show']),
            new Middleware('permission:academic.create', only: ['create', 'store']),
            new Middleware('permission:academic.edit', only: ['edit', 'update']),
            new Middleware('permission:academic.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return DocumentType::class;
    }

    public function index(Request $request)
    {
        $documentTypes = $this->scopeTrash(DocumentType::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name']))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('academiccore::document-types.index', compact('documentTypes'));
    }

    public function show(DocumentType $documentType)
    {
        return view('academiccore::document-types.show', compact('documentType'));
    }

    public function create()
    {
        return view('academiccore::document-types.form', ['documentType' => new DocumentType(['is_active' => true, 'sort_order' => 0])]);
    }

    public function store(Request $request)
    {
        DocumentType::create($this->validated($request));

        return redirect()->route('academic.document-types.index')->with('status', 'Document type saved.');
    }

    public function edit(DocumentType $documentType)
    {
        return view('academiccore::document-types.form', compact('documentType'));
    }

    public function update(Request $request, DocumentType $documentType)
    {
        $documentType->update($this->validated($request, $documentType));

        return redirect()->route('academic.document-types.index')->with('status', 'Document type saved.');
    }

    public function destroy(DocumentType $documentType)
    {
        $documentType->delete();

        return redirect()->route('academic.document-types.index')->with('status', __('kit.trashed', ['name' => $documentType->name]));
    }

    protected function restoreConflict(Model $model): ?string
    {
        return DocumentType::query()->where('name', $model->name)->whereKeyNot($model->id)->exists()
            ? __('a1.restore_name_taken', ['name' => $model->name])
            : null;
    }

    private function validated(Request $request, ?DocumentType $type = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', new UniqueScoped(DocumentType::class, 'name', $type?->id, __('a1.document_type_taken'))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $data['sort_order'] = $data['sort_order'] ?? 0;
        $data['is_required'] = $request->boolean('is_required');
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
