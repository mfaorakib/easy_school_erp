<?php

namespace Modules\Payroll\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;
use Modules\AcademicCore\Models\Subject;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Accounting\Models\BankAccount;
use Modules\Examination\Models\Exam;
use Modules\Examination\Models\ExamDuty;
use Modules\Examination\Models\ExamType;
use Modules\Homework\Models\NotebookCheck;
use Modules\HumanResource\Models\Staff;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Models\PayslipItem;
use Modules\Payroll\Models\SalaryAdvance;
use Modules\Payroll\Models\SalaryTemplate;
use Modules\Payroll\Models\StaffExtraPayment;
use Modules\Payroll\Services\ExtraPayRates;
use Modules\Payroll\Services\ExtraPayService;
use Modules\Payroll\Services\PayrollService;
use Modules\Timetable\Models\ClassPeriod;
use Modules\Timetable\Models\Classroom;
use Modules\Timetable\Models\ProxyClass;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Extra-duty pay ("honorarium"): raised from an attended exam duty / taken proxy class / recorded notebook check,
 * rolled into the payslip of its month (or paid on its own), never paid twice.
 */
class ExtraPayTest extends TestCase
{
    use RefreshDatabase;

    private Staff $teacher;

    private ExtraPayService $service;

    private string $period;

    private string $monthStart;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $this->service = app(ExtraPayService::class);
        $this->period = now()->format('Y-m');
        $this->monthStart = now()->startOfMonth()->toDateString();

        app(ExtraPayRates::class)->save([
            'exam_duty_invigilator' => 500, 'exam_duty_chief' => 800, 'proxy_class' => 300, 'notebook_check' => 50,
            'extra_class' => 200, 'overtime' => 100, 'notebook_basis' => 'record',
        ]);

