<?php

namespace Modules\HumanResource\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Homework\Models\NotebookCheck;
use Modules\HumanResource\Services\Profile\ProfileTabs;
use Modules\HumanResource\Tests\Support\ProfileFixtures;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Services\SalaryAdvanceService;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\ProxyClass;
use Modules\Timetable\Services\ProxyService;
use Tests\TestCase;

/**
 * The tabbed staff / teacher profile: every tab renders, the numbers are the stored ones, a past session shows
 * only that session, a viewer without payroll.view never sees the money, and no tab runs a query per row.
 */
class StaffProfileTest extends TestCase
{
    use ProfileFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function url(object $staff, string $tab, array $query = []): string
    {
        return route('hr.staff.show', ['staff' => $staff, 'tab' => $tab] + $query);
    }

    private function money(float $v): string
    {
        return number_format($v, 2);
    }

    // ------------------------------------------------------------------ every tab renders

    public function test_every_tab_renders_for_a_busy_teacher_in_the_running_session_a_past_one_and_all_years(): void
    {
        $f = $this->busyTeacher();

        foreach (array_keys(ProfileTabs::TABS) as $tab) {
            $this->get($this->url($f['teacher'], $tab))->assertOk()->assertViewHas('tab', $tab);
            $this->get($this->url($f['teacher'], $tab, ['year' => $f['prev']->id]))->assertOk();
            if (ProfileTabs::supportsAll($tab)) {
                $this->get($this->url($f['teacher'], $tab, ['year' => 'all']))->assertOk();
            }
        }

        // The bare profile address, and an unknown tab, both land on the profile.
        $this->get(route('hr.staff.show', $f['teacher']))->assertOk()->assertViewHas('tab', 'overview');
        $this->get($this->url($f['teacher'], 'nonsense'))->assertOk()->assertViewHas('tab', 'overview');
    }

    public function test_the_profile_header_shows_name_initial_and_kpis(): void
    {
        $f = $this->busyTeacher();

        $res = $this->get($this->url($f['teacher'], 'overview'))->assertOk();
        $res->assertSee('Rina Teacher');
        $res->assertViewHas('kpis', function (array $kpis) {
            $by = collect($kpis)->keyBy('key');

            return $by['classes']['value'] === '1' && str_contains($by['classes']['sub'], '1')
                && $by['periods']['value'] === '3'
                && $by['proxy']['value'] === '1'                       // one taken today (another is only assigned, one cancelled)
                && $by['notebooks']['value'] === '2'
                && $by['advance']['value'] === '2,000.00'              // 3000 taken, 1000 recovered
                && $by['extra']['value'] === '300.00'                  // the one still pending
                && isset($by['salary']);
        });
    }

    public function test_a_non_teaching_staff_member_gets_the_same_profile_without_the_teaching_tabs(): void
    {
        $clerk = $this->teacher('Salma', '01711000009', ['role' => 'accountant']);
        $this->payslip($clerk, $this->activeYear(), now()->format('Y').'-01');

        $res = $this->get($this->url($clerk, 'overview'))->assertOk();
        $res->assertViewHas('ctx', fn ($ctx) => ! $ctx->teaching && ! in_array('classes', $ctx->visibleTabs, true) && ! in_array('teaching', $ctx->visibleTabs, true)
            && in_array('earnings', $ctx->visibleTabs, true));

        // Asking for a teaching tab anyway just shows the profile.
        $this->get($this->url($clerk, 'classes'))->assertOk()->assertViewHas('tab', 'overview');
        $this->get($this->url($clerk, 'teaching'))->assertOk()->assertViewHas('tab', 'overview');
        $this->get($this->url($clerk, 'earnings'))->assertOk()->assertViewHas('tab', 'earnings');
    }

    // ------------------------------------------------------------------ earnings

