<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Tests\Support\FeesFixtures;
use Tests\TestCase;

/**
 * Every index / create / show / edit page of the Fees module, opened as a super-admin with
 * real rows behind them. Blade errors are otherwise invisible until someone clicks in.
 */
class FeesSmokeTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    public function test_every_fees_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $student = $this->student('Smoke');
        $assignment = $this->assignment(1000, $student);
        $master = $assignment->master;
        $payment = $this->pay($assignment, 400);
        $discount = $this->discount();
        $intent = $this->intent($assignment, 100, 'bKash');
        $fine = $this->fine($student);
        $program = $this->program();
        $award = $this->award($program, $student);

        $pages = [
            route('fees.groups.index'), route('fees.groups.create'), route('fees.groups.show', $master->group), route('fees.groups.edit', $master->group),
            route('fees.types.index'), route('fees.types.create'), route('fees.types.show', $master->type), route('fees.types.edit', $master->type),
            route('fees.discounts.index'), route('fees.discounts.create'), route('fees.discounts.show', $discount), route('fees.discounts.edit', $discount),
            route('fees.masters.index'), route('fees.masters.create'), route('fees.masters.show', $master), route('fees.masters.edit', $master),
            route('fees.assign.index'), route('fees.assignments.index'),
            route('fees.collect.index'),
            route('fees.collect.index', ['q' => 'Smoke']),
            route('fees.collect.index', ['student_id' => $student->id]),
            route('fees.payments.index'), route('fees.payments.receipt', $payment),
            route('fees.intents.index'), route('fees.intents.index', ['status' => 'all']), route('fees.intents.show', $intent),
            route('fees.fines.index'), route('fees.fines.show', $fine), route('fees.fines.edit', $fine),
            route('fees.receiptTemplate.edit'),
            route('fees.stipends.programs.index'), route('fees.stipends.programs.create'), route('fees.stipends.programs.show', $program), route('fees.stipends.programs.edit', $program),
            route('fees.stipends.awards.index'), route('fees.stipends.awards.show', $award), route('fees.stipends.awards.edit', $award),
            route('fees.stipends.report'),
            // trash tabs
            route('fees.types.index', ['trashed' => 1]), route('fees.masters.index', ['trashed' => 1]), route('fees.payments.index', ['trashed' => 1]),
            route('fees.fines.index', ['trashed' => 1]), route('fees.intents.index', ['trashed' => 1]), route('fees.stipends.awards.index', ['trashed' => 1]),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        // a collected fine has a receipt page too
        $this->post(route('fees.fines.collect', $fine))->assertSessionHasNoErrors();
        $this->get(route('fees.fines.receipt', $fine))->assertOk();
    }
}
