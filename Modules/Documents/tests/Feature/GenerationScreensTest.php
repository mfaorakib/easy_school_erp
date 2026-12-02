<?php

namespace Modules\Documents\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Documents\Models\CertificateTemplate;
use Modules\Documents\Models\DocumentGenerationLog;
use Modules\Documents\Models\IdCardTemplate;
use Tests\TestCase;

/** The ID card and certificate screens: a paginated picker, "everyone matching", history. */
class GenerationScreensTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{class_id:int,section_id:int} */
    private array $placement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
        $this->placement = $this->classAndSection();
    }

    private function admit(int $n): void
    {
        $admit = app(StudentAdmissionService::class);

        foreach (range(1, $n) as $i) {
            $admit->admit([
                'first_name' => sprintf('Pupil%02d', $i), 'guardian_name' => 'Guardian'.$i,
                'guardian_mobile' => sprintf('0171100%04d', $i),
            ] + $this->placement);
        }
    }

    private function idTemplate(): IdCardTemplate
    {
        return IdCardTemplate::create(['name' => 'Student card', 'holder_type' => 'student', 'background_color' => '#4f46e5', 'text_color' => '#ffffff', 'orientation' => 'portrait', 'is_active' => true]);
    }

    private function certTemplate(string $holder = 'student'): CertificateTemplate
    {
        return CertificateTemplate::create(['name' => 'Merit '.$holder, 'holder_type' => $holder, 'body' => '<p>{{name}}</p>', 'orientation' => 'landscape', 'is_active' => true]);
    }

    public function test_both_screens_render_with_nothing_chosen_and_with_a_template(): void
    {
        $this->admit(2);
        $card = $this->idTemplate();
        $cert = $this->certTemplate();
        $general = $this->certTemplate('general');

        $this->get(route('documents.idCards.index'))->assertOk();
        $this->get(route('documents.idCards.index', ['template_id' => $card->id]))->assertOk()->assertSee('Pupil01')->assertSee('Pupil02');
        $this->get(route('documents.certificates.index'))->assertOk();
        $this->get(route('documents.certificates.index', ['template_id' => $cert->id]))->assertOk()->assertSee('Pupil01');
        $this->get(route('documents.certificates.index', ['template_id' => $general->id]))->assertOk();
    }

    public function test_the_picker_is_paginated_searchable_and_numbered(): void
    {
        $this->admit(12);
        $card = $this->idTemplate();

        $this->get(route('documents.idCards.index', ['template_id' => $card->id, 'per_page' => 10]))
            ->assertOk()->assertViewHas('holders', fn ($p) => $p->total() === 12 && $p->count() === 10);

        $this->get(route('documents.idCards.index', ['template_id' => $card->id, 'per_page' => 10, 'page' => 2]))
            ->assertOk()->assertSee('Showing 11–12 of 12');

        $this->get(route('documents.idCards.index', ['template_id' => $card->id, 'q' => 'Pupil07']))
            ->assertOk()->assertSee('Pupil07')->assertDontSee('Pupil08');
    }

    public function test_everyone_matching_the_filters_is_printed_not_just_the_visible_page(): void
    {
        $this->admit(12);
        $card = $this->idTemplate();

        $this->post(route('documents.idCards.generate'), ['template_id' => $card->id, 'all_matching' => '1'])->assertOk();

        $log = DocumentGenerationLog::firstOrFail();
        $this->assertSame(12, $log->holder_count);
        $this->assertCount(12, $log->holder_ids);

        // "only those not printed yet" now matches nobody
        $this->get(route('documents.idCards.index', ['template_id' => $card->id, 'unprinted_only' => 1]))
            ->assertViewHas('holders', fn ($p) => $p->total() === 0);
        $this->post(route('documents.idCards.generate'), ['template_id' => $card->id, 'all_matching' => '1', 'unprinted_only' => '1'])
            ->assertSessionHasErrors('holder_ids');
    }

    public function test_ticked_rows_still_work_and_an_empty_selection_is_refused_for_cards(): void
    {
        $this->admit(3);
        $card = $this->idTemplate();
        $ids = \Modules\AcademicCore\Models\Student::orderBy('id')->pluck('id');

        $this->post(route('documents.idCards.generate'), ['template_id' => $card->id, 'holder_ids' => [$ids[0], $ids[1]]])->assertOk();
        $this->assertSame(2, DocumentGenerationLog::first()->holder_count);

        $this->post(route('documents.idCards.generate'), ['template_id' => $card->id])->assertSessionHasErrors('holder_ids');
    }

    public function test_certificates_for_a_general_template_need_no_holder_and_history_is_listed(): void
    {
        $general = $this->certTemplate('general');

        $this->post(route('documents.certificates.generate'), ['template_id' => $general->id])->assertOk();

        $log = DocumentGenerationLog::firstOrFail();
        $this->get(route('documents.certificates.index'))->assertOk()->assertSee('Merit general');
        $this->get(route('documents.certificates.replay', $log))->assertOk();
    }

    public function test_history_is_paginated_and_still_names_a_trashed_template(): void
    {
        $card = $this->idTemplate();
        foreach (range(1, 12) as $i) {
            DocumentGenerationLog::create([
                'document_type' => DocumentGenerationLog::TYPE_ID_CARD, 'template_id' => $card->id, 'holder_type' => 'student',
                'holder_ids' => [], 'holder_count' => $i, 'generated_by' => auth()->id(), 'generated_at' => now()->subMinutes($i),
            ]);
        }
        $card->delete();

        $this->get(route('documents.idCards.index'))->assertOk()
            ->assertViewHas('history', fn ($p) => $p->total() === 12 && $p->count() === 10)
            ->assertSee('Student card');
    }

    public function test_a_certificate_for_a_holder_with_a_document_number_survives_a_trashed_issuance(): void
    {
        $t = CertificateTemplate::create(['name' => 'TC', 'holder_type' => 'student', 'document_prefix' => 'TC', 'body' => '<p>{{document_no}}</p>', 'orientation' => 'portrait', 'is_active' => true]);
        $this->admit(1);
        $student = \Modules\AcademicCore\Models\Student::firstOrFail();

        $first = $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'holder_ids' => [$student->id]])->assertOk()->getContent();
        $issuance = \Modules\Documents\Models\DocumentIssuance::firstOrFail();
        $issuance->delete();

        // Used to hit the unique (template, holder) key with a second insert -> 500.
        $again = $this->post(route('documents.certificates.generate'), ['template_id' => $t->id, 'holder_ids' => [$student->id]])->assertOk()->getContent();

        $this->assertStringContainsString($issuance->document_no, $first);
        $this->assertStringContainsString($issuance->document_no, $again);
        $this->assertSame(1, \Modules\Documents\Models\DocumentIssuance::withTrashed()->count());
    }
}