    public function test_earnings_totals_are_the_stored_payslips_plus_extra_pay_paid_on_its_own(): void
    {
        $f = $this->busyTeacher();
        $t = $f['teacher'];

        $res = $this->get($this->url($t, 'earnings'))->assertOk();

        // Independent of the profile's own code: straight from the stored rows.
        $paidNet = (float) Payslip::allYears()->where('staff_id', $t->id)->where('academic_year_id', $f['year']->id)->where('status', 'paid')->sum('net_pay');
        $ownPaid = (float) StaffExtraPayment::where('staff_id', $t->id)->where('status', 'paid')->whereNull('payslip_id')->sum('amount');

        $this->assertSame(19500.0, $paidNet);   // 10,000 (Jan) + 9,500 (Feb); March is only generated
        $this->assertSame(700.0, $ownPaid);

        $res->assertViewHas('d', function (array $d) use ($paidNet, $ownPaid) {
            $x = $d['figures'];

            return $x['net'] === $paidNet
                && $x['extra_standalone'] === $ownPaid
                && $x['received'] === round($paidNet + $ownPaid, 2)              // TOTAL RECEIVED = payslips + extra pay paid on its own
                && $x['extra_in_payslips'] === 500.0                              // already inside January's net pay, never added again
                && $x['salary_paid'] === 19000.0
                && $x['extra_paid'] === 1200.0
                && $x['received'] === $x['salary_paid'] + $x['extra_paid']
                && $x['recovered'] === 1000.0                                     // held back for the advance
                && $x['cash'] === 19200.0
                && $x['paid_count'] === 2 && $x['open_count'] === 1 && $x['open_net'] === 9000.0;
        });

        $res->assertSee('TOTAL RECEIVED')->assertSee($this->money(20200));
    }

    public function test_the_extra_pay_summary_is_the_real_extra_pay_service_over_the_selected_dates(): void
    {
        $f = $this->busyTeacher();

        // The pending 300 is shown as pending, with where to go next, and the Payroll statement / exam duty slip are one click away.
        $this->get($this->url($f['teacher'], 'earnings'))->assertOk()
            ->assertSee('Not paid yet')->assertSee('300.00 is earned but not paid yet')
            ->assertSee('payroll/extras/statement/'.$f['teacher']->id, false)->assertSee('exam/duties/slip/'.$f['teacher']->id, false);

        $this->get($this->url($f['teacher'], 'earnings'))->assertViewHas('d', function (array $d) {
            $s = $d['extras']['summary'];

            // proxy 500 (paid, in a payslip) + exam duty 700 (paid) + notebook check 300 (pending); the cancelled 400 is left out.
            return $s['totals']['total'] === 1500.0 && $s['totals']['paid'] === 1200.0 && $s['totals']['pending'] === 300.0
                && $s['totals']['awaiting'] === 300.0 && ! isset($s['by_kind']['overtime'])
                && $s['by_kind']['exam_duty']['count'] === 1 && $d['extras']['list']->total() === 4;   // the list shows the cancelled one too
        });
    }

    public function test_an_advance_outstanding_is_its_amount_minus_what_was_recovered(): void
    {
        $f = $this->busyTeacher();
        $owed = app(SalaryAdvanceService::class)->outstandingFor($f['teacher']->id);

        $this->assertSame(2000.0, $owed);

        $this->get($this->url($f['teacher'], 'earnings'))->assertViewHas('d', function (array $d) use ($owed, $f) {
            $adv = $d['advances']['list']->getCollection()->firstWhere('id', $f['adv']->id);

            return $d['figures']['advance_outstanding'] === $owed
                && $d['figures']['advance_taken'] === 3000.0 && $d['figures']['advance_recovered'] === 1000.0
                && $adv->outstandingAmount() === 2000.0
                && $d['advances']['recoveries']->total() === 1;       // January's payslip held 1,000 back
        })->assertSee($this->money(2000));
    }

