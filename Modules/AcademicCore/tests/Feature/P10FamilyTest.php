<?php

namespace Modules\AcademicCore\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\FamilyService;
use Modules\AcademicCore\Tests\Support\P10Fixtures;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Models\StudentFine;
use Tests\TestCase;

/** Siblings (same guardian) and the family's combined fees: what is found, what is added up, who may see it. */
class P10FamilyTest extends TestCase
{
    use P10Fixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->shareErrors();
        $this->actingAsRole('super-admin');
    }

    public function test_siblings_are_the_other_students_of_the_same_guardian(): void
    {
        $ayesha = $this->child('Ayesha');
        $bilal = $this->child('Bilal');
        $stranger = $this->child('Stranger', '01899000001');

        $siblings = app(FamilyService::class)->siblingsOf($ayesha);

        $this->assertSame([$bilal->id], $siblings->pluck('id')->all(), 'only the other child of the same guardian; never herself, never another family');
        $this->assertSame([$ayesha->id], app(FamilyService::class)->siblingsOf($bilal)->pluck('id')->all());
        $this->assertTrue(app(FamilyService::class)->siblingsOf($stranger)->isEmpty());
        $this->assertSame($ayesha->guardian_id, $bilal->guardian_id, 'same mobile at admission = one guardian row (the project\'s own definition)');
    }

    public function test_inactive_and_graduated_siblings_stay_in_the_family_and_are_marked_but_trashed_ones_do_not(): void
    {
        $ayesha = $this->child('Ayesha');
        $inactive = $this->child('Inactive Kid');
        $inactive->update(['is_active' => false]);
        $graduate = $this->child('Graduate Kid');
        $graduate->records()->update(['is_graduate' => true, 'is_promote' => true]);
        $gone = $this->child('Deleted Kid');
        $gone->delete();

        $summary = app(FamilyService::class)->familySummary($ayesha);
        $byName = collect($summary['members'])->keyBy(fn ($m) => $m['student']->full_name);

        $this->assertEqualsCanonicalizing(['Ayesha', 'Inactive Kid', 'Graduate Kid'], $byName->keys()->all());
        $this->assertSame('inactive', $byName['Inactive Kid']['status']);
        $this->assertSame('graduated', $byName['Graduate Kid']['status']);
        $this->assertSame('active', $byName['Ayesha']['status']);
        $this->assertTrue($byName['Ayesha']['is_self']);
        $this->assertNotNull($byName['Graduate Kid']['class'], 'a graduate still shows the class they left');
        $this->assertSame(2, $summary['siblings_count']);
    }

    public function test_a_student_without_a_guardian_has_no_family(): void
    {
        $solo = app(\Modules\AcademicCore\Services\StudentAdmissionService::class)->admit(['first_name' => 'Solo'] + $this->classAndSection());

        $summary = app(FamilyService::class)->familySummary($solo);

        $this->assertFalse($summary['has_family']);
        $this->assertCount(1, $summary['members']);
        $this->get(route('academic.students.family', $solo))->assertOk();
    }

    public function test_the_family_due_is_exactly_the_sum_of_the_fee_service_balances(): void
    {
        $fees = app(FeeService::class);
        $ayesha = $this->child('Ayesha');
        $bilal = $this->child('Bilal');

        $a1 = $this->assignment(3000, $ayesha);
        $a2 = $this->assignment(2000, $ayesha);
        $b1 = $this->assignment(4500, $bilal);
        $this->pay($a1, 1000);                      // Ayesha: part-paid
        $this->pay($b1, 4500);                      // Bilal: settled in full
        $discount = $this->discount(['amount_type' => 'fixed', 'amount' => 200]);
        $fees->attachDiscount($a2, $discount, 'sibling', auth()->user());   // 2000 - 200 = 1800 net

        $expected = ['billed' => 0.0, 'paid' => 0.0, 'due' => 0.0];
        foreach ([$a1, $a2, $b1] as $assignment) {
            $balance = $fees->balance($assignment->fresh());
            $expected['billed'] += $balance['net'];
            $expected['paid'] += $balance['settled'];
            $expected['due'] += $balance['due'];
        }

        $summary = app(FamilyService::class)->familySummary($ayesha);

        $this->assertEqualsWithDelta($expected['billed'], $summary['totals']['billed'], 0.001);
        $this->assertEqualsWithDelta($expected['paid'], $summary['totals']['paid'], 0.001);
        $this->assertEqualsWithDelta($expected['due'], $summary['totals']['due'], 0.001);
        $this->assertEqualsWithDelta(2000 + 1800, $summary['totals']['due'], 0.001, 'Ayesha owes 2000 + 1800; Bilal owes nothing');
        $this->assertEqualsWithDelta($fees->totalDueFor([$ayesha->id, $bilal->id])[$ayesha->id] + 0.0, collect($summary['members'])->firstWhere('is_self', true)['due'], 0.001);

        // The same family from the other child's side adds up to the same figure.
        $this->assertEqualsWithDelta($summary['totals']['due'], app(FamilyService::class)->familySummary($bilal)['totals']['due'], 0.001);
    }

    public function test_pending_fines_are_shown_beside_the_due_not_inside_it(): void
    {
        $ayesha = $this->child('Ayesha');
        $bilal = $this->child('Bilal');
        $this->assignment(1000, $ayesha);
        $this->fine($bilal, 75);
        $collected = $this->fine($bilal, 20);
        $collected->forceFill(['is_collected' => true, 'collected_at' => now()])->save();

        $totals = app(FamilyService::class)->familySummary($ayesha)['totals'];

        $this->assertEqualsWithDelta(1000, $totals['due'], 0.001);
        $this->assertEqualsWithDelta(75, $totals['fines_pending'], 0.001, 'only the uncollected fine is still pending');
        $this->assertSame(2, StudentFine::count());
    }

    public function test_the_family_page_print_and_pdf_render_for_a_user_who_may_see_fees(): void
    {
        $ayesha = $this->child('Ayesha');
        $bilal = $this->child('Bilal');
        $this->assignment(2500, $ayesha);
        $this->assignment(1500, $bilal);

        $this->get(route('academic.students.family', $ayesha))
            ->assertOk()->assertSee('Ayesha')->assertSee('Bilal')->assertSee('4,000.00');
        $this->get(route('academic.students.family.print', $ayesha))
            ->assertOk()->assertSee('4,000.00')->assertSee('Bilal');

        $pdf = $this->get(route('academic.students.family.print', ['student' => $ayesha, 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_the_family_partial_links_to_the_collect_screen_only_for_those_who_may_collect(): void
    {
        $ayesha = $this->child('Ayesha');
        $bilal = $this->child('Bilal');
        $this->assignment(1000, $bilal);

        $html = view('academiccore::students.profile.partials.family', ['student' => $ayesha])->render();
        $this->assertStringContainsString('Bilal', $html);
        $this->assertStringContainsString(route('fees.collect.index', ['student_id' => $bilal->id]), $html);
        $this->assertStringContainsString(route('academic.students.family', $ayesha), $html);

        // A teacher can see students but neither fees nor the collect screen: no money, no link.
        $this->actingAsRole('teacher');
        $this->assertFalse(auth()->user()->can('fees.view'));
        $html = view('academiccore::students.profile.partials.family', ['student' => $ayesha])->render();
        $this->assertStringContainsString('Bilal', $html);
        $this->assertStringNotContainsString('fees.collect', $html);
        $this->assertStringNotContainsString('collect?student_id', $html);
        $this->assertStringNotContainsString('1,000.00', $html);
    }

    public function test_the_family_statement_is_forbidden_without_fees_view_or_students_view(): void
    {
        $ayesha = $this->child('Ayesha');
        $this->child('Bilal');

        $this->actingAsRole('teacher');
        $this->assertTrue(auth()->user()->can('students.view'));
        $this->assertFalse(auth()->user()->can('fees.view'));
        $this->get(route('academic.students.family', $ayesha))->assertForbidden();
        $this->get(route('academic.students.family.print', $ayesha))->assertForbidden();

        $this->actingAsRole('student');
        $this->get(route('academic.students.family', $ayesha))->assertForbidden();
    }

    public function test_the_family_summary_costs_the_same_queries_whatever_the_size_of_the_family(): void
    {
        $first = $this->child('Kid 0');
        foreach (range(1, 5) as $i) {
            $this->assignment(500, $this->child('Kid '.$i));
        }
        $this->assignment(500, $first);
        $family = app(FamilyService::class);

        $family->familySummary(Student::find($first->id));                   // warm-up: one-off schema / settings lookups
        $student = Student::find($first->id);
        $few = $this->queries(fn () => $family->familySummary($student));

        $this->child('Kid 6');
        $this->child('Kid 7');
        $student = Student::find($first->id);
        $more = $this->queries(fn () => $family->familySummary($student));

        $this->assertLessThanOrEqual(22, $few);
        $this->assertSame($few, $more, 'family size must not change the number of queries');
    }
}
