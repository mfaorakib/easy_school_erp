<?php

namespace Modules\Reports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Tests\Support\FeesFixtures;
use Tests\TestCase;

/**
 * Every report page renders (empty and filled), and every report can be downloaded as a real
 * CSV — five of the eight used to have no export at all (QA RP-1).
 */
class ReportsSmokeTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    public function test_every_report_page_renders_and_exports_csv(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $placement = $this->classAndSection();
        $student = $this->student('Reporty');
        $assignment = $this->assignment(1000, $student);
        $this->pay($assignment, 300);

        $pages = [
            route('reports.students'),
            route('reports.students', $placement + ['q' => 'Report']),
            route('reports.guardians', $placement),
            route('reports.attendance'),
            route('reports.attendance', $placement + ['from' => 'garbage', 'to' => '2026-13-45']),
            route('reports.fees.collection'),
            route('reports.fees.collection', ['from' => date('Y-m-01'), 'to' => date('Y-m-d'), 'method' => 'Cash']),
            route('reports.fees.due'),
            route('reports.wallet'),
            route('reports.exam.results'),
            route('reports.exam.merit'),
        ];
        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $exports = [
            'reports.students.export', 'reports.guardians.export', 'reports.attendance.export',
            'reports.fees.collection.export', 'reports.fees.due.export', 'reports.wallet.export',
            'reports.exam.results.export', 'reports.exam.merit.export',
        ];
        foreach ($exports as $name) {
            $response = $this->get(route($name, ['format' => 'csv']) );
            $response->assertOk();
            $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'), $name);
        }

        // R-1: the PDF goes through mPDF (App\Support\BanglaPdf), so it is a real PDF with Bengali shaped, not boxes.
        $pdf = $this->get(route('reports.fees.collection.export', ['format' => 'pdf']));
        $pdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('Content-Type'));

        $this->get(route('reports.students.export', ['format' => 'nope']))->assertNotFound();
    }

    public function test_the_fee_collection_totals_cover_the_whole_range_and_exclude_voided_payments(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $a = $this->assignment(1000);
        $keep = $this->pay($a, 300);
        $void = $this->pay($a, 200, ['reference' => null]);

        $this->get(route('reports.fees.collection'))
            ->assertViewHas('data', fn ($d) => $d['total_amount'] === 500.0);

        $this->delete(route('fees.payments.destroy', $void))->assertRedirect();

        $this->get(route('reports.fees.collection'))
            ->assertViewHas('data', fn ($d) => $d['total_amount'] === 300.0);
    }

    public function test_a_report_table_is_paginated(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $a = $this->assignment(10000);
        foreach (range(1, 12) as $i) {
            $this->pay($a, 10);
        }

        $this->get(route('reports.fees.collection', ['per_page' => 10, 'page' => 2]))
            ->assertOk()
            ->assertViewHas('payments', fn ($p) => $p->total() === 12 && $p->count() === 2)
            ->assertSee('Showing 11–12 of 12');
    }
}