    public function test_all_years_adds_every_session_and_a_past_year_shows_only_itself(): void
    {
        $f = $this->busyTeacher();

        $this->get($this->url($f['teacher'], 'earnings', ['year' => 'all']))->assertViewHas('d', fn ($d) => $d['figures']['received'] === 28200.0 && $d['all'] === 28200.0);

        $res = $this->get($this->url($f['teacher'], 'earnings', ['year' => $f['prev']->id]))->assertOk();
        $res->assertViewHas('d', fn ($d) => $d['figures']['received'] === 8000.0 && $d['figures']['paid_count'] === 1 && $d['salary']->total() === 1);
        $res->assertSee(($f['y'] - 1).'-12');
        $res->assertDontSee($f['y'].'-01');
        $res->assertDontSee($f['y'].'-02');
        $res->assertSee('Last Session');   // the "viewing a past session" banner
    }

    public function test_the_salary_table_carries_the_stored_amounts_month_by_month(): void
    {
        $f = $this->busyTeacher();

        $this->get($this->url($f['teacher'], 'earnings'))->assertViewHas('d', function (array $d) use ($f) {
            $rows = $d['salary']->getCollection()->keyBy(fn ($r) => $r['payslip']->id);
            $jan = $rows[$f['jan']->id];

            return $d['salary']->total() === 3
                && $jan['extras'] === 500.0 && $jan['allowances'] === 2000.0    // gross 10,500 - basic 8,000 - extra-duty 500
                && $jan['payable'] === 9000.0                                    // net 10,000 - advance 1,000 held back
                && (float) $jan['payslip']->net_pay === 10000.0;
        });
    }

    public function test_exam_duty_lists_each_duty_with_what_it_paid(): void
    {
        $f = $this->busyTeacher();

        $this->get($this->url($f['teacher'], 'earnings'))->assertViewHas('d', function (array $d) {
            $rows = $d['duty']['list']->getCollection();
            $paid = $rows->first(fn ($r) => $r['pay'] !== null);

            return $d['duty']['counts'] === ['assigned' => 1, 'attended' => 1, 'absent' => 1, 'cancelled' => 0]
                && $rows->count() === 3 && (float) $paid['pay']->amount === 700.0 && $paid['exam'] === 'Half-yearly' && $paid['room'] === '101';
        });
    }

    public function test_the_earnings_tab_is_forbidden_without_payroll_view_and_not_even_listed(): void
    {
        $f = $this->busyTeacher();
        $this->actingAs($this->userWith(['timetable.view', 'homework.view']));

        $this->get($this->url($f['teacher'], 'earnings'))->assertForbidden();
        $this->get($this->url($f['teacher'], 'earnings', ['year' => 'all']))->assertForbidden();

        $this->get($this->url($f['teacher'], 'overview'))->assertOk()
            ->assertViewHas('ctx', fn ($ctx) => ! in_array('earnings', $ctx->visibleTabs, true) && in_array('teaching', $ctx->visibleTabs, true))
            ->assertViewHas('kpis', fn ($k) => collect($k)->pluck('key')->intersect(['salary', 'advance', 'extra'])->isEmpty());

        // Neither the statement nor a payslip of someone else is reachable by a back door.
        $this->get(route('hr.staff.earnings.print', $f['teacher']))->assertForbidden();
        $this->get(route('hr.staff.payslips.show', [$f['teacher'], $f['jan']->id]))->assertForbidden();
    }

