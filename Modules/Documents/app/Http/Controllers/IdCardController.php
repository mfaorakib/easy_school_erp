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
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\IdCardTemplate;
use Modules\Documents\Services\DocumentPrintHistory;
use Modules\Documents\Services\DocumentService;
use Modules\HumanResource\Models\Staff;

class IdCardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:documents.generate'),
        ];
    }

    public function index(Request $request, DocumentPrintHistory $printHistory)
    {
        $templates = IdCardTemplate::active()->orderBy('name')->get();
        $history = DocumentGenerationLog::where('document_type', DocumentGenerationLog::TYPE_ID_CARD)
            ->with('generatedBy')
            ->latest('generated_at')
            ->limit(50)
            ->get();

        $templateId = $request->integer('template_id') ?: null;
        $template = $templateId ? IdCardTemplate::find($templateId) : null;

        $classId = $request->integer('class_id') ?: null;
        $sectionId = $request->integer('section_id') ?: null;

        $students = collect();
        $staff = collect();

        if ($template && $template->holder_type === 'student') {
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

        if ($template && $template->holder_type === 'staff') {
            $staff = Staff::where('is_active', true)->orderBy('full_name')->get();
        }

        // When each listed holder last had a card printed, so the clerk can see
        // who is still waiting instead of keeping it in their head.
        $holders    = $template?->holder_type === 'staff' ? $staff : $students;
        $printedAt  = $printHistory->lastPrintedFor(
            DocumentGenerationLog::TYPE_ID_CARD,
            $template?->holder_type ?? 'student',
            $holders->pluck('id')->all(),
        );

        // "Only those not printed yet" -- the reprint case, where re-selecting
        // by hand from a class list is where mistakes creep in.
        if ($request->boolean('unprinted_only')) {
            $holders = $holders->reject(fn ($h) => $printedAt->has($h->id))->values();

            if ($template?->holder_type === 'staff') {
                $staff = $holders;
            } else {
                $students = $holders;
            }
        }

        return view('documents::id_cards.index', compact('templates', 'template', 'templateId', 'classId', 'sectionId', 'students', 'staff', 'history', 'printedAt') + [
            'classes' => SchoolClass::active()->orderBy('name')->get(),
            'sections' => Section::active()->orderBy('name')->get(),
            'unprintedOnly' => $request->boolean('unprinted_only'),
        ]);
    }

    public function generate(Request $request, DocumentService $documents)
    {
        $request->validate([
            'template_id' => ['required', 'exists:id_card_templates,id'],
            'holder_ids' => ['required', 'array', 'min:1'],
            'holder_ids.*' => ['integer'],
        ]);

        $template = IdCardTemplate::findOrFail($request->template_id);

        $ids = $request->input('holder_ids', []);

        $holders = $template->holder_type === 'staff'
            ? Staff::whereIn('id', $ids)->get()
            : Student::whereIn('id', $ids)->get();

        $cards = $holders->map(fn ($h) => $documents->idCardData($template, $h))->all();
        $backCards = $template->back_enabled
            ? $holders->map(fn ($h) => $documents->idCardBackData($template, $h))->all()
            : [];

        DocumentGenerationLog::create([
            'document_type' => DocumentGenerationLog::TYPE_ID_CARD,
            'template_id'   => $template->id,
            'holder_type'   => $template->holder_type,
            'holder_ids'    => $holders->pluck('id')->all(),
            'holder_count'  => $holders->count(),
            'generated_by'  => Auth::id(),
            'generated_at'  => now(),
        ]);

        $rendered = view('documents::print.id_cards', compact('template', 'cards', 'backCards'));

        // HTML stays the default: a browser renders the card artwork and Bengali
        // best, and its "Save as PDF" is free. ?format=pdf is for what a browser
        // cannot do -- emailing a batch, or archiving what was issued.
        if ($request->get('format') === 'pdf') {
            $orientation = $template->orientation === 'landscape' ? 'L' : 'P';

            return BanglaPdf::stream($rendered->render(), 'id-cards.pdf', 'A4', $orientation);
        }

        return $rendered;
    }

    /** Re-renders a past generation exactly as it looked then — the same template + holder set, pulled from the history log instead of a fresh selection. */
    public function replay(Request $request, DocumentGenerationLog $log, DocumentService $documents)
    {
        abort_if($log->document_type !== DocumentGenerationLog::TYPE_ID_CARD, 404);

        $template = IdCardTemplate::findOrFail($log->template_id);

        $holders = $log->holder_type === 'staff'
            ? Staff::whereIn('id', $log->holder_ids)->get()
            : Student::whereIn('id', $log->holder_ids)->get();

        $cards = $holders->map(fn ($h) => $documents->idCardData($template, $h))->all();
        $backCards = $template->back_enabled
            ? $holders->map(fn ($h) => $documents->idCardBackData($template, $h))->all()
            : [];

        $rendered = view('documents::print.id_cards', compact('template', 'cards', 'backCards'));

        // HTML stays the default: a browser renders the card artwork and Bengali
        // best, and its "Save as PDF" is free. ?format=pdf is for what a browser
        // cannot do -- emailing a batch, or archiving what was issued.
        if ($request->get('format') === 'pdf') {
            $orientation = $template->orientation === 'landscape' ? 'L' : 'P';

            return BanglaPdf::stream($rendered->render(), 'id-cards.pdf', 'A4', $orientation);
        }

        return $rendered;
    }
}
