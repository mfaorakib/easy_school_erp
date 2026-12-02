<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Foundation\Models\AcademicYear;
use Modules\Foundation\Models\Department;
use Modules\Foundation\Models\Designation;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Http\Controllers\PayslipPrintController;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Services\PayrollService;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Printing many payslips at once: the ticked rows, or everything the list's filters match — one per
 * page or two per A4 page, as a print page or a PDF. Deleted payslips are left out and counted; at
 * most 300 per print; `payroll.view` is all it takes (the permission that guards viewing one).
 */
class BulkPayslipPrintTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function staff(string $name): Staff
    {
        $n = ++$this->seq;
        $user = User::create(['name' => $name, 'username' => 'p3staff'.$n, 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create([
            'user_id' => $user->id, 'first_name' => $name, 'full_name' => $name, 'staff_no' => 'S-'.(100 + $n),
            'designation_id' => Designation::firstOrCreate(['title' => 'Senior Teacher'], ['is_active' => true])->id,
            'department_id' => Department::firstOrCreate(['name' => 'Science'], ['is_active' => true])->id,
            'basic_salary' => 20000, 'is_active' => true,
        ]);
    }

    /** A payslip of a salary template with a Medical allowance and a Tax deduction, for $period. */
    private function payslip(string $name, ?string $period = null): Payslip
    {
        $period ??= now()->subMonth()->format('Y-m');
        $staff = $this->staff($name);
        $template = SalaryTemplate::create(['name' => 'Scale '.$name, 'basic_salary' => 20000, 'is_active' => true]);
        $template->components()->create(['name' => 'Medical Allowance', 'type' => 'earning', 'calc_type' => 'fixed', 'value' => 1000, 'position' => 1]);
        $template->components()->create(['name' => 'Income Tax', 'type' => 'deduction', 'calc_type' => 'fixed', 'value' => 500, 'position' => 2]);
        app(PayrollService::class)->assignTemplate($staff->id, $template->id);

        return app(PayrollService::class)->generateFor($staff->id, $period);
    }

    private function printTicked(array $payslips, array $extra = [])
    {
        return $this->post(route('payroll.payslips.print'), ['ids' => array_map(fn ($p) => $p->id, $payslips)] + $extra);
    }

    public function test_ticked_payslips_print_one_slip_each_with_everything_a_payslip_shows(): void
    {
        $a = $this->payslip('Rahim');
        $b = $this->payslip('Karim');

        $res = $this->printTicked([$a, $b])->assertOk();

        $this->assertSame(2, substr_count($res->getContent(), 'class="slip"'));
        $this->assertSame(2, substr_count($res->getContent(), 'class="page '));
        $res->assertSee(\App\Support\School::name())
            ->assertSee('Rahim')->assertSee('Karim')
            ->assertSee('S-101')->assertSee('Senior Teacher')->assertSee('Science')
            ->assertSee(__('p3.staff_no'))->assertSee(__('p3.designation'))->assertSee(__('p3.department'))
            ->assertSee('Medical Allowance')->assertSee('Income Tax')->assertSee('Basic Salary')
            ->assertSee(number_format($a->gross_earnings, 2))->assertSee(number_format($a->total_deductions, 2))->assertSee(number_format($a->net_pay, 2))
            ->assertSee($a->period)
            ->assertSee(__('ui.generated'))                              // status
            ->assertSee(__('p3.employee_signature'))->assertSee(__('p3.authorized_signature'))   // signature lines
            ->assertSee(__('p3.payslips_count', ['n' => 2]));
    }

    public function test_a_paid_payslip_shows_paid_status_date_and_method(): void
    {
        $a = $this->payslip('Rahim');
        app(PayrollService::class)->markPaid($a, 'cash');

        $this->printTicked([$a->fresh()])->assertOk()
            ->assertSee(__('ui.paid'))->assertSee(__('a3.paid_on'))
            ->assertSee(now()->format('d M Y'))->assertSee('cash');
    }

    public function test_two_per_a4_page_pairs_the_slips_up(): void
    {
        $slips = [$this->payslip('Rahim'), $this->payslip('Karim'), $this->payslip('Salma')];

        $res = $this->printTicked($slips, ['layout' => '2'])->assertOk();

        $this->assertSame(3, substr_count($res->getContent(), 'class="slip"'));
        $this->assertSame(2, substr_count($res->getContent(), 'class="page '));
        $this->assertSame(3, substr_count($res->getContent(), 'class="slot'));
    }

    public function test_the_single_payslip_page_renders_the_same_slip_and_still_has_its_actions(): void
    {
        $a = $this->payslip('Rahim');

        $single = $this->get(route('payroll.payslips.show', $a))->assertOk()
            ->assertSee('class="slip"', false)
            ->assertSee(\App\Support\School::name())
            ->assertSee('Rahim')->assertSee('S-101')->assertSee('Senior Teacher')->assertSee('Science')
            ->assertSee('Medical Allowance')->assertSee('Income Tax')
            ->assertSee(number_format($a->gross_earnings, 2))->assertSee(number_format($a->net_pay, 2))
            ->assertSee(__('ui.mark_paid'))                        // the screen-only pay form is still there
            ->assertSee(route('payroll.payslips.edit', $a));

        // the slip body is byte-identical in the single and the bulk page
        $slip = function (string $html): string {
            $this->assertSame(1, preg_match('#<div class="slip">.*?<div class="slip-foot">.*?</div>#s', $html, $m));

            return trim(preg_replace('/\s+/', ' ', $m[0]));
        };
        $bulk = $this->printTicked([$a])->assertOk();
        $this->assertSame($slip($single->getContent()), $slip($bulk->getContent()));

        app(PayrollService::class)->markPaid($a, 'cash');
        $this->get(route('payroll.payslips.show', $a))->assertOk()->assertSee(__('ui.paid'))->assertDontSee(__('ui.mark_paid'));
    }

    public function test_deleted_payslips_are_left_out_and_counted(): void
    {
        [$a, $b, $c] = [$this->payslip('Rahim'), $this->payslip('Karim'), $this->payslip('Salma')];
        $b->delete();

        $res = $this->printTicked([$a, $b, $c])->assertOk();

        $res->assertSee('Rahim')->assertSee('Salma')->assertDontSee('Karim');
        $this->assertSame(2, substr_count($res->getContent(), 'class="slip"'));
        $res->assertSee(__('p3.trashed_skipped', ['n' => 1]));
    }

    public function test_an_empty_selection_says_there_is_nothing_to_print(): void
    {
        $a = $this->payslip('Rahim');
        $a->delete();

        $this->printTicked([$a])->assertOk()->assertSee(__('p3.no_payslips'))->assertDontSee('class="slip"', false);
    }

    public function test_filtered_scope_prints_exactly_what_the_list_filters_match(): void
    {
        $periodA = now()->subMonth()->format('Y-m');
        $periodB = now()->subMonths(2)->format('Y-m');
        $rahim = $this->payslip('Rahim', $periodA);
        $karim = $this->payslip('Karim', $periodA);
        $salma = $this->payslip('Salma', $periodB);
        app(PayrollService::class)->markPaid($karim, 'cash');
        $gone = $this->payslip('Deleted Dan', $periodA);
        $gone->delete();

        // month
        $res = $this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'period' => $periodA]))->assertOk();
        $res->assertSee('Rahim')->assertSee('Karim')->assertDontSee('Salma')->assertDontSee('Deleted Dan');
        $res->assertSee(__('p3.trashed_skipped', ['n' => 1]));
        $this->assertSame(2, substr_count($res->getContent(), 'class="slip"'));

        // month + status
        $this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'period' => $periodA, 'status' => 'paid']))->assertOk()
            ->assertSee('Karim')->assertDontSee('Rahim');

        // search (name / staff no)
        $this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'q' => 'Salma']))->assertOk()
            ->assertSee('Salma')->assertDontSee('Rahim');
        $this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'q' => $rahim->staff->staff_no]))->assertOk()
            ->assertSee('Rahim')->assertDontSee('Karim');

        // the list shows the very same live rows under the same filter
        $this->get(route('payroll.payslips.index', ['period' => $periodA, 'status' => 'paid']))->assertOk()->assertSee('Karim')->assertDontSee('Rahim');

        // no filter at all = everything live
        $this->assertSame(3, substr_count($this->get(route('payroll.payslips.print'))->assertOk()->getContent(), 'class="slip"'));
    }

    public function test_filtered_scope_is_capped_at_300_and_says_so(): void
    {
        $staff = $this->staff('Cap');
        $year = AcademicYear::where('is_active', true)->firstOrFail();
        $rows = [];
        for ($i = 0; $i < 305; $i++) {
            $rows[] = [
                'staff_id' => $staff->id, 'period' => sprintf('%04d-%02d', 2000 + intdiv($i, 12), $i % 12 + 1),
                'basic_salary' => 1000, 'gross_earnings' => 1000, 'total_deductions' => 0, 'net_pay' => 1000, 'advance_deduction' => 0,
                'status' => 'generated', 'academic_year_id' => $year->id, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        Payslip::insert($rows);

        $this->assertSame(300, PayslipPrintController::CAP);

        $res = $this->get(route('payroll.payslips.print', ['scope' => 'filtered']))->assertOk();

        $this->assertSame(300, substr_count($res->getContent(), 'class="slip"'));
        $res->assertSee(__('p3.payslips_capped_note', ['cap' => 300, 'total' => 305]));

        $this->get(route('payroll.payslips.index'))->assertOk()->assertSee(__('p3.print_cap_hint', ['cap' => 300]));
    }

    public function test_ticking_more_than_300_payslips_is_refused(): void
    {
        $this->post(route('payroll.payslips.print'), ['ids' => range(1, 301)])->assertSessionHasErrors('ids');
    }

    public function test_pdf_is_a_real_pdf_for_ticked_and_filtered_selections(): void
    {
        $slips = [$this->payslip('Rahim'), $this->payslip('Karim')];

        $tick = $this->printTicked($slips, ['format' => 'pdf'])->assertOk();
        $this->assertStringContainsString('application/pdf', $tick->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $tick->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $tick->getContent());
        // one payslip per page: 2 payslips = 2 pages (a stray @page size once made mPDF emit hundreds of blank pages)
        $this->assertSame(1, preg_match('#/Count (\d+)#', $tick->getContent(), $pages));
        $this->assertSame(2, (int) $pages[1]);

        $two = $this->printTicked($slips, ['format' => 'pdf', 'layout' => '2']);
        $this->assertSame(1, preg_match('#/Count (\d+)#', $two->getContent(), $pages));
        $this->assertSame(1, (int) $pages[1]);   // two per A4 page: both on one sheet

        $filtered =$this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'layout' => '2', 'format' => 'pdf']))->assertOk();
        $this->assertStringContainsString('application/pdf', $filtered->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $filtered->getContent());
    }

    public function test_the_print_page_carries_print_and_download_pdf_and_resubmits_the_same_selection(): void
    {
        $a = $this->payslip('Rahim');

        $this->printTicked([$a])->assertOk()
            ->assertSee(__('p3.download_pdf'))->assertSee(__('p3.print'))->assertSee(__('p3.layout_2'))
            ->assertSee('name="format" value="pdf"', false)
            ->assertSee('name="ids[]" value="'.$a->id.'"', false)
            ->assertSee('method="POST"', false);

        $this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'period' => $a->period]))->assertOk()
            ->assertSee('method="GET"', false)->assertSee('name="period" value="'.$a->period.'"', false);
    }

    public function test_the_payslips_list_offers_ticking_and_print_all(): void
    {
        $a = $this->payslip('Rahim');

        $this->get(route('payroll.payslips.index'))->assertOk()
            ->assertSee('name="ids[]"', false)
            ->assertSee('formaction="'.route('payroll.payslips.print').'"', false)
            ->assertSee(__('p3.print_payslips'))
            ->assertSee(__('p3.print_all_matching', ['n' => 1]));

        $a->delete();
        $this->get(route('payroll.payslips.index', ['trashed' => 1]))->assertOk()
            ->assertDontSee('formaction="'.route('payroll.payslips.print').'"', false)
            ->assertDontSee(__('p3.print_all_matching', ['n' => 1]));
    }

    public function test_it_needs_payroll_view_and_nothing_more(): void
    {
        $a = $this->payslip('Rahim');
        $nobody = User::create(['name' => 'Nobody', 'username' => 'nobody-p3', 'password' => bcrypt('x'), 'is_active' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($nobody);

        $this->printTicked([$a])->assertForbidden();
        $this->get(route('payroll.payslips.print', ['scope' => 'filtered', 'format' => 'pdf']))->assertForbidden();

        $viewer = User::create(['name' => 'Viewer', 'username' => 'viewer-p3', 'password' => bcrypt('x'), 'is_active' => true]);
        $viewer->givePermissionTo('payroll.view');   // no payroll.edit, no payroll.delete
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer);

        $this->printTicked([$a])->assertOk()->assertSee('Rahim');
        // …and the list gives them the tick boxes to do it (no Delete / Pay buttons for them)
        $this->get(route('payroll.payslips.index'))->assertOk()
            ->assertSee('name="ids[]"', false)
            ->assertSee(__('p3.print_payslips'))
            ->assertDontSee('value="delete"', false)
            ->assertDontSee(route('payroll.payslips.bulkPay'), false);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        auth()->logout();
        $this->get(route('payroll.payslips.print'))->assertRedirect();
    }

    public function test_a_deleted_staff_member_s_payslip_still_prints_their_name(): void
    {
        $a = $this->payslip('Rahim');
        $a->staff->delete();

        $this->printTicked([$a])->assertOk()->assertSee('Rahim')->assertSee('S-101');
    }

    public function test_many_payslips_are_loaded_without_a_query_per_payslip(): void
    {
        $slips = [];
        for ($i = 1; $i <= 10; $i++) {
            $slips[] = $this->payslip('Staff'.$i);
        }

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->printTicked($slips)->assertOk();
        $queries = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertLessThan(40, $queries, "Too many queries ($queries) for 10 payslips");
    }
}