    public function test_each_tab_respects_its_own_module_permission(): void
    {
        $f = $this->busyTeacher();

        // Only the profile: no module data at all.
        $this->actingAs($this->userWith([], 'bare'));
        foreach (['classes', 'teaching', 'earnings', 'attendance', 'leave', 'evaluations', 'documents'] as $tab) {
            $this->get($this->url($f['teacher'], $tab))->assertForbidden();
        }
        $this->get($this->url($f['teacher'], 'overview'))->assertOk();
        $this->get($this->url($f['teacher'], 'history'))->assertOk();

        // Each permission opens exactly its own tab.
        foreach (['attendance.staff.view' => 'attendance', 'leave.view' => 'leave', 'leave.evaluation.manage' => 'evaluations', 'documents.generate' => 'documents', 'payroll.view' => 'earnings', 'timetable.view' => 'classes'] as $perm => $tab) {
            $this->actingAs($this->userWith([$perm], 'u-'.str_replace('.', '-', $perm)));
            $this->get($this->url($f['teacher'], $tab))->assertOk()->assertViewHas('tab', $tab);
        }

        // The teaching log hides the sections the viewer may not read.
        $this->actingAs($this->userWith(['homework.view'], 'hw-only'));
        $this->get($this->url($f['teacher'], 'teaching'))->assertOk()->assertViewHas('d', fn ($d) => $d['proxy'] === null && $d['lessons'] === null && $d['notebooks'] !== null && $d['homework'] !== null);
    }

    // ------------------------------------------------------------------ teaching log

    public function test_proxy_given_and_received_match_the_proxy_class_rows(): void
    {
        $f = $this->busyTeacher();
        $id = $f['teacher']->id;
        $from = $f['year']->start_date->toDateString();
        $to = $f['year']->end_date->toDateString();

        $given = ProxyClass::allYears()->givenBy($id)->between($from, $to)->count();
        $taken = ProxyClass::allYears()->givenBy($id)->between($from, $to)->where('status', 'taken')->count();
        $received = ProxyClass::allYears()->receivedBy($id)->between($from, $to)->count();
        $this->assertSame([2, 1, 1], [$given, $taken, $received]);   // the cancelled one and last session's are not counted

        $this->get($this->url($f['teacher'], 'teaching'))->assertOk()->assertViewHas('d', function (array $d) use ($given, $taken, $received) {
            return $d['proxy']['totals'] === ['given' => $given, 'taken' => $taken, 'received' => $received]
                && $d['proxy']['list']->total() === $given + $received
                && $d['proxy']['months']->sum('given') === $given && $d['proxy']['months']->sum('received') === $received;
        });

        // For the running session it also agrees with the Timetable module's own summary.
        $summary = app(ProxyService::class)->summaryFor($id, $from, $to);
        $this->assertSame([$given, $taken, $received], [$summary['given'], $summary['taken'], $summary['received']]);

        // A past session shows only that session's.
        $this->get($this->url($f['teacher'], 'teaching', ['year' => $f['prev']->id]))->assertViewHas('d', fn ($d) => $d['proxy']['totals'] === ['given' => 1, 'taken' => 1, 'received' => 0]);
        $this->get($this->url($f['teacher'], 'teaching', ['year' => 'all']))->assertViewHas('d', fn ($d) => $d['proxy']['totals']['given'] === 3);
    }

    public function test_the_proxy_list_can_be_filtered_to_given_or_received(): void
    {
        $f = $this->busyTeacher();

        $this->get($this->url($f['teacher'], 'teaching', ['proxy' => 'given']))->assertViewHas('d', fn ($d) => $d['proxy']['list']->total() === 2
            && collect($d['proxy']['list']->items())->every(fn ($r) => $r['role'] === 'given'));
        $this->get($this->url($f['teacher'], 'teaching', ['proxy' => 'received']))->assertViewHas('d', fn ($d) => $d['proxy']['list']->total() === 1
            && collect($d['proxy']['list']->items())->every(fn ($r) => $r['role'] === 'received'));
    }

