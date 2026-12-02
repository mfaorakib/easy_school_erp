<?php

namespace Modules\Fees\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Accounting\Models\AccountTransaction;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeePaymentIntent;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendDisbursement;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Tests\Support\FeesFixtures;
use Tests\TestCase;

/** Student fines (QA FN-1), stipends (ST-A) and the confirm-payment queue (A-5/A-6). */
class FinesStipendsIntentsTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function books(string $module, int $id): ?AccountTransaction
    {
        return AccountTransaction::allYears()->withTrashed()->where('source_module', $module)->where('source_id', $id)->first();
    }

    // ---------------------------------------------------------------- fines

    public function test_fn1_fine_dates_and_amounts_are_sane(): void
    {
        $s = $this->student();
        $ok = ['student_id' => $s->id, 'reason' => 'Late', 'amount' => 50, 'fine_date' => date('Y-m-d')];

        $this->post(route('fees.fines.store'), ['fine_date' => '2031-05-01'] + $ok)->assertSessionHasErrors('fine_date');
        $this->post(route('fees.fines.store'), ['fine_date' => '2001-01-01'] + $ok)->assertSessionHasErrors('fine_date');
        $this->post(route('fees.fines.store'), ['amount' => '99999999999'] + $ok)->assertSessionHasErrors('amount');
        $this->assertSame(0, StudentFine::count());

        $this->post(route('fees.fines.store'), $ok)->assertSessionHasNoErrors();
        $this->assertSame(1, StudentFine::count());
    }

    public function test_fn1_a_pending_fine_can_be_edited_waived_and_deleted_and_a_collected_one_is_locked(): void
    {
        $fine = $this->fine(null, 50);

        $this->put(route('fees.fines.update', $fine), ['reason' => 'Talking', 'amount' => 75, 'fine_date' => date('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertEquals(75, $fine->fresh()->amount);

        $this->post(route('fees.fines.waive', $fine), [])->assertSessionHasErrors('reason');
        $this->post(route('fees.fines.waive', $fine), ['reason' => 'Parent request'])->assertSessionHasNoErrors();
        $this->assertSame('waived', $fine->fresh()->status());
        $this->post(route('fees.fines.collect', $fine))->assertSessionHasErrors();   // waived: cannot be collected
        $this->get(route('fees.fines.edit', $fine))->assertRedirect(route('fees.fines.show', $fine));

        $paid = $this->fine(null, 40);
        $this->post(route('fees.fines.collect', $paid))->assertSessionHasNoErrors();
        $this->assertSame('collected', $paid->fresh()->status());
        $this->assertSame(now()->toDateString(), $this->books('student_fine', $paid->id)->transaction_date->toDateString());
        $this->put(route('fees.fines.update', $paid), ['reason' => 'x', 'amount' => 1, 'fine_date' => date('Y-m-d')])->assertSessionHas('error');
    }

    public function test_deleting_a_collected_fine_takes_its_income_out_of_the_books_and_restore_puts_it_back(): void
    {
        $fine = $this->fine(null, 40);
        $this->post(route('fees.fines.collect', $fine));
        $this->assertFalse($this->books('student_fine', $fine->id)->trashed());

        $this->delete(route('fees.fines.destroy', $fine))->assertRedirect();
        $this->assertSoftDeleted($fine);
        $this->assertTrue($this->books('student_fine', $fine->id)->trashed());
        $this->get(route('fees.fines.index', ['trashed' => 1]))->assertViewHas('fines', fn ($p) => $p->total() === 1);

        $this->post(route('fees.fines.restore', $fine->id));
        $this->assertNotSoftDeleted($fine);
        $this->assertFalse($this->books('student_fine', $fine->id)->trashed());

        $this->delete(route('fees.fines.destroy', $fine));
        $this->delete(route('fees.fines.force', $fine->id))->assertSessionHas('status');
        $this->assertNull(StudentFine::withTrashed()->find($fine->id));
    }

    // -------------------------------------------------------------- stipends

    private function disburse(StipendAward $award, array $over = [])
    {
        return $this->post(route('fees.stipends.awards.disburse', $award), $over + [
            'amount' => 300, 'paid_on' => date('Y-m-d'), 'method' => 'Cash', 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_sta_a_disbursement_cannot_exceed_the_instalment_and_a_period_is_paid_once(): void
    {
        $award = $this->award();

        $this->disburse($award, ['amount' => 99999])->assertSessionHasErrors('amount');
        $this->assertSame(0, StipendDisbursement::count());

        $this->disburse($award, ['period' => 'Q1'])->assertSessionHasNoErrors();
        $this->assertSame(1, StipendDisbursement::count());

        // a second payment for the same period is refused with a message, not silently dropped
        $this->disburse($award, ['period' => 'Q1'])->assertSessionHasErrors('period');
        $this->assertSame(1, StipendDisbursement::count());

        // a different period is a different payment
        $this->disburse($award, ['period' => 'Q2'])->assertSessionHasNoErrors();
        $this->assertSame(2, StipendDisbursement::count());

        // the same form token twice (a double click) is one payment, no error
        $data = ['period' => 'Q3', 'idempotency_key' => 'same-token'];
        $this->disburse($award, $data)->assertSessionHasNoErrors();
        $this->disburse($award, $data)->assertSessionHasNoErrors();
        $this->assertSame(3, StipendDisbursement::count());
    }

    public function test_sta_voiding_a_disbursement_removes_its_expense_and_restore_reposts_it(): void
    {
        $award = $this->award();
        $this->disburse($award, ['period' => 'Q1']);
        $d = StipendDisbursement::first();
        $this->assertFalse($this->books('stipend', $d->id)->trashed());
        $this->assertEquals(300, $award->fresh()->paidTotal());

        $this->delete(route('fees.stipends.disbursements.destroy', $d), ['reason' => 'wrong student'])->assertRedirect();
        $this->assertSoftDeleted($d);
        $this->assertTrue($this->books('stipend', $d->id)->trashed());
        $this->assertEquals(0, $award->fresh()->paidTotal());
        $this->assertSame('wrong student', StipendDisbursement::withTrashed()->find($d->id)->void_reason);

        // the period is free again, so paying it anew makes restoring the voided one a clash
        $this->disburse($award, ['period' => 'Q1']);
        $this->post(route('fees.stipends.disbursements.restore', $d->id))->assertSessionHas('error');
        $this->assertSoftDeleted($d);

        StipendDisbursement::whereKeyNot($d->id)->first()->delete();
        $this->post(route('fees.stipends.disbursements.restore', $d->id))->assertSessionHas('status');
        $this->assertNotSoftDeleted($d);
        $this->assertFalse($this->books('stipend', $d->id)->trashed());
    }

    public function test_sta_awards_can_be_edited_revoked_and_restored_and_a_paid_award_is_protected(): void
    {
        $program = $this->program();
        $award = $this->award($program);

        $this->get(route('fees.stipends.awards.edit', $award))->assertOk();
        $this->put(route('fees.stipends.awards.update', $award), ['status' => 'suspended', 'amount' => 250])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $award->fresh()->status);
        $this->put(route('fees.stipends.awards.update', $award), ['status' => 'active', 'amount' => '99999999999'])->assertSessionHasErrors('amount');
        $this->put(route('fees.stipends.awards.update', $award), ['status' => 'active', 'amount' => 300]);

        $this->delete(route('fees.stipends.programs.destroy', $program))->assertSessionHas('error');   // has an award

        $this->delete(route('fees.stipends.awards.destroy', $award));
        $this->assertSoftDeleted($award);
        $this->get(route('fees.stipends.awards.index', ['trashed' => 1]))->assertViewHas('awards', fn ($p) => $p->total() === 1);
        $this->post(route('fees.stipends.awards.restore', $award->id));
        $this->assertNotSoftDeleted($award);

        $this->disburse($award, ['period' => 'Q1']);
        $this->delete(route('fees.stipends.awards.destroy', $award))->assertSessionHas('error');
        $this->assertNotSoftDeleted($award);
    }

    public function test_stipend_program_trash_lifecycle_and_number_caps(): void
    {
        $this->post(route('fees.stipends.programs.store'), ['name' => 'Big', 'source' => 'trust', 'default_amount' => '99999999999'])
            ->assertSessionHasErrors('default_amount');

        $p = $this->program(['name' => 'Spare', 'code' => 'SP']);
        $this->delete(route('fees.stipends.programs.destroy', $p));
        $this->assertSoftDeleted($p);
        $this->get(route('fees.stipends.programs.index', ['trashed' => 1]))->assertViewHas('programs', fn ($pg) => $pg->total() === 1);
        $this->post(route('fees.stipends.programs.restore', $p->id));
        $this->assertNotSoftDeleted($p);
        $this->post(route('fees.stipends.programs.bulk'), ['action' => 'delete', 'ids' => [$p->id]]);
        $this->post(route('fees.stipends.programs.bulk'), ['action' => 'force', 'ids' => [$p->id]]);
        $this->assertNull(StipendProgram::withTrashed()->find($p->id));
    }

    // ---------------------------------------------------- confirm payment queue

    public function test_a5_a6_cash_can_be_confirmed_without_a_reference_but_bank_cannot(): void
    {
        $a = $this->assignment(1000);
        $cash = $this->intent($a, 100, 'Cash');
        $bank = $this->intent($a, 100, 'Bank Transfer');

        $this->post(route('fees.intents.confirm', $bank))->assertSessionHas('error');
        $this->assertSame('pending', $bank->fresh()->status);

        $this->post(route('fees.intents.confirm', $cash))->assertSessionHas('status');
        $this->assertSame('completed', $cash->fresh()->status);
        $this->assertSame(1, FeePayment::count());
        $this->assertNull(FeePayment::first()->reference);

        $bank->update(['gateway_reference' => 'TXN-9']);
        $this->post(route('fees.intents.confirm', $bank))->assertSessionHas('status');
        $this->assertSame('TXN-9', FeePayment::where('method', 'Bank Transfer')->first()->reference);
    }

    public function test_the_confirm_queue_defaults_to_pending_has_a_trash_tab_and_lifecycle(): void
    {
        $a = $this->assignment(1000);
        $pending = $this->intent($a, 100);
        $done = $this->intent($a, 50);
        $done->update(['status' => 'completed']);

        $this->get(route('fees.intents.index'))->assertViewHas('intents', fn ($p) => $p->total() === 1 && $p->first()->is($pending));
        $this->get(route('fees.intents.index', ['status' => 'all']))->assertViewHas('intents', fn ($p) => $p->total() === 2);

        $this->post(route('fees.intents.reject', $pending), [])->assertSessionHasErrors('reason');
        $this->post(route('fees.intents.reject', $pending), ['reason' => 'No money received'])->assertSessionHas('status');
        $this->assertSame('failed', $pending->fresh()->status);

        $this->delete(route('fees.intents.destroy', $done));
        $this->assertSoftDeleted($done);
        $this->get(route('fees.intents.index', ['trashed' => 1, 'status' => 'all']))->assertViewHas('intents', fn ($p) => $p->total() === 1);
        $this->post(route('fees.intents.restore', $done->id));
        $this->assertNotSoftDeleted($done);
        $this->delete(route('fees.intents.destroy', $done));
        $this->delete(route('fees.intents.force', $done->id))->assertSessionHas('status');
        $this->assertNull(FeePaymentIntent::withTrashed()->find($done->id));

        $this->actingAsRole('teacher');
        $this->post(route('fees.intents.confirm', $pending))->assertForbidden();
        $this->delete(route('fees.intents.destroy', $pending))->assertForbidden();
    }
}