        $this->teacher = $this->staff('Tina');
        $template = SalaryTemplate::create(['name' => 'Scale', 'basic_salary' => 20000, 'is_active' => true]);
        app(PayrollService::class)->assignTemplate($this->teacher->id, $template->id);
    }

    private function staff(string $name): Staff
    {
        $user = User::create(['name' => $name, 'username' => strtolower($name).(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true]);

        return Staff::create(['user_id' => $user->id, 'first_name' => $name, 'full_name' => $name, 'staff_no' => 'T'.$this->seq, 'basic_salary' => 20000, 'is_active' => true]);
    }

    private ?Exam $exam = null;

    private function exam(): Exam
    {
        return $this->exam ??= Exam::create([
            'name' => 'Mid Term', 'is_active' => true,
            'exam_type_id' => ExamType::create(['name' => 'Term', 'is_active' => true])->id,
        ]);
    }

    private function duty(string $status = 'attended', ?string $date = null, string $role = 'invigilator', ?Staff $teacher = null, string $start = '09:00'): ExamDuty
    {
        $room = Classroom::firstOrCreate(['room_no' => 'R-'.$start], ['capacity' => 30, 'is_active' => true]);

        return ExamDuty::create([
            'exam_id' => $this->exam()->id, 'duty_date' => $date ?? $this->monthStart, 'start_time' => $start, 'end_time' => '12:00',
            'classroom_id' => $room->id, 'teacher_id' => ($teacher ?? $this->teacher)->id, 'role' => $role, 'status' => $status,
        ]);
    }

    /** Three attended duties this month (500 each) on different mornings so none clashes. */
    private function threeDuties(): array
    {
        return [
            $this->duty('attended', now()->startOfMonth()->toDateString()),
            $this->duty('attended', now()->startOfMonth()->addDay()->toDateString()),
            $this->duty('attended', now()->startOfMonth()->addDays(2)->toDateString()),
        ];
    }

    private function extras(): \Illuminate\Database\Eloquent\Collection
    {
        return StaffExtraPayment::orderBy('id')->get();
    }

    private function bank(float $opening = 100000): BankAccount
    {
        return BankAccount::create(['bank_name' => 'Sonali', 'opening_balance' => $opening, 'is_active' => true]);
    }

    private function actingWith(array $permissions): void
    {
        $user = User::create(['name' => 'Clerk', 'username' => 'clerk'.(++$this->seq), 'password' => bcrypt('x'), 'is_active' => true]);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($user);
    }

    // =========================================================== raising pay

    public function test_an_attended_duty_creates_exactly_one_pending_payment(): void
    {
        $duty = $this->duty('assigned');
        $this->assertSame(0, StaffExtraPayment::count(), 'assigned is not attended');

        $duty->update(['status' => 'attended']);

        $this->assertSame(1, StaffExtraPayment::count());
        $extra = $this->extras()->first();
        $this->assertSame('pending', $extra->status);
        $this->assertSame('exam_duty', $extra->kind);
        $this->assertSame($this->teacher->id, $extra->staff_id);
        $this->assertEquals(500, $extra->amount);
        $this->assertEquals(1, $extra->quantity);
        $this->assertSame(ExamDuty::class, $extra->source_type);
        $this->assertSame($duty->id, $extra->source_id);

        // Saving again, re-marking, or asking the service again never makes a second one.
        $duty->update(['notes' => 'tea break']);
        $duty->update(['status' => 'attended']);
        $this->service->fromExamDuty($duty);
        $this->service->fromExamDuty($duty->fresh());

        $this->assertSame(1, StaffExtraPayment::count());
    }

    public function test_a_duty_created_already_attended_also_earns(): void
    {
        $this->duty('attended');

        $this->assertSame(1, StaffExtraPayment::count());
    }

    public function test_absent_and_cancelled_duties_earn_nothing(): void
    {
        $this->duty('absent');
        $this->duty('cancelled', now()->startOfMonth()->addDay()->toDateString());

        $this->assertSame(0, StaffExtraPayment::count());
    }

    public function test_the_chief_invigilator_earns_the_chief_rate(): void
    {
        $this->duty('attended', null, 'chief_invigilator');

        $this->assertEquals(800, $this->extras()->first()->amount);
    }

    public function test_a_zero_rate_creates_nothing(): void
    {
        app(ExtraPayRates::class)->save(['exam_duty_invigilator' => 0]);

        $duty = $this->duty('attended');

        $this->assertSame(0, StaffExtraPayment::count());
        $this->assertNull($this->service->fromExamDuty($duty));
    }

    public function test_the_rate_is_a_snapshot_of_the_day_it_was_earned(): void
    {
        $duty = $this->duty('attended');
        app(ExtraPayRates::class)->save(['exam_duty_invigilator' => 900]);

        $this->service->fromExamDuty($duty);

        $this->assertEquals(500, $this->extras()->first()->amount);
    }

    public function test_a_duty_that_is_no_longer_attended_loses_its_pending_payment_and_gets_it_back(): void
    {
        $duty = $this->duty('attended');
        $id = $this->extras()->first()->id;

        $duty->update(['status' => 'absent']);
        $this->assertSame('cancelled', StaffExtraPayment::find($id)->status);

        $duty->update(['status' => 'attended']);
        $this->assertSame(1, StaffExtraPayment::count());
        $this->assertSame('pending', StaffExtraPayment::find($id)->status);
    }

    public function test_a_payment_cancelled_by_hand_stays_cancelled_when_the_duty_is_merely_saved_again(): void
    {
        $duty = $this->duty('attended');
        $extra = $this->extras()->first();
        $this->service->cancel($extra, 'paid in cash by the principal');

        $duty->update(['notes' => 'edited later']);
        $this->assertSame('cancelled', $extra->fresh()->status);

        // A real change of status (absent, then attended again) is a new decision and does reopen it.
        $duty->update(['status' => 'absent']);
        $duty->update(['status' => 'attended']);
        $this->assertSame('pending', $extra->fresh()->status);
        $this->assertSame(1, StaffExtraPayment::count());
    }

    public function test_deleting_a_duty_cancels_its_pending_payment_but_only_flags_a_paid_one(): void
    {
        $pending = $this->duty('attended');
        $paid = $this->duty('attended', now()->startOfMonth()->addDay()->toDateString());
        $paidExtra = StaffExtraPayment::where('source_id', $paid->id)->first();
        $this->service->payNow($paidExtra, 'cash');

        $pending->delete();
        $paid->delete();

        $this->assertSame('cancelled', StaffExtraPayment::where('source_id', $pending->id)->first()->status);
        $paidExtra->refresh();
        $this->assertSame('paid', $paidExtra->status, 'money already paid is never silently undone');
        $this->assertNotNull($paidExtra->flag_note, 'but a person is told');
    }

    public function test_a_source_can_only_ever_be_paid_once(): void
    {
        $duty = $this->duty('attended');

        $this->expectException(UniqueConstraintViolationException::class);
        StaffExtraPayment::create([
            'staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'exam_duty', 'quantity' => 1, 'rate' => 500, 'amount' => 500,
            'source_type' => ExamDuty::class, 'source_id' => $duty->id, 'status' => 'pending',
        ]);
    }

    public function test_a_proxy_class_that_was_taken_earns_the_proxy_rate(): void
    {
        $proxy = new FakeExtraSource(['id' => 7, 'status' => 'assigned', 'substitute_teacher_id' => $this->teacher->id, 'date' => $this->monthStart]);

        $this->assertNull($this->service->fromProxyClass($proxy), 'only a taken one earns');

        $proxy->status = 'taken';
        $extra = $this->service->fromProxyClass($proxy);

        $this->assertSame('proxy_class', $extra->kind);
        $this->assertEquals(300, $extra->amount);
        $this->assertSame($this->teacher->id, $extra->staff_id);
        $this->assertSame($extra->id, $this->service->fromProxyClass($proxy)->id);
        $this->assertSame(1, StaffExtraPayment::count());

        // Taking it back (the substitute did not go) cancels the pending pay.
        $this->service->cancelForSource($proxy, 'not taken');
        $this->assertSame('cancelled', $extra->fresh()->status);
    }

    public function test_a_notebook_check_pays_per_record_or_per_notebook(): void
    {
        $check = new FakeExtraSource(['id' => 3, 'teacher_id' => $this->teacher->id, 'check_date' => $this->monthStart, 'checked_count' => 40, 'total_students' => 45]);

        $perRecord = $this->service->fromNotebookCheck($check);
        $this->assertEquals(1, $perRecord->quantity);
        $this->assertEquals(50, $perRecord->amount);

        app(ExtraPayRates::class)->save(['notebook_basis' => 'student']);
        $other = new FakeExtraSource(['id' => 4, 'teacher_id' => $this->teacher->id, 'check_date' => $this->monthStart, 'checked_count' => 40, 'total_students' => 45]);
        $perNotebook = $this->service->fromNotebookCheck($other);
        $this->assertEquals(40, $perNotebook->quantity);
        $this->assertEquals(2000, $perNotebook->amount);
        $this->assertSame('notebook_check', $perNotebook->kind);
    }

    // =============================================================== payslips

    public function test_payroll_puts_pending_extras_on_the_payslip_as_one_line_per_kind(): void
    {
        $this->threeDuties();
        $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'bonus', 'quantity' => 1, 'rate' => 700, 'description' => 'Result bonus']);
        // Another month's duty and a cancelled one stay out.
        $this->duty('attended', now()->subMonthsNoOverflow(2)->startOfMonth()->toDateString(), 'invigilator', null, '08:00');

        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);

        $this->assertNotNull($slip);
        $lines = PayslipItem::where('payslip_id', $slip->id)->whereNotNull('extra_kind')->orderBy('extra_kind')->get();
        $this->assertSame(['bonus', 'exam_duty'], $lines->pluck('extra_kind')->all());
        $this->assertStringContainsString('×', $lines[1]->name);
        $this->assertStringContainsString('3', $lines[1]->name);
        $this->assertEquals(1500, $lines[1]->amount);
        $this->assertSame('earning', $lines[1]->type);

        $slip->refresh();
        $this->assertEquals(20000, $slip->basic_salary);
        $this->assertEquals(22200, $slip->gross_earnings);   // 20000 + 3x500 + 700
        $this->assertEquals(22200, $slip->net_pay);

        $this->assertSame(4, StaffExtraPayment::where('status', 'in_payslip')->where('payslip_id', $slip->id)->count());
        $this->assertSame(1, StaffExtraPayment::where('status', 'pending')->count(), 'the other month stays pending');
    }

    public function test_the_bulk_generator_does_the_same(): void
    {
        $this->threeDuties();
        $colleague = $this->staff('Sam');
        app(PayrollService::class)->assignTemplate($colleague->id, SalaryTemplate::first()->id);

        $report = app(PayrollService::class)->generateReport($this->period);

        $this->assertGreaterThanOrEqual(2, $report['created']);
        $mine = Payslip::where('staff_id', $this->teacher->id)->first();
        $this->assertEquals(21500, $mine->gross_earnings);
        $this->assertEquals(21500, $mine->net_pay);
        $this->assertSame(1, PayslipItem::where('payslip_id', $mine->id)->where('extra_kind', 'exam_duty')->count());
        $this->assertSame(3, StaffExtraPayment::where('status', 'in_payslip')->where('payslip_id', $mine->id)->count());

        // Someone with nothing extra is paid exactly their salary.
        $theirs = Payslip::where('staff_id', $colleague->id)->first();
        $this->assertEquals(20000, $theirs->net_pay);
        $this->assertSame(0, PayslipItem::where('payslip_id', $theirs->id)->whereNotNull('extra_kind')->count());
    }

    public function test_advance_recovery_is_measured_on_the_net_pay_that_includes_extras(): void
    {
        $this->threeDuties();
        SalaryAdvance::create(['staff_id' => $this->teacher->id, 'amount' => 30000, 'status' => 'approved', 'recovered_amount' => 0, 'requested_at' => now()->toDateString()]);

        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);

        $this->assertEquals(21500, $slip->net_pay);
        $this->assertEquals(21500, $slip->advance_deduction, 'recovery takes up to the whole (bigger) net pay');
        $this->assertEquals(0, $slip->payableAmount());
    }

    public function test_deleting_a_payslip_returns_the_extras_to_pending_and_restoring_puts_them_back(): void
    {
        $this->threeDuties();
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);
        $this->assertEquals(21500, $slip->net_pay);

        $slip->delete();

        $this->assertSame(3, StaffExtraPayment::where('status', 'pending')->whereNull('payslip_id')->count());
        $this->assertSame(0, PayslipItem::where('payslip_id', $slip->id)->whereNotNull('extra_kind')->count());
        $trashed = Payslip::withTrashed()->find($slip->id);
        $this->assertEquals(20000, $trashed->gross_earnings);
        $this->assertEquals(20000, $trashed->net_pay);

        $trashed->restore();

        $this->assertSame(3, StaffExtraPayment::where('status', 'in_payslip')->where('payslip_id', $slip->id)->count());
        $this->assertEquals(21500, $slip->fresh()->net_pay);
        $this->assertSame(1, PayslipItem::where('payslip_id', $slip->id)->where('extra_kind', 'exam_duty')->count());
    }

    public function test_deleting_a_payslip_for_good_lets_a_new_one_take_the_extras_again(): void
    {
        $this->threeDuties();
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);
        $slip->delete();
        Payslip::withTrashed()->find($slip->id)->forceDelete();

        $again = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);

        $this->assertEquals(21500, $again->net_pay);
        $this->assertSame(3, StaffExtraPayment::where('status', 'in_payslip')->where('payslip_id', $again->id)->count());
    }

    public function test_paying_the_payslip_pays_its_extras_in_one_expense(): void
    {
        $this->threeDuties();
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);

        app(PayrollService::class)->markPaid($slip, 'cash', now()->toDateString());

        $this->assertSame(3, StaffExtraPayment::where('status', 'paid')->count());
        $this->assertSame(now()->toDateString(), StaffExtraPayment::first()->paid_on->toDateString());
        $this->assertSame('cash', StaffExtraPayment::first()->method);
        $this->assertEquals(21500, AccountTransaction::where('source_module', 'payroll')->where('source_id', $slip->id)->value('amount'));
        $this->assertSame(0, AccountTransaction::where('source_module', 'staff_extra_payment')->count(), 'no second expense for the same money');
    }

    public function test_an_unpaid_payslip_can_take_a_late_extra_and_a_paid_one_cannot(): void
    {
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);
        $this->assertEquals(20000, $slip->net_pay);

        $this->duty('attended');   // earned after the payslip was made
        $this->assertSame(1, $this->service->addToPayslip($slip));

        $slip->refresh();
        $this->assertEquals(20500, $slip->net_pay);
        $this->assertSame(1, PayslipItem::where('payslip_id', $slip->id)->whereNotNull('extra_kind')->count());
        $this->assertSame(0, $this->service->addToPayslip($slip), 'nothing left to add');

        app(PayrollService::class)->markPaid($slip, 'cash');
        $this->duty('attended', now()->startOfMonth()->addDay()->toDateString());
        $this->expectException(ValidationException::class);
        $this->service->addToPayslip($slip->fresh());
    }

    public function test_cancelling_an_extra_that_is_on_a_payslip_takes_it_off_the_payslip(): void
    {
        $this->threeDuties();
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);

        $this->service->cancel($this->extras()->first(), 'wrongly marked');

        $slip->refresh();
        $this->assertEquals(21000, $slip->net_pay);
        $this->assertSame(1500 - 500, (int) PayslipItem::where('payslip_id', $slip->id)->where('extra_kind', 'exam_duty')->value('amount'));
        $this->assertSame('cancelled', $this->extras()->first()->status);
        $this->assertNull($this->extras()->first()->payslip_id);
    }

    // ============================================================== pay now

    public function test_pay_now_posts_an_expense_and_is_never_added_to_a_payslip(): void
    {
        $duty = $this->duty('attended');
        $extra = $this->extras()->first();

        $paid = $this->service->payNow($extra, 'cash');

        $this->assertSame('paid', $paid->status);
        $this->assertSame(now()->toDateString(), $paid->paid_on->toDateString());
        $tx = AccountTransaction::where('source_module', 'staff_extra_payment')->where('source_id', $extra->id)->first();
        $this->assertNotNull($tx);
        $this->assertSame('expense', $tx->type);
        $this->assertEquals(500, $tx->amount);

        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);
        $this->assertEquals(20000, $slip->net_pay, 'already paid, so not in the payslip');
        $this->assertSame(0, PayslipItem::where('payslip_id', $slip->id)->whereNotNull('extra_kind')->count());

        $this->expectException(ValidationException::class);
        $this->service->payNow($extra->fresh(), 'cash');
    }

    public function test_pay_now_by_bank_is_refused_when_the_account_cannot_cover_it(): void
    {
        $this->duty('attended');
        $extra = $this->extras()->first();
        $poor = $this->bank(100);

        try {
            $this->service->payNow($extra, 'bank', $poor->id);
            $this->fail('expected an overdraft refusal');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('bank_account_id', $e->errors());
        }

        $this->assertSame('pending', $extra->fresh()->status);
        $this->assertSame(0, AccountTransaction::where('source_module', 'staff_extra_payment')->count());

        $rich = $this->bank(10000);
        $this->service->payNow($extra, 'bank', $rich->id);
        $this->assertSame($rich->id, $extra->fresh()->bank_account_id);
        $this->assertSame($rich->id, AccountTransaction::where('source_module', 'staff_extra_payment')->value('bank_account_id'));
    }

    public function test_a_paid_or_cancelled_payment_cannot_be_paid_or_cancelled_again(): void
    {
        $this->duty('attended');
        $extra = $this->extras()->first();
        $this->service->payNow($extra, 'cash');

        try {
            $this->service->cancel($extra->fresh(), 'oops');
            $this->fail('a paid payment cannot be cancelled');
        } catch (ValidationException) {
            $this->assertSame('paid', $extra->fresh()->status);
        }
    }

    // ============================================================ manual rows

    public function test_a_hand_made_payment_uses_the_rate_card_unless_typed_over_with_a_reason(): void
    {
        $viaRate = $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'extra_class', 'quantity' => 3]);
        $this->assertEquals(200, $viaRate->rate);
        $this->assertEquals(600, $viaRate->amount);
        $this->assertFalse($viaRate->amount_overridden);

        $typed = $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'extra_class', 'quantity' => 3, 'amount' => 500, 'override_reason' => 'half rate agreed']);
        $this->assertEquals(500, $typed->amount);
        $this->assertTrue($typed->amount_overridden);

        $this->expectException(ValidationException::class);
        $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'extra_class', 'quantity' => 3, 'amount' => 500]);
    }

    public function test_a_bonus_needs_an_amount_because_it_has_no_rate(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'bonus', 'quantity' => 1]);
    }

    public function test_only_a_pending_payment_can_be_edited(): void
    {
        $extra = $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'overtime', 'quantity' => 2]);
        $this->service->update($extra, ['quantity' => 4]);
        $this->assertEquals(400, $extra->fresh()->amount);

        $this->service->payNow($extra, 'cash');

        $this->expectException(ValidationException::class);
        $this->service->update($extra->fresh(), ['quantity' => 1]);
    }

    // ============================================================== summary

    public function test_the_summary_totals_per_kind_pending_versus_paid(): void
    {
        $this->threeDuties();
        $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'bonus', 'quantity' => 1, 'amount' => 1000]);
        $this->service->payNow(StaffExtraPayment::where('kind', 'bonus')->first(), 'cash');
        $this->service->cancel($this->extras()->first(), 'mistake');   // cancelled rows are not counted
        $other = $this->staff('Zed');
        $this->duty('attended', null, 'invigilator', $other, '13:00');

        $summary = $this->service->summaryFor($this->teacher->id);

        $this->assertSame(['exam_duty', 'bonus'], array_keys($summary['by_kind']));
        $this->assertSame(2, $summary['by_kind']['exam_duty']['count']);
        $this->assertEquals(1000, $summary['by_kind']['exam_duty']['total']);
        $this->assertEquals(1000, $summary['by_kind']['exam_duty']['pending']);
        $this->assertEquals(1000, $summary['by_kind']['bonus']['paid']);
        $this->assertEquals(2000, $summary['totals']['total']);
        $this->assertEquals(1000, $summary['totals']['pending']);
        $this->assertEquals(1000, $summary['totals']['paid']);
        $this->assertEquals(1000, $summary['totals']['awaiting']);
        $this->assertCount(3, $summary['recent']);

        $this->assertCount(2, $this->service->summaryFor($this->teacher->id, null, null, 2)['recent']);
        $this->assertSame(0, $this->service->summaryFor($this->teacher->id, '2000-01-01', '2000-01-31')['totals']['count']);
    }

    // =================================================================== HTTP

    public function test_the_list_filters_and_totals(): void
    {
        $this->threeDuties();
        $this->service->create(['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'bonus', 'quantity' => 1, 'amount' => 1000]);
        $other = $this->staff('Zed');
        $this->service->create(['staff_id' => $other->id, 'pay_date' => $this->monthStart, 'kind' => 'overtime', 'quantity' => 1]);

        $count = fn (array $q) => $this->get(route('payroll.extras.index', $q))->assertOk()->viewData('extras')->total();

        $this->assertSame(5, $count([]));
        $this->assertSame(4, $count(['staff_id' => $this->teacher->id]));
        $this->assertSame(1, $count(['kind' => 'bonus']));
        $this->assertSame(5, $count(['status' => 'pending']));
        $this->assertSame(0, $count(['status' => 'paid']));
        $this->assertSame(1, $count(['q' => 'Zed']));
        $this->assertSame(0, $count(['from' => now()->addMonths(2)->toDateString()]));
        $this->assertSame(5, $count(['from' => $this->monthStart, 'to' => now()->endOfMonth()->toDateString()]));
        $this->get(route('payroll.extras.index'))->assertSee(__('kit.sl'));
    }

    public function test_adding_editing_cancelling_and_paying_through_the_screens(): void
    {
        $this->post(route('payroll.extras.store'), [
            'staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'extra_class', 'quantity' => 2, 'description' => 'Saturday revision',
        ])->assertSessionHasNoErrors();
        $extra = StaffExtraPayment::first();
        $this->assertEquals(400, $extra->amount);

        $this->put(route('payroll.extras.update', $extra), ['pay_date' => $this->monthStart, 'quantity' => 3, 'staff_id' => $this->teacher->id, 'kind' => 'extra_class'])
            ->assertSessionHasNoErrors();
        $this->assertEquals(600, $extra->fresh()->amount);

        $this->post(route('payroll.extras.pay', $extra), ['payment_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $extra->fresh()->status);

        // Paid: no more edits, cancels or deletes.
        $this->get(route('payroll.extras.edit', $extra))->assertRedirect(route('payroll.extras.show', $extra));
        $this->post(route('payroll.extras.cancel', $extra), ['reason' => 'x'])->assertSessionHasErrors('status');
        $this->delete(route('payroll.extras.destroy', $extra))->assertSessionHas('error');
        $this->assertNull($extra->fresh()->deleted_at);
    }

    public function test_pay_now_by_bank_needs_a_bank_account(): void
    {
        $this->duty('attended');
        $extra = $this->extras()->first();

        $this->post(route('payroll.extras.pay', $extra), ['payment_method' => 'bank'])->assertSessionHasErrors('bank_account_id');
        $this->assertSame('pending', $extra->fresh()->status);
    }

    public function test_a_payment_from_a_duty_keeps_its_person_and_kind(): void
    {
        $this->duty('attended');
        $extra = $this->extras()->first();
        $other = $this->staff('Zed');

        $this->put(route('payroll.extras.update', $extra), ['pay_date' => $this->monthStart, 'quantity' => 1, 'staff_id' => $other->id])->assertSessionHasErrors('staff_id');
        $this->put(route('payroll.extras.update', $extra), ['pay_date' => $this->monthStart, 'quantity' => 2])->assertSessionHasNoErrors();

        $this->assertSame($this->teacher->id, $extra->fresh()->staff_id);
        $this->assertEquals(1000, $extra->fresh()->amount);
    }

    public function test_the_form_refuses_silly_numbers_and_future_dates(): void
    {
        $base = ['staff_id' => $this->teacher->id, 'pay_date' => $this->monthStart, 'kind' => 'extra_class', 'quantity' => 1];

        $this->post(route('payroll.extras.store'), ['quantity' => 0] + $base)->assertSessionHasErrors('quantity');
        $this->post(route('payroll.extras.store'), ['quantity' => 999999] + $base)->assertSessionHasErrors('quantity');
        $this->post(route('payroll.extras.store'), ['rate' => 99999999999] + $base)->assertSessionHasErrors('rate');
        $this->post(route('payroll.extras.store'), ['pay_date' => now()->addDay()->toDateString()] + $base)->assertSessionHasErrors('pay_date');
        $this->post(route('payroll.extras.store'), ['kind' => 'nonsense'] + $base)->assertSessionHasErrors('kind');
        $this->post(route('payroll.extras.store'), ['quantity' => 99999, 'rate' => 9999999] + $base)->assertSessionHasErrors('amount');   // would not fit the column
        $this->post(route('payroll.extras.store'), ['amount' => 5] + $base)->assertSessionHasErrors('override_reason');

        $this->assertSame(0, StaffExtraPayment::count());
    }

    public function test_adding_a_pending_extra_to_an_unpaid_payslip_from_the_list(): void
    {
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);
        $this->duty('attended');
        $extra = $this->extras()->first();

        $this->get(route('payroll.extras.index'))->assertOk()->assertViewHas('slips', fn ($s) => $s->has($this->teacher->id.'|'.$this->period));
        $this->post(route('payroll.extras.toPayslip', $extra))->assertSessionHasNoErrors();

        $this->assertSame('in_payslip', $extra->fresh()->status);
        $this->assertEquals(20500, $slip->fresh()->net_pay);
        $this->post(route('payroll.extras.toPayslip', $extra))->assertSessionHasErrors('payslip');   // no longer pending
    }

    public function test_trash_lifecycle_for_pending_rows_and_money_rows_are_locked(): void
    {
        $this->threeDuties();
        [$a, $b, $c] = $this->extras()->all();
        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);   // all three are now in the payslip
        $this->assertSame('in_payslip', $a->fresh()->status);

        // On a payslip: locked (cancel it instead).
        $this->delete(route('payroll.extras.destroy', $a))->assertSessionHas('error');
        $this->assertNull($a->fresh()->deleted_at);

        $this->service->cancel($a->fresh(), 'duplicate');
        $this->service->cancel($b->fresh(), 'duplicate');
        $this->delete(route('payroll.extras.destroy', $a))->assertSessionHas('status');
        $this->assertSoftDeleted($a);

        $this->get(route('payroll.extras.index', ['trashed' => 1]))->assertOk()
            ->assertViewHas('extras', fn ($p) => $p->pluck('id')->map(fn ($i) => (int) $i)->all() === [$a->id]);
        $this->post(route('payroll.extras.restore', $a->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($a);

        $this->post(route('payroll.extras.bulk'), ['action' => 'delete', 'ids' => [$a->id, $b->id, $c->id]]);   // $c rides on the payslip: skipped
        $this->assertSoftDeleted($a);
        $this->assertSoftDeleted($b);
        $this->assertNotSoftDeleted($c);

        $this->delete(route('payroll.extras.force', $c->id))->assertSessionHas('error');   // live: never force-deleted
        $this->delete(route('payroll.extras.force', $a->id))->assertSessionHas('status');
        $this->assertNull(StaffExtraPayment::withTrashed()->find($a->id));
    }

    public function test_a_trashed_pending_row_is_left_out_of_payroll(): void
    {
        $this->threeDuties();
        $this->extras()->first()->delete();

        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);

        $this->assertEquals(21000, $slip->net_pay);
    }

    public function test_reports_statement_exports_and_rates_screens(): void
    {
        $this->threeDuties();
        $this->service->payNow($this->extras()->first(), 'cash');

        $report = $this->get(route('payroll.extras.report'))->assertOk()->assertSee('Tina');
        $this->assertEquals(1500, $report->viewData('totals')->total);
        $this->get(route('payroll.extras.report', ['from' => '2000-01-01', 'to' => '2000-01-31']))->assertOk()->assertDontSee('Tina');
        $this->get(route('payroll.extras.statement', ['staff' => $this->teacher->id]))->assertOk()->assertSee('Tina')->assertSee('1,500.00');
        $pdf = $this->get(route('payroll.extras.statement', ['staff' => $this->teacher->id, 'format' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $csv = $this->get(route('payroll.extras.export', ['format' => 'csv']))->assertOk();
        $this->assertStringContainsString('Tina', $csv->streamedContent());
        $this->get(route('payroll.extras.report.export', ['format' => 'excel']))->assertOk();
        $this->get(route('payroll.extras.export', ['format' => 'bogus']))->assertNotFound();

        foreach ([route('payroll.extras.create'), route('payroll.extras.show', $this->extras()->first()), route('payroll.extras.edit', $this->extras()->last()), route('payroll.extra-rates.edit')] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_rate_card_saves_and_zero_means_not_paid(): void
    {
        $this->put(route('payroll.extra-rates.update'), [
            'exam_duty_invigilator' => 750, 'exam_duty_chief' => 1000, 'proxy_class' => 0, 'notebook_check' => 5, 'extra_class' => 300, 'overtime' => 120.5,
            'notebook_basis' => 'student',
        ])->assertSessionHasNoErrors();

        $rates = app(ExtraPayRates::class);
        $this->assertSame(750.0, $rates->rateFor('exam_duty'));
        $this->assertSame(1000.0, $rates->rateFor('exam_duty', 'chief_invigilator'));
        $this->assertSame(0.0, $rates->rateFor('proxy_class'));
        $this->assertSame(120.5, $rates->rateFor('overtime'));
        $this->assertSame(0.0, $rates->rateFor('bonus'));
        $this->assertSame('student', $rates->notebookBasis());

        $this->put(route('payroll.extra-rates.update'), ['exam_duty_invigilator' => -1] + $rates->all() + ['notebook_basis' => 'record'])->assertSessionHasErrors('exam_duty_invigilator');
        $this->put(route('payroll.extra-rates.update'), ['exam_duty_invigilator' => 99999999999] + $rates->all() + ['notebook_basis' => 'record'])->assertSessionHasErrors('exam_duty_invigilator');
        $this->put(route('payroll.extra-rates.update'), $rates->all() + ['notebook_basis' => 'weird'])->assertSessionHasErrors('notebook_basis');
    }

    // ===================================================== real source models

    private function placement(): array
    {
        return $this->classAndSection() + [
            'subject_id' => Subject::firstOrCreate(['name' => 'Maths'], ['type' => 'theory', 'is_active' => true])->id,
        ];
    }

    public function test_a_real_notebook_check_raises_one_pending_payment_and_follows_its_count(): void
    {
        if (! class_exists(NotebookCheck::class) || ! Schema::hasTable('notebook_checks')) {
            $this->markTestSkipped('Homework notebook checks are not installed.');
        }

        $check = NotebookCheck::create($this->placement() + [
            'check_date' => $this->monthStart, 'teacher_id' => $this->teacher->id, 'kind' => 'classwork', 'total_students' => 40, 'checked_count' => 38,
        ]);

        $this->assertSame(1, StaffExtraPayment::count());
        $extra = $this->extras()->first();
        $this->assertSame('notebook_check', $extra->kind);
        $this->assertSame($this->teacher->id, $extra->staff_id);
        $this->assertEquals(50, $extra->amount, 'per record by default');
        $this->assertSame(NotebookCheck::class, $extra->source_type);
        $this->assertSame($check->id, $extra->source_id);

        // Saving it again never makes a second payment.
        $check->update(['remarks' => 'tidy']);
        $this->assertSame(1, StaffExtraPayment::count());

        // Per notebook counted: correcting the count while the pay is pending corrects the pay (same rate).
        app(ExtraPayRates::class)->save(['notebook_basis' => 'student']);
        $other = NotebookCheck::create($this->placement() + [
            'check_date' => now()->startOfMonth()->addDay()->toDateString(), 'teacher_id' => $this->teacher->id, 'kind' => 'homework', 'total_students' => 40, 'checked_count' => 30,
        ]);
        $perNotebook = StaffExtraPayment::where('source_id', $other->id)->first();
        $this->assertEquals(30, $perNotebook->quantity);
        $this->assertEquals(1500, $perNotebook->amount);

        $other->update(['checked_count' => 36]);
        $this->assertSame(1, StaffExtraPayment::where('source_id', $other->id)->count());
        $this->assertEquals(1800, $perNotebook->fresh()->amount);

        // Deleting the check takes the pending pay away.
        $other->delete();
        $this->assertSame('cancelled', $perNotebook->fresh()->status);
        $this->assertSame('pending', $extra->fresh()->status);
    }

    public function test_the_real_notebook_scopes_and_a_zero_count_per_notebook_pay_nothing(): void
    {
        if (! class_exists(NotebookCheck::class) || ! Schema::hasTable('notebook_checks')) {
            $this->markTestSkipped('Homework notebook checks are not installed.');
        }

        app(ExtraPayRates::class)->save(['notebook_basis' => 'student']);
        $check = NotebookCheck::create($this->placement() + [
            'check_date' => $this->monthStart, 'teacher_id' => $this->teacher->id, 'kind' => 'classwork', 'total_students' => 10, 'checked_count' => 0,
        ]);

        $this->assertSame(0, StaffExtraPayment::count(), 'nothing counted, nothing to pay');
        $this->assertSame(1, NotebookCheck::by($this->teacher->id)->between($this->monthStart, null)->count());

        $check->update(['checked_count' => 4]);
        $this->assertEquals(200, $this->extras()->first()->amount);
        $check->update(['checked_count' => 0]);
        $this->assertSame('cancelled', $this->extras()->first()->status, 'emptied before it was paid: cancelled');
    }

    public function test_a_real_proxy_class_that_is_taken_earns_and_one_that_is_cancelled_loses_it(): void
    {
        if (! class_exists(ProxyClass::class) || ! Schema::hasTable('proxy_classes')) {
            $this->markTestSkipped('Timetable proxy classes are not installed.');
        }

        $absent = $this->staff('Abe');
        $period = ClassPeriod::create(['name' => 'P1', 'start_time' => '09:00', 'end_time' => '09:45', 'position' => 1, 'is_active' => true]);
        $proxy = ProxyClass::create($this->placement() + [
            'date' => $this->monthStart, 'class_period_id' => $period->id, 'absent_teacher_id' => $absent->id,
            'substitute_teacher_id' => $this->teacher->id, 'reason' => 'leave', 'status' => 'assigned',
        ]);
        $this->assertSame(0, StaffExtraPayment::count(), 'assigned is not taken');

        $proxy->update(['status' => 'taken', 'taken_at' => now()]);

        $extra = $this->extras()->first();
        $this->assertSame('proxy_class', $extra->kind);
        $this->assertSame($this->teacher->id, $extra->staff_id);   // the SUBSTITUTE is paid, not the absent teacher
        $this->assertEquals(300, $extra->amount);

        $proxy->update(['notes' => 'again']);
        $this->assertSame(1, StaffExtraPayment::count());

        $proxy->update(['status' => 'cancelled']);
        $this->assertSame('cancelled', $extra->fresh()->status);

        $proxy->update(['status' => 'taken']);
        $this->assertSame('pending', $extra->fresh()->status);
        $this->assertSame(1, StaffExtraPayment::count());

        $slip = app(PayrollService::class)->generateFor($this->teacher->id, $this->period);
        $this->assertEquals(20300, $slip->net_pay);
    }

    // ========================================================== permissions

    public function test_without_permission_everything_is_forbidden(): void
    {
        $this->duty('attended');
        $extra = $this->extras()->first();
        $this->actingWith([]);

        $this->get(route('payroll.extras.index'))->assertForbidden();
        $this->get(route('payroll.extras.report'))->assertForbidden();
        $this->get(route('payroll.extras.statement', ['staff' => $this->teacher->id]))->assertForbidden();
        $this->get(route('payroll.extra-rates.edit'))->assertForbidden();
        $this->post(route('payroll.extras.store'), [])->assertForbidden();
        $this->post(route('payroll.extras.pay', $extra), ['payment_method' => 'cash'])->assertForbidden();
        $this->delete(route('payroll.extras.destroy', $extra))->assertForbidden();
    }

    public function test_each_action_needs_its_own_permission(): void
    {
        $this->duty('attended');
        $extra = $this->extras()->first();

        $this->actingWith(['payroll.view']);
        $this->get(route('payroll.extras.index'))->assertOk();
        $this->get(route('payroll.extras.show', $extra))->assertOk();
        $this->get(route('payroll.extras.create'))->assertForbidden();
        $this->get(route('payroll.extras.edit', $extra))->assertForbidden();
        $this->post(route('payroll.extras.pay', $extra), ['payment_method' => 'cash'])->assertForbidden();
        $this->post(route('payroll.extras.cancel', $extra))->assertForbidden();
        $this->get(route('payroll.extra-rates.edit'))->assertForbidden();

        $this->actingWith(['payroll.view', 'payroll.create', 'payroll.edit']);
        $this->get(route('payroll.extras.create'))->assertOk();
        $this->get(route('payroll.extra-rates.edit'))->assertOk();
        $this->delete(route('payroll.extras.destroy', $extra))->assertForbidden();   // needs payroll.delete
        $this->post(route('payroll.extras.restore', $extra->id))->assertForbidden();

        $this->actingWith(['payroll.view', 'payroll.delete']);
        $this->delete(route('payroll.extras.destroy', $extra))->assertSessionHas('status');
        $this->assertSoftDeleted($extra);
    }
}

/** Stands in for a Timetable ProxyClass / Homework NotebookCheck, which may not exist yet. */
class FakeExtraSource extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    public function getMorphClass(): string
    {
        return 'fake.extra_source';
    }
}