    public function test_notebook_counts_match_the_notebook_check_rows(): void
    {
        $f = $this->busyTeacher();
        $id = $f['teacher']->id;

        $this->assertSame(2, NotebookCheck::allYears()->by($id)->where('academic_year_id', $f['year']->id)->count());

        $this->get($this->url($f['teacher'], 'teaching'))->assertViewHas('d', function (array $d) {
            $s = $d['notebooks']['summary'];

            return $s['total'] === 2 && $s['students_checked'] === 35 && $s['classes'] === 1 && $s['class_sections'] === 1
                && $d['notebooks']['perSubject']->count() === 1 && $d['notebooks']['perSubject'][0]['checks'] === 2
                && $d['notebooks']['perSubject'][0]['subject'] === 'Mathematics' && $d['notebooks']['recent']->count() === 2;
        });

        // Last session's check is only there when that session (or every session) is asked for, with its own names.
        $this->get($this->url($f['teacher'], 'teaching', ['year' => $f['prev']->id]))->assertViewHas('d', fn ($d) => $d['notebooks']['summary']['total'] === 1
            && $d['notebooks']['perSubject'][0]['subject'] === 'Mathematics (old)' && $d['notebooks']['recent'][0]['class'] === 'Class Five (old)');
        $this->get($this->url($f['teacher'], 'teaching', ['year' => 'all']))->assertViewHas('d', fn ($d) => $d['notebooks']['summary']['total'] === 3);
    }

    public function test_homework_and_lesson_progress_are_counted(): void
    {
        $f = $this->busyTeacher();

        $this->get($this->url($f['teacher'], 'teaching'))->assertViewHas('d', fn ($d) => $d['homework']['assigned'] === 2 && $d['homework']['evaluated'] === 0 && $d['homework']['pending'] === 2
            && $d['lessons']['lessons'] === 1 && $d['lessons']['topics'] === 2 && $d['lessons']['done'] === 1 && $d['lessons']['progress'] === 50);
    }

    // ------------------------------------------------------------------ classes & routine, year selector

    public function test_classes_and_routine_show_the_teachers_load_for_the_session(): void
    {
        $f = $this->busyTeacher();

        $this->get($this->url($f['teacher'], 'classes'))->assertOk()->assertViewHas('d', function (array $d) {
            $r = $d['rows']->first();
            $grid = $d['routine'];

            return $d['counts'] === ['classes' => 1, 'subjects' => 1, 'periods' => 3]
                && $d['rows']->count() === 1 && $r['class'] === 'Class Five' && $r['subjects'] === ['Mathematics'] && $r['students'] === 2 && $r['class_teacher'] === true
                && $grid['total'] === 3 && $grid['perDay']['monday'] === 1 && $grid['perDay']['wednesday'] === 0
                && count($grid['cells']) === 3 && $grid['periods']->contains(fn ($p) => $p->is_break);
        })->assertSee('Mathematics')->assertSee('Tiffin');
    }

    public function test_the_year_selector_shows_a_previous_years_routine_and_not_the_current_one(): void
    {
        $f = $this->busyTeacher();

        $res = $this->get($this->url($f['teacher'], 'classes', ['year' => $f['prev']->id]))->assertOk();
        $res->assertViewHas('d', function (array $d) {
            return $d['year']->title === 'Last Session'
                && $d['rows']->count() === 1 && $d['rows']->first()['class'] === 'Class Five (old)'
                && collect($d['routine']['cells'])->flatten(1)->pluck('subject')->unique()->all() === ['Mathematics (old)'];
        });
        $res->assertSee('Mathematics (old)')->assertSee('Class Five (old)');

        // And the running session never shows last session's names.
        $this->get($this->url($f['teacher'], 'classes'))->assertOk()->assertDontSee('(old)');
    }

