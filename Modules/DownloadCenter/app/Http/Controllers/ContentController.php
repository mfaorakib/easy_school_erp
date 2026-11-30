<?php

namespace Modules\DownloadCenter\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\DownloadCenter\Models\ContentType;
use Modules\DownloadCenter\Models\DownloadContent;

class ContentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:download_center.view', only: ['index']),
            new Middleware('permission:download_center.create', only: ['create', 'store']),
            new Middleware('permission:download_center.edit', only: ['edit', 'update']),
            new Middleware('permission:download_center.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        return view('downloadcenter::contents.index', [
            'contents' => DownloadContent::with(['type', 'schoolClass', 'section'])->latest()->paginate(20),
        ]);
    }

    public function create()
    {
        return view('downloadcenter::contents.form', $this->formData(new DownloadContent));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->requireSomethingToDownload($request, null);

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')->store('downloads', 'public');
        }
        unset($data['file']);

        $data['uploaded_by'] = auth()->id();
        $data['is_published'] = $request->boolean('is_published');

        DownloadContent::create($data);

        return redirect()->route('downloadcenter.contents.index')->with('status', 'Content added.');
    }

    public function edit(DownloadContent $content)
    {
        return view('downloadcenter::contents.form', $this->formData($content));
    }

    public function update(Request $request, DownloadContent $content)
    {
        $data = $this->validated($request);
        $this->requireSomethingToDownload($request, $content);

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')->store('downloads', 'public');
        }
        unset($data['file']);

        $data['is_published'] = $request->boolean('is_published');

        $content->update($data);

        return redirect()->route('downloadcenter.contents.index')->with('status', 'Content updated.');
    }

    public function destroy(DownloadContent $content)
    {
        $content->delete();

        return redirect()->route('downloadcenter.contents.index')->with('status', 'Content deleted.');
    }

    private function formData(DownloadContent $content): array
    {
        return [
            'content' => $content,
            'types' => ContentType::active()->orderBy('name')->get(),
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
        ];
    }

    /** An entry with neither a file nor a link gives students a title and nothing to open. */
    private function requireSomethingToDownload(Request $request, ?DownloadContent $existing): void
    {
        $hasFile = $request->hasFile('file') || filled($existing?->file_path);
        $hasLink = filled($request->input('external_url'));

        if (! $hasFile && ! $hasLink) {
            throw ValidationException::withMessages(['file' => 'Upload a file or give a link.']);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'content_type_id' => ['nullable', 'exists:content_types,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'class_id' => ['nullable', 'exists:classes,id'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'audiences' => ['array'],
            'audiences.*' => ['in:all,admin,teacher,student,parent'],
            'external_url' => ['nullable', 'url'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,mp3,mp4'],
            'publish_date' => ['nullable', 'date'],
            'is_published' => ['nullable', 'boolean'],
        ]);
    }
}
