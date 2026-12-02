<?php

namespace Modules\DownloadCenter\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\DownloadCenter\Models\ContentType;
use Modules\DownloadCenter\Models\DownloadContent;

class ContentController extends Controller implements HasMiddleware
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
        return DownloadContent::class;
    }

    public function index(Request $request)
    {
        $contents = $this->scopeTrash(DownloadContent::query()->with(['type', 'schoolClass', 'section']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'description', 'type.name']))
            ->when($request->integer('content_type_id'), fn ($q, $id) => $q->where('content_type_id', $id))
            ->when($request->integer('class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->latest()
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('downloadcenter::contents.index', [
            'contents' => $contents,
            'types' => ContentType::query()->orderBy('name')->pluck('name', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(DownloadContent $content)
    {
        $content->load(['type', 'schoolClass', 'section']);

        return view('downloadcenter::contents.show', compact('content'));
    }

    public function create()
    {
        return view('downloadcenter::contents.form', $this->formData(new DownloadContent));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->requireSomethingToDownload($request, null);

        $data['file_path'] = $request->hasFile('file') ? $this->storeUpload($request) : null;
        unset($data['file']);

        $data['uploaded_by'] = auth()->id();

        DownloadContent::create($data);

        return redirect()->route('downloadcenter.contents.index')->with('status', __('a9.content_created'));
    }

    public function edit(DownloadContent $content)
    {
        return view('downloadcenter::contents.form', $this->formData($content));
    }

    public function update(Request $request, DownloadContent $content)
    {
        $data = $this->validated($request);
        $this->requireSomethingToDownload($request, $content);

        unset($data['file']);

        if ($request->hasFile('file')) {
            $old = $content->file_path;
            $data['file_path'] = $this->storeUpload($request);
        }

        $content->update($data);

        // The replaced upload is no longer reachable from anywhere - remove it.
        if (isset($old) && $old !== $content->file_path) {
            $this->deleteStoredFile($old);
        }

        return redirect()->route('downloadcenter.contents.index')->with('status', __('a9.content_updated'));
    }

    public function destroy(DownloadContent $content)
    {
        $content->delete();

        return redirect()->route('downloadcenter.contents.index')->with('status', __('kit.trashed', ['name' => $content->title]));
    }

    /** Forever-deleting an entry also removes its uploaded file. */
    protected function beforeForceDelete(Model $model): void
    {
        $this->deleteStoredFile($model->file_path);
    }

    private function deleteStoredFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        Storage::disk(DownloadContent::DISK)->delete($path);
        Storage::disk('public')->delete($path); // an older upload not yet moved to the private disk
    }

    private function storeUpload(Request $request): string
    {
        return $request->file('file')->store('downloads', DownloadContent::DISK);
    }

    private function formData(DownloadContent $content): array
    {
        return [
            'content' => $content,
            'types' => ContentType::active()->orderBy('name')->pluck('name', 'id'),
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'sections' => Section::active()->orderBy('name')->pluck('name', 'id'),
        ];
    }

    /** An entry with neither a file nor a link gives students a title and nothing to open. */
    private function requireSomethingToDownload(Request $request, ?DownloadContent $existing): void
    {
        $hasFile = $request->hasFile('file') || filled($existing?->file_path);
        $hasLink = filled($request->input('external_url'));

        if (! $hasFile && ! $hasLink) {
            throw ValidationException::withMessages(['file' => __('a9.need_file_or_link')]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'content_type_id' => ['nullable', 'exists:content_types,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'audiences' => ['nullable', 'array'],
            'audiences.*' => ['in:all,admin,teacher,student,parent'],
            'external_url' => ['nullable', 'url:http,https', 'max:255'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,mp3,mp4'],
            'publish_date' => ['nullable', 'date', 'after:1999-12-31', 'before:2101-01-01'],
            'is_published' => ['nullable', 'boolean'],
        ]);

        // No box ticked = everyone (an empty list would hide it from every audience).
        $data['audiences'] = ! empty($data['audiences']) ? array_values($data['audiences']) : null;
        $data['is_published'] = $request->boolean('is_published');

        return $data;
    }
}