    public function test_the_effective_week_marks_covered_slots_and_proxy_periods_taken(): void
    {
        $year = $this->activeYear();
        $teacher = $this->teacher();
        $other = $this->teacher('Karim', '01711000002');
        $mine = $this->school($year);
        $this->teach($teacher, $mine, $year);          // Monday, Tuesday, Thursday of period 1

        $monday = Carbon::now()->startOfWeek(Carbon::SATURDAY)->addDays(2);
        // Her Monday class was taken by Karim ...
        $this->proxy($mine, $year, $monday->toDateString(), $teacher, $other, 'taken');
        // ... and on Wednesday she took Karim's class in a period of her own that day.
        $p2 = ClassPeriod::create(['name' => 'Period 2', 'start_time' => '09:00', 'end_time' => '09:45', 'position' => 3, 'is_break' => false, 'is_active' => true, 'academic_year_id' => $year->id]);
        $this->proxy($mine, $year, $monday->copy()->addDays(2)->toDateString(), $other, $teacher, 'taken', $p2);

        $res = $this->get($this->url($teacher, 'classes', ['date' => $monday->toDateString()]))->assertOk();
        $res->assertSee('Covered by Karim Teacher')->assertSee('Proxy for Karim Teacher');
        $res->assertViewHas('d', fn ($d) => $d['routine']['effective'] === true && $d['routine']['total'] === 3   // Mon covered (-1), Tue, Thu, + the proxy period (+1)
            && $d['routine']['perDay']['monday'] === 0 && $d['routine']['perDay']['wednesday'] === 1);

        // Without a date it is the regular routine again, with no markers.
        $this->get($this->url($teacher, 'classes'))->assertOk()->assertDontSee('Covered by')->assertViewHas('d', fn ($d) => $d['routine']['total'] === 3 && $d['routine']['effective'] === false);

        // A hand-edited date is ignored, not a 500.
        $this->get($this->url($teacher, 'classes', ['date' => 'not-a-date']))->assertOk();
    }

    // ------------------------------------------------------------------ attendance / leave / evaluations / documents / history

    public function test_attendance_leave_evaluations_documents_and_history_show_their_records(): void
    {
        $f = $this->busyTeacher();
        $t = $f['teacher'];

        $this->get($this->url($t, 'attendance'))->assertViewHas('d', function (array $d) use ($f) {
            return $d['scope'] == ['P' => 2, 'L' => 1, 'A' => 1, 'H' => 1]
                && $d['scopePercent'] === 75.0                      // 3 of 4 working days (the holiday is not a working day)
                && array_sum($d['all']) === 6 && $d['perYear'][$f['year']->id] == ['P' => 2, 'L' => 1, 'A' => 1, 'H' => 1]
                && $d['perYear'][$f['prev']->id] == ['P' => 1] && array_keys($d['months']) === [$f['y'].'-02'];
        });
        $this->get($this->url($t, 'attendance', ['year' => $f['prev']->id]))->assertViewHas('d', fn ($d) => $d['scope'] == ['P' => 1]);

        $this->get($this->url($t, 'leave'))->assertViewHas('d', function (array $d) {
            $b = $d['balances']->first();

            return $d['totals'] === ['approved' => 3, 'pending' => 2, 'rejected' => 0]
                && $b['name'] === 'Casual' && $b['allowed'] === 10 && $b['used'] === 3 && $b['pending'] === 2 && $b['remaining'] === 7
                && $d['list']->total() === 2 && $d['typeNames'] !== [];
        });
        $this->get($this->url($t, 'leave', ['year' => $f['prev']->id]))->assertViewHas('d', fn ($d) => $d['list']->total() === 0);

        $this->get($this->url($t, 'evaluations'))->assertViewHas('d', fn ($d) => $d['count'] === 1 && $d['average'] === 8.0);

        $this->get($this->url($t, 'documents'))->assertViewHas('d', fn ($d) => $d['log']->total() === 1 && array_values($d['serials']->all()) === ['CERT-'.$f['y'].'-000001'])
            ->assertSee('CERT-'.$f['y'].'-000001');

        $this->get($this->url($t, 'history'))->assertOk()->assertViewHas('d', fn ($d) => $d['tenure'] !== null && $d['logs'] !== null)->assertSee('Staff record created');
    }

    // ------------------------------------------------------------------ statement + payslip

