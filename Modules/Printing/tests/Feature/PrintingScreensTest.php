<?php

namespace Modules\Printing\Tests\Feature;

use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Examination\Models\Exam;
use Modules\Foundation\Services\SettingService;
use Tests\TestCase;

/**
 * The Print Center screens: every page renders (Blade errors are invisible otherwise), the
 * student pickers are paginated with a "whole section" button, and QA SP-1 - the seat plan
 * print names the institution.
 */
class PrintingScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    public function test_every_print_center_page_renders(): void
    {
        $cs = $this->classAndSection();
        app(StudentAdmissionService::class)->admit(['first_name' => 'Nusrat'] + $cs);
        $exam = Exam::create(['name' => 'Half Yearly', 'is_active' => true]);

        $pick = '?class_id='.$cs['class_id'].'&section_id='.$cs['section_id'];

        $urls = [
            '/printing', '/printing/tabulation', '/printing/routine',
            '/printing/marksheet', '/printing/marksheet'.$pick, '/printing/marksheet'.$pick.'&exam_id='.$exam->id,
            '/printing/progress-card', '/printing/progress-card'.$pick, '/printing/progress-card'.$pick.'&q=Nusrat',
            '/printing/invoice', '/printing/invoice'.$pick,
            '/printing/seat-plan', '/printing/seat-plan?q=Half',
            "/printing/seat-plan/{$exam->id}/all",
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/printing/progress-card'.$pick)->assertSee('Nusrat')->assertSee('Print whole section');
        $this->get('/printing/seat-plan')->assertSee('Half Yearly')->assertSee('No seat plan yet');
        $this->get('/printing')->assertSee('Seat Plan');
    }

    public function test_the_whole_section_can_be_printed_without_ticking_every_student(): void
    {
        $cs = $this->classAndSection();
        $service = app(StudentAdmissionService::class);
        $service->admit(['first_name' => 'Aisha'] + $cs);
        $service->admit(['first_name' => 'Bilal'] + $cs);

        $this->post('/printing/progress-card', ['all' => 1, 'class_id' => $cs['class_id'], 'section_id' => $cs['section_id']])
            ->assertOk()->assertSee('Aisha')->assertSee('Bilal');

        // Nothing ticked and no "whole section" is still a form error.
        $this->post('/printing/progress-card', [])->assertSessionHasErrors('holder_ids');
        $this->post('/printing/progress-card', ['all' => 1])->assertSessionHasErrors(['class_id', 'section_id']);
    }

    public function test_the_student_picker_is_paginated(): void
    {
        $cs = $this->classAndSection();
        $service = app(StudentAdmissionService::class);
        foreach (range(1, 12) as $i) {
            $service->admit(['first_name' => sprintf('Pupil%02d', $i)] + $cs);
        }

        $this->get('/printing/invoice?class_id='.$cs['class_id'].'&section_id='.$cs['section_id'].'&per_page=10&page=2')
            ->assertOk()
            ->assertViewHas('records', fn ($p) => $p->total() === 12 && $p->count() === 2 && $p->currentPage() === 2)
            ->assertSee('Showing 11–12 of 12');
    }

    public function test_the_seat_plan_print_names_the_institution(): void
    {
        $settings = app(SettingService::class);
        $settings->set('school_name', 'Greenfield High School');
        $settings->flush();
        School::flush();

        $exam = new Exam(['name' => 'Half Yearly']);
        $data = ['exam' => $exam, 'plan' => (object) ['id' => 1], 'rooms' => [['classroom' => null, 'assignments' => []]]];

        $this->assertStringContainsString('Greenfield High School', view('printing::seat_plan.all', $data)->render());
        $this->assertStringContainsString('Greenfield High School', view('printing::seat_plan.room', $data)->render());
    }
}
