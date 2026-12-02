<?php

namespace Modules\Fees\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Http\Controllers\FeeReceiptPrintController;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Tests\Support\FeesFixtures;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Printing many fee receipts at once: the ticked rows, everything the list's filters match, or one
 * student's receipts — one per page or two per A4 page, as a print page or a PDF. Voided receipts are
 * left out and counted; at most 300 per print; `fees.view` is all it takes.
 */
class BulkReceiptPrintTest extends TestCase
{
    use FeesFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    /** @return list<FeePayment> */
    private function payments(int $n = 3, string $method = 'Cash'): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++) {
            $out[] = $this->pay($this->assignment(1000, $this->student('Payer'.$i.'x')), 100 + $i, ['method' => $method]);
        }

        return $out;
    }

    private function printTicked(array $payments, array $extra = [])
    {
        return $this->post(route('fees.payments.receipts.print'), ['ids' => array_map(fn ($p) => $p->id, $payments)] + $extra);
    }

    public function test_ticked_receipts_print_one_receipt_each_with_the_school_name_and_the_stored_amounts(): void
    {
        $payments = $this->payments(3);

        $res = $this->printTicked($payments)->assertOk();

        $res->assertSee(__('p3.receipts_count', ['n' => 3]), false);
        foreach ($payments as $p) {
            $res->assertSee($p->receipt_no);
            $res->assertSee(number_format($p->amount + $p->fine, 2));   // the same figure the single receipt prints
        }
        $res->assertSee(\App\Support\School::name());
        $this->assertSame(3, substr_count($res->getContent(), 'class="card receipt-card"'));
        // one per page: three .page blocks, only the last marked is-last
        $this->assertSame(3, substr_count($res->getContent(), 'class="page '));
        $this->assertSame(1, substr_count($res->getContent(), 'class="page is-last'));
        $this->assertStringNotContainsString('class="slot', $res->getContent());
    }

    public function test_two_per_a4_page_pairs_the_receipts_up(): void
    {
        $payments = $this->payments(3);

        $res = $this->printTicked($payments, ['layout' => '2'])->assertOk();

        $this->assertSame(3, substr_count($res->getContent(), 'class="card receipt-card"'));
        $this->assertSame(2, substr_count($res->getContent(), 'class="page '));   // 3 receipts = a full sheet + a half sheet
        $this->assertSame(3, substr_count($res->getContent(), 'class="slot'));
        $res->assertSee('layout-2', false);
    }

    public function test_the_bulk_receipt_is_the_same_markup_as_the_single_receipt_page(): void
    {
        [$p] = $this->payments(1);

        $single = $this->get(route('fees.payments.receipt', $p))->assertOk();
        $bulk = $this->printTicked([$p])->assertOk();

        // The body of the receipt is one partial: every printed cell of the single page is in the bulk page too.
        foreach (['a4.receipt_no', 'ui.name', 'a4.fee', 'ui.amount', 'a4.fine', 'a4.discount', 'ui.total', 'a4.pay_method', 'ui.transaction_reference', 'a4.received_by', 'ui.date', 'ui.recorded_at'] as $key) {
            $single->assertSee('<th>'.__($key).'</th>', false);
            $bulk->assertSee('<th>'.__($key).'</th>', false);
        }
        $bulk->assertSee($p->receipt_no)->assertSee('Payer1x');
    }

    public function test_the_single_receipt_page_still_renders_its_content_and_actions(): void
    {
        [$p] = $this->payments(1);

        $this->get(route('fees.payments.receipt', $p))->assertOk()
            ->assertSee($p->receipt_no)
            ->assertSee(\App\Support\School::name())
            ->assertSee(number_format($p->amount + $p->fine, 2))
            ->assertSee('class="card receipt-card"', false)
            ->assertSee('.receipt-card th{color:', false)             // the shared style partial is still on the page
            ->assertSee(__('a4.void_payment_hint'))                   // the void card (super-admin)
            ->assertSee(__('a4.print'));

        // and the template preview still works through the same partials
        $this->post(route('fees.receiptTemplate.preview'), ['accent_color' => '#123456', 'font_family' => 'serif'])
            ->assertOk()->assertSee('#123456', false)->assertSee('class="card receipt-card"', false);
    }

    public function test_voided_receipts_are_left_out_and_counted(): void
    {
        [$a, $b, $c] = $this->payments(3);
        $b->delete();   // voided

        $res = $this->printTicked([$a, $b, $c])->assertOk();

        $res->assertSee($a->receipt_no)->assertSee($c->receipt_no)->assertDontSee($b->receipt_no);
        $this->assertSame(2, substr_count($res->getContent(), 'class="card receipt-card"'));
        $res->assertSee(__('p3.voided_skipped', ['n' => 1]));
    }

    public function test_a_selection_of_only_voided_receipts_says_there_is_nothing_to_print(): void
    {
        [$a] = $this->payments(1);
        $a->delete();

        $this->printTicked([$a])->assertOk()
            ->assertSee(__('p3.no_receipts'))
            ->assertSee(__('p3.voided_skipped', ['n' => 1]))
            ->assertDontSee('class="card receipt-card"', false);
    }

    public function test_filtered_scope_prints_exactly_what_the_list_filters_match(): void
    {
        $cash = $this->payments(2, 'Cash');
        $bank = $this->payments(2, 'Bank');
        $cash[0]->delete();   // voided: never printed, counted

        $res = $this->get(route('fees.payments.receipts.print', ['scope' => 'filtered', 'method' => 'Cash']))->assertOk();

        $res->assertSee($cash[1]->receipt_no)->assertDontSee($cash[0]->receipt_no)
            ->assertDontSee($bank[0]->receipt_no)->assertDontSee($bank[1]->receipt_no);
        $this->assertSame(1, substr_count($res->getContent(), 'class="card receipt-card"'));
        $res->assertSee(__('p3.voided_skipped', ['n' => 1]));

        // the list shows the very same live receipts under the same filter
        $this->get(route('fees.payments.index', ['method' => 'Cash']))->assertOk()->assertSee($cash[1]->receipt_no)->assertDontSee($bank[0]->receipt_no);

        // search + dates are honoured too
        $this->get(route('fees.payments.receipts.print', ['scope' => 'filtered', 'q' => $bank[1]->receipt_no]))->assertOk()
            ->assertSee($bank[1]->receipt_no)->assertDontSee($bank[0]->receipt_no);
        $this->get(route('fees.payments.receipts.print', ['scope' => 'filtered', 'from' => now()->addDay()->toDateString()]))->assertOk()
            ->assertSee(__('p3.no_receipts'));
    }

    public function test_filtered_scope_is_capped_at_300_and_says_so(): void
    {
        [$seed] = $this->payments(1);
        $rows = [];
        for ($i = 1; $i <= 305; $i++) {
            $rows[] = [
                'fee_assignment_id' => $seed->fee_assignment_id, 'receipt_no' => sprintf('BULK-%04d', $i), 'amount' => 1, 'fine' => 0,
                'discount' => 0, 'refunded_amount' => 0, 'paid_on' => date('Y-m-d'), 'method' => 'Cash',
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        FeePayment::insert($rows);   // 306 live receipts in total

        $this->assertSame(300, FeeReceiptPrintController::CAP);

        $res = $this->get(route('fees.payments.receipts.print', ['scope' => 'filtered']))->assertOk();

        $this->assertSame(300, substr_count($res->getContent(), 'class="card receipt-card"'));
        $res->assertSee(__('p3.capped_note', ['cap' => 300, 'total' => 306]));
        $res->assertSee(__('p3.receipts_count', ['n' => 300]));

        // The list's own "print all matching" button advertises the cap.
        $this->get(route('fees.payments.index'))->assertOk()->assertSee(__('p3.print_cap_hint', ['cap' => 300]));
    }

    public function test_ticking_more_than_300_receipts_is_refused(): void
    {
        $this->post(route('fees.payments.receipts.print'), ['ids' => range(1, 301)])->assertSessionHasErrors('ids');
    }

    public function test_a_student_s_receipts_print_from_the_collection_page(): void
    {
        $student = $this->student('Ledger');
        $first = $this->pay($this->assignment(1000, $student), 100);
        $second = $this->pay($this->assignment(500, $student), 50);
        [$other] = $this->payments(1);

        $this->get(route('fees.collect.index', ['student_id' => $student->id]))->assertOk()
            ->assertSee(e(route('fees.payments.receipts.print', ['scope' => 'student', 'student_id' => $student->id])), false)
            ->assertSee(__('p3.student_receipts'));

        $res = $this->get(route('fees.payments.receipts.print', ['scope' => 'student', 'student_id' => $student->id]))->assertOk();
        $res->assertSee($first->receipt_no)->assertSee($second->receipt_no)->assertDontSee($other->receipt_no);
        $this->assertSame(2, substr_count($res->getContent(), 'class="card receipt-card"'));
    }

    public function test_pdf_is_a_real_pdf_for_ticked_and_filtered_selections(): void
    {
        $payments = $this->payments(2);

        $tick = $this->printTicked($payments, ['format' => 'pdf'])->assertOk();
        $this->assertStringContainsString('application/pdf', $tick->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $tick->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $tick->getContent());
        // one receipt per page: 2 receipts = 2 pages (a stray @page size once made mPDF emit hundreds of blank pages)
        $this->assertSame(1, preg_match('#/Count (\d+)#', $tick->getContent(), $pages));
        $this->assertSame(2, (int) $pages[1]);

        $two = $this->printTicked($payments, ['format' => 'pdf', 'layout' => '2']);
        $this->assertSame(1, preg_match('#/Count (\d+)#', $two->getContent(), $pages));
        $this->assertSame(1, (int) $pages[1]);   // two per A4 page: both on one sheet

        $filtered =$this->get(route('fees.payments.receipts.print', ['scope' => 'filtered', 'layout' => '2', 'format' => 'pdf']))->assertOk();
        $this->assertStringContainsString('application/pdf', $filtered->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $filtered->getContent());
    }

    public function test_the_print_page_carries_print_and_download_pdf_and_resubmits_the_same_selection(): void
    {
        $payments = $this->payments(2);

        $res = $this->printTicked($payments)->assertOk();
        $res->assertSee(__('p3.download_pdf'))->assertSee(__('p3.print'))->assertSee(__('p3.layout_2'));
        $res->assertSee('name="format" value="pdf"', false);
        $res->assertSee('name="ids[]" value="'.$payments[0]->id.'"', false);   // the tick list travels with the form, not in the URL
        $res->assertSee('method="POST"', false);

        $this->get(route('fees.payments.receipts.print', ['scope' => 'filtered', 'method' => 'Cash']))->assertOk()
            ->assertSee('method="GET"', false)->assertSee('name="method" value="Cash"', false);
    }

    public function test_the_receipts_list_offers_ticking_and_print_all_but_still_no_delete_selected(): void
    {
        $payments = $this->payments(1);

        $this->get(route('fees.payments.index'))->assertOk()
            ->assertSee('name="ids[]"', false)                                  // row checkboxes
            ->assertSee('action="'.route('fees.payments.receipts.print').'"', false)
            ->assertSee(__('p3.print_receipts'))
            ->assertSee(__('p3.print_all_matching', ['n' => 1]))
            ->assertDontSee('value="delete"', false);                           // receipts are voided one at a time, with a reason

        // Trash tab: nothing to print there.
        $payments[0]->delete();
        $this->get(route('fees.payments.index', ['trashed' => 1]))->assertOk()
            ->assertDontSee('name="ids[]"', false)->assertDontSee(__('p3.print_all_matching', ['n' => 1]));
    }

    public function test_it_needs_fees_view(): void
    {
        $payments = $this->payments(1);
        $nobody = User::create(['name' => 'Nobody', 'username' => 'nobody-p3', 'password' => bcrypt('x'), 'is_active' => true]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($nobody);

        $this->printTicked($payments)->assertForbidden();
        $this->get(route('fees.payments.receipts.print', ['scope' => 'filtered']))->assertForbidden();
        $this->get(route('fees.payments.receipts.print', ['scope' => 'student', 'student_id' => 1, 'format' => 'pdf']))->assertForbidden();

        // fees.view alone is enough (no collect / void needed to print a receipt)
        $viewer = User::create(['name' => 'Viewer', 'username' => 'viewer-p3', 'password' => bcrypt('x'), 'is_active' => true]);
        $viewer->givePermissionTo('fees.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($viewer);

        $this->printTicked($payments)->assertOk()->assertSee($payments[0]->receipt_no);
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        auth()->logout();
        $this->get(route('fees.payments.receipts.print'))->assertRedirect();
    }

    public function test_many_receipts_are_loaded_without_a_query_per_receipt(): void
    {
        $payments = $this->payments(12);

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        $this->printTicked($payments)->assertOk();
        $queries = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        // 12 receipts: the queries are the same as for 2 (eager loaded), well under one per receipt.
        $this->assertLessThan(40, $queries, "Too many queries ($queries) for 12 receipts");
    }

    public function test_assignment_scope_is_kept(): void
    {
        // A receipt whose fee was unassigned (assignment gone) is not printable, like on the list.
        [$p] = $this->payments(1);
        \Illuminate\Support\Facades\DB::table('fee_assignments')->where('id', $p->fee_assignment_id)->update(['deleted_at' => now()]);

        $this->printTicked([$p])->assertOk()->assertSee(__('p3.no_receipts'));
    }
}
