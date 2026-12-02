<?php

namespace Modules\Behaviour\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Models\BehaviourType;
use Tests\TestCase;

/** Every index / create / show / edit page renders for a super-admin (Blade errors are otherwise invisible). */
class BehaviourSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_behaviour_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $type = BehaviourType::create(['title' => 'Helpful', 'point' => 5, 'is_active' => true]);
        $student = app(StudentAdmissionService::class)->admit(['first_name' => 'Rafi'] + $this->classAndSection());
        $record = BehaviourRecord::create(['student_id' => $student->id, 'behaviour_type_id' => $type->id, 'incident_date' => date('Y-m-d'), 'points' => 5, 'comment' => 'Nice']);

        $pages = [
            route('behaviour.types.index'), route('behaviour.types.index', ['trashed' => 1]), route('behaviour.types.create'),
            route('behaviour.types.show', $type), route('behaviour.types.edit', $type),
            route('behaviour.records.index'), route('behaviour.records.index', ['trashed' => 1]), route('behaviour.records.create'),
            route('behaviour.records.show', $record), route('behaviour.records.edit', $record),
            route('behaviour.records.index', ['student_id' => $student->id]),
            route('behaviour.report.index'), route('behaviour.report.index', ['q' => 'Rafi']),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('behaviour.types.show', $type))->assertSee('Rafi');
        $this->get(route('behaviour.report.index'))->assertSee('Rafi');
    }
}
