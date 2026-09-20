<?php

namespace Modules\QuestionBank\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\QuestionBank\Models\QbPaper;
use Modules\QuestionBank\Models\QbPaperTemplate;

class QbPaperTemplateController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:qbank.view', only: ['edit', 'preview']),
            new Middleware('permission:qbank.edit', only: ['update']),
        ];
    }

    public function edit()
    {
        return view('questionbank::paper-template.form', ['template' => QbPaperTemplate::current()]);
    }

    public function update(Request $request)
    {
        $data = $this->data($request);

        $template = QbPaperTemplate::current();

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('question-bank', 'public');
        }

        $template->update($data);

        return redirect()->route('qb.paperTemplate.edit')->with('status', 'Paper design saved.');
    }

    /**
     * Render a sample paper with the form's CURRENT (possibly unsaved)
     * values — reached via the form's "Preview" button (formaction/formtarget
     * on the same <form>, so a just-picked but not-yet-saved logo comes along).
     */
    public function preview(Request $request)
    {
        $data = $this->data($request);

        $template = QbPaperTemplate::current()->replicate();
        $template->fill($data);

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $template->logo_path = 'data:'.$file->getMimeType().';base64,'.base64_encode(file_get_contents($file->getRealPath()));
        }

        $paper = QbPaper::with(['schoolClass', 'subject'])->latest()->first() ?? $this->samplePaper();
        $questions = $paper->exists ? $paper->questions()->with('options')->get() : collect();

        return view('questionbank::papers.print', [
            'paper'     => $paper,
            'questions' => $questions,
            'template'  => $template,
            'preview'   => true,
        ]);
    }

    private function data(Request $request): array
    {
        $request->validate([
            'accent_color'    => ['nullable', 'string', 'max:7'],
            'font_family'     => ['nullable', 'in:sans,serif,bangla'],
            'columns'         => ['nullable', 'integer', 'in:1,2'],
            'footer_note'     => ['nullable', 'string', 'max:255'],
            'show_watermark'  => ['nullable', 'boolean'],
            'watermark_text'  => ['nullable', 'string', 'max:60'],
            'logo'            => ['nullable', 'image', 'max:2048'],
        ]);

        return [
            'accent_color'    => $request->input('accent_color') ?: '#4f46e5',
            'font_family'     => $request->input('font_family', 'bangla'),
            'columns'         => $request->integer('columns') ?: 1,
            'footer_note'     => $request->input('footer_note'),
            'show_watermark'  => $request->boolean('show_watermark'),
            'watermark_text'  => $request->input('watermark_text'),
        ];
    }

    private function samplePaper(): QbPaper
    {
        $paper = new QbPaper([
            'name'         => 'Sample Paper',
            'total_marks'  => 100,
            'instructions' => 'Answer all questions.',
        ]);
        $paper->id = 0;

        return $paper;
    }
}
