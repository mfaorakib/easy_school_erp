<?php

namespace Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\BanglaPdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\AcademicCore\Models\Section;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Models\StudentRecord;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Services\DocumentPrintHistory;
use Modules\Documents\Services\DocumentService;
use Modules\HumanResource\Models\Staff;

class CertificateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:documents.generate'),
        ];
    }

    public function index(Request $request, DocumentPrintHistory $printHistory)
    {
        $templates = CertificateTemplate::active()->orderBy('name')->get();
        $history = DocumentGenerationLog::where('document_type', DocumentGenerationLog::TYPE_CERTIFICATE)
            ->with('generatedBy')
            ->latest('generated_at')
            ->limit(50)
            ->get();

        $templateId = $request->integer('template_id') ?: null;
        $template = $templateId ? CertificateTemplate::find($templateId) : null;

        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $students = collect();
        $staff = collect();

        if ($template && $template->holder_type === CertificateTemplate::HOLDER_STUDENT) {
            $students = StudentRecord::live()
                ->when($classId, fn ($q) => $q->where('class_id', $classId))
                ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
                ->with('student')
                ->orderBy('roll_no')
                ->get()
                ->pluck('student')
                ->filter()
                ->values();
        }

        if ($template && $template->holder_type === CertificateTemplate::HOLDER_STAFF) {
            // Not filtered to active-only: an Experience Certificate is
            // typically issued to someone who has just LEFT (is_active
            // false), so they must still be pickable here.
            $staff = Staff::orderByDesc('is_active')->orderBy('full_name')->get();
        }

        $classes = SchoolClass::active()->orderBy('name')->get();
        $sections = Section::active()->orderBy('name')->get();

        // Same "who already has one" lookup the ID card screen uses, so the two
        // screens cannot disagree about what counts as already printed.
        $holders   = $template?->holder_type === CertificateTemplate::HOLDER_STAFF ? $staff : $students;
        $printedAt = $printHistory->lastPrintedFor(
            DocumentGenerationLog::TYPE_CERTIFICATE,
            $template?->holder_type ?? CertificateTemplate::HOLDER_STUDENT,
            $holders->pluck('id')->all(),
        );

        $unprintedOnly = $request->boolean('unprinted_only');

        if ($unprintedOnly) {
            $holders = $holders->reject(fn ($h) => $printedAt->has($h->id))->values();

            if ($template?->holder_type === CertificateTemplate::HOLDER_STAFF) {
                $staff = $holders;
            } else {
                $students = $holders;
            }
        }

        return view('documents::certificates.index', compact(
            'templates',
            'template',
            'templateId',
            'classId',
            'sectionId',
            'students',
            'staff',
            'classes',
            'sections',
            'history',
            'printedAt',
            'unprintedOnly'
        ));
    }

    public function generate(Request $request, DocumentService $documents)
    {
        $request->validate([
            'template_id'  => ['required', 'exists:certificate_templates,id'],
            'holder_ids'   => ['array'],
            'holder_ids.*' => ['integer'],
        ]);

        $template = CertificateTemplate::findOrFail($request->template_id);
        $ids = $request->input('holder_ids', []);

        if ($template->holder_type === CertificateTemplate::HOLDER_GENERAL || empty($ids)) {
            $docs = [[
                'name' => '',
                'body' => $documents->resolveCertificate($template, null),
            ]];
            $loggedHolderIds = [];
        } else {
            $holders = $template->holder_type === CertificateTemplate::HOLDER_STAFF
                ? Staff::whereIn('id', $ids)->get()
                : Student::whereIn('id', $ids)->get();

            $docs = $holders->map(fn ($h) => [
                'name' => $documents->holderName($h),
                'body' => $documents->resolveCertificate($template, $h),
            ])->all();
            $loggedHolderIds = $holders->pluck('id')->all();
        }

        DocumentGenerationLog::create([
            'document_type' => DocumentGenerationLog::TYPE_CERTIFICATE,
            'template_id'   => $template->id,
            'holder_type'   => $template->holder_type,
            'holder_ids'    => $loggedHolderIds,
            'holder_count'  => count($loggedHolderIds) ?: count($docs),
            'generated_by'  => Auth::id(),
            'generated_at'  => now(),
        ]);

        $rendered = view('documents::print.certificate', [
            'template'  => $template,
            'documents' => $docs,
        ]);

        // HTML stays the default (the browser renders the artwork and Bengali
        // best); ?format=pdf gives a file to email or archive. The paper turns
        // with the template -- a landscape certificate rendered onto portrait
        // would crop its own border.
        if ($request->get('format') === 'pdf') {
            $orientation = ($template->orientation ?? 'landscape') === 'landscape' ? 'L' : 'P';

            return BanglaPdf::stream($rendered->render(), 'certificates.pdf', 'A4', $orientation);
        }

        return $rendered;
    }

    /** Re-renders a past generation exactly as it looked then — the same template + holder set (or the general/no-holder body), pulled from the history log instead of a fresh selection. */
    public function replay(Request $request, DocumentGenerationLog $log, DocumentService $documents)
    {
        abort_if($log->document_type !== DocumentGenerationLog::TYPE_CERTIFICATE, 404);

        $template = CertificateTemplate::findOrFail($log->template_id);

        if ($template->holder_type === CertificateTemplate::HOLDER_GENERAL || empty($log->holder_ids)) {
            $docs = [[
                'name' => '',
                'body' => $documents->resolveCertificate($template, null),
            ]];
        } else {
            $holders = $log->holder_type === CertificateTemplate::HOLDER_STAFF
                ? Staff::whereIn('id', $log->holder_ids)->get()
                : Student::whereIn('id', $log->holder_ids)->get();

            $docs = $holders->map(fn ($h) => [
                'name' => $documents->holderName($h),
                'body' => $documents->resolveCertificate($template, $h),
            ])->all();
        }

        $rendered = view('documents::print.certificate', [
            'template'  => $template,
            'documents' => $docs,
        ]);

        // HTML stays the default (the browser renders the artwork and Bengali
        // best); ?format=pdf gives a file to email or archive. The paper turns
        // with the template -- a landscape certificate rendered onto portrait
        // would crop its own border.
        if ($request->get('format') === 'pdf') {
            $orientation = ($template->orientation ?? 'landscape') === 'landscape' ? 'L' : 'P';

            return BanglaPdf::stream($rendered->render(), 'certificates.pdf', 'A4', $orientation);
        }

        return $rendered;
    }
}