    public function test_the_earnings_statement_prints_and_downloads_as_a_pdf(): void
    {
        $f = $this->busyTeacher();
        $t = $f['teacher'];
        $range = ['from' => $f['y'].'-01-01', 'to' => $f['y'].'-12-31'];

        $html = $this->get(route('hr.staff.earnings.print', ['staff' => $t] + $range))->assertOk();
        $html->assertSee('Earnings statement')->assertSee('TOTAL RECEIVED')->assertSee($this->money(20200))->assertSee($f['y'].'-01')->assertDontSee(($f['y'] - 1).'-12');

        $pdf = $this->get(route('hr.staff.earnings.print', ['staff' => $t, 'format' => 'pdf'] + $range))->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('inline', $pdf->headers->get('Content-Disposition'));

        $download = $this->get(route('hr.staff.earnings.print', ['staff' => $t, 'format' => 'pdf', 'download' => 1]));
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));

        // A reversed or nonsense range is read sensibly, not a 500.
        $this->get(route('hr.staff.earnings.print', ['staff' => $t, 'from' => $range['to'], 'to' => $range['from']]))->assertOk();
        $this->get(route('hr.staff.earnings.print', ['staff' => $t, 'from' => 'junk', 'to' => '2020-02-31']))->assertOk();
    }

    public function test_a_payslip_of_a_past_session_opens_from_the_profile_and_only_for_its_own_staff_member(): void
    {
        $f = $this->busyTeacher();

        $this->get(route('hr.staff.payslips.show', [$f['teacher'], $f['old1']->id]))->assertOk()->assertSee(($f['y'] - 1).'-12');
        $this->get(route('hr.staff.payslips.show', [$f['other'], $f['old1']->id]))->assertNotFound();
    }

    // ------------------------------------------------------------------ queries

    public function test_no_tab_runs_a_query_per_row(): void
    {
        $f = $this->busyTeacher();
        $t = $f['teacher'];

        $countUrl = function (string $url): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $count = fn (string $tab, array $query = []): int => $countUrl($this->url($t, $tab, $query));

        $this->get($this->url($t, 'overview'));   // warm-up: permission cache, table list
        // What the shared page shell (sidebar, settings, session) costs on any admin page: not the profile's doing.
        $shell = $countUrl(route('hr.departments.index'));
        $tabs = array_keys(ProfileTabs::TABS);
        $before = [];
        foreach ($tabs as $tab) {
            $before[$tab] = $count($tab, ['year' => 'all']);
        }

        // Many more rows of everything the tabs list.
        $y = $f['y'];
        for ($m = 4; $m <= 12; $m++) {
            $slip = $this->payslip($t, $f['year'], sprintf('%d-%02d', $y, $m), ['advance_deduction' => 100]);
            $this->paid($slip, sprintf('%d-%02d-28', $y, $m));
            $this->extra($t, ['pay_date' => sprintf('%d-%02d-05', $y, $m), 'kind' => 'overtime', 'amount' => 50, 'status' => 'paid', 'payslip_id' => $slip->id]);
            $this->advance($t, 100, ['requested_at' => sprintf('%d-%02d-03', $y, $m)]);
            $this->notebook($t, $f['cur'], $f['year'], sprintf('%d-%02d-06', $y, $m));
            StaffAttendance::create(['staff_id' => $t->id, 'date' => sprintf('%d-%02d-07', $y, $m), 'status' => 'P']);
            $this->duty($t, $f['year'], sprintf('%d-%02d-09', $y, $m), 'attended', $f['exam'], $f['cur']['room']);
        }

        foreach ($tabs as $tab) {
            $after = $count($tab, ['year' => 'all']);
            $this->assertLessThanOrEqual($before[$tab] + 1, $after, "tab {$tab}: {$before[$tab]} queries before more data, {$after} after");
            // The tab's own work (header KPIs + its data) stays a few dozen fixed queries, whatever the row count.
            $this->assertLessThanOrEqual(60, $after - $shell, "tab {$tab} runs {$after} queries ({$shell} of them are the page shell)");
        }
    }
}
