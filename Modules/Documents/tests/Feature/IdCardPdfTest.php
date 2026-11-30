<?php

namespace Modules\Documents\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Documents\Models\IdCardTemplate;
use Tests\TestCase;

/**
 * ID cards as PDF.
 *
 * Found in the browser: "Download PDF" on student ID cards returned a 500
 * (mPDF: "Uninitialized string offset 0") every time. The back of the card is
 * styled with CSS color-mix(), which mPDF cannot parse - it resolved to an
 * empty border colour and crashed while painting it. The certificate PDF,
 * which has no color-mix(), was fine.
 */
class IdCardPdfTest extends TestCase
{
    use RefreshDatabase;

    private IdCardTemplate $template;

    private int $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->template = IdCardTemplate::create([
            'name' => 'Student ID', 'holder_type' => 'student', 'title' => 'STUDENT IDENTITY CARD',
            'background_color' => '#4f46e5', 'text_color' => '#ffffff', 'orientation' => 'portrait',
            'fields' => ['name', 'class_section', 'admission_no'], 'is_active' => true,
            'back_enabled' => true, 'back_title' => 'Contact', 'back_background_color' => '#f8fafc',
            'back_text_color' => '#0f172a', 'back_fields' => ['guardian_name'], 'back_note' => 'If found, return.',
        ]);

        $this->student = app(StudentAdmissionService::class)->admit(['first_name' => 'Card'] + $this->classAndSection())->id;
    }

    private function generate(string $query = '')
    {
        return $this->post('/documents/id-cards/generate'.$query, [
            'template_id' => $this->template->id, 'holder_ids' => [$this->student],
        ]);
    }

    public function test_the_printable_page_has_no_color_mix_for_mpdf_to_choke_on(): void
    {
        $this->generate()->assertOk()->assertDontSee('color-mix(in srgb');
    }

    public function test_the_pdf_is_produced(): void
    {
        $response = $this->generate('?format=pdf');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_pdf_is_produced_for_three_digit_hex_colours_too(): void
    {
        $this->template->update(['back_text_color' => '#111', 'back_background_color' => '#eee', 'background_color' => '#f00']);

        $this->assertStringStartsWith('%PDF', $this->generate('?format=pdf')->getContent());
    }
}
