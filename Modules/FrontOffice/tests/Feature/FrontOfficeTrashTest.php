<?php

namespace Modules\FrontOffice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\FrontOffice\Models\AdmissionEnquiry;
use Modules\FrontOffice\Models\Complaint;
use Modules\FrontOffice\Models\ComplaintType;
use Modules\FrontOffice\Models\PhoneCallLog;
use Modules\FrontOffice\Models\PostalRecord;
use Modules\FrontOffice\Models\Visitor;
use Modules\FrontOffice\Tests\Concerns\AssertsTrashContract;
use Tests\TestCase;

/** Soft delete + Active|Trash tabs + restore + force delete + bulk, for every Front Office list; plus QA FO-1. */
class FrontOfficeTrashTest extends TestCase
{
    use AssertsTrashContract, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCore();
        $this->actingAsRole('super-admin');
    }

    private function enquiry(string $name): AdmissionEnquiry
    {
        return AdmissionEnquiry::create(['name' => $name, 'enquiry_date' => date('Y-m-d'), 'status' => 'active']);
    }

    private function visitor(string $name): Visitor
    {
        return Visitor::create(['name' => $name, 'visit_date' => date('Y-m-d')]);
    }

    private function postal(string $title, string $type = 'dispatch'): PostalRecord
    {
        return PostalRecord::create(['type' => $type, 'title' => $title, 'postal_date' => date('Y-m-d')]);
    }

    private function complaintType(string $name): ComplaintType
    {
        return ComplaintType::create(['name' => $name, 'is_active' => true]);
    }

    private function complaint(string $name, ?ComplaintType $type = null): Complaint
    {
        return Complaint::create(['complainant_name' => $name, 'complaint_date' => date('Y-m-d'), 'status' => 'open', 'complaint_type_id' => $type?->id]);
    }

    private function callLog(string $name): PhoneCallLog
    {
        return PhoneCallLog::create(['name' => $name, 'phone' => '01712345678', 'call_type' => 'incoming', 'call_date' => date('Y-m-d')]);
    }

    public function test_enquiries_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->enquiry($n), 'frontoffice.enquiries', 'enquiries');
    }

    public function test_visitors_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->visitor($n), 'frontoffice.visitors', 'visitors');
    }

    public function test_postal_records_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->postal($n), 'frontoffice.postal', 'records');
    }

    public function test_complaint_types_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->complaintType($n), 'frontoffice.complaintTypes', 'types');
    }

    public function test_complaints_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->complaint($n), 'frontoffice.complaints', 'complaints');
    }

    public function test_call_logs_follow_the_trash_contract(): void
    {
        $this->assertTrashLifecycle(fn ($n) => $this->callLog($n), 'frontoffice.callLogs', 'logs');
    }

    public function test_the_lists_are_paginated_and_numbered(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->visitor($n), 'frontoffice.visitors', 'visitors');
    }

    public function test_the_other_lists_are_paginated_and_numbered_too(): void
    {
        $this->assertNumberedPagination(fn ($n) => $this->callLog($n), 'frontoffice.callLogs', 'logs');
    }

    public function test_deleting_without_permission_is_forbidden(): void
    {
        $this->assertDeleteNeedsPermission(fn ($n) => $this->visitor($n), 'frontoffice.visitors');
    }

    public function test_a_receptionist_can_edit_but_not_delete(): void
    {
        $visitor = $this->visitor('Guest');
        $this->actingAsRole('receptionist');

        $this->get(route('frontoffice.visitors.edit', $visitor))->assertOk();
        $this->delete(route('frontoffice.visitors.destroy', $visitor))->assertForbidden();
    }

    public function test_a_complaint_type_in_use_cannot_be_deleted_forever(): void
    {
        $type = $this->complaintType('Fees');
        $this->complaint('Rina', $type);
        $type->delete();

        $this->delete(route('frontoffice.complaintTypes.force', $type->id))->assertSessionHas('error');
        $this->assertNotNull(ComplaintType::withTrashed()->find($type->id));
    }

    public function test_deleting_a_postal_record_forever_removes_its_file(): void
    {
        Storage::fake('local'); // attachments live on the private disk (D-1)
        Storage::fake('public');
        $this->post('/front-office/postal', [
            'type' => 'receive', 'title' => 'Board letter', 'postal_date' => date('Y-m-d'),
            'attachment' => UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $record = PostalRecord::firstOrFail();
        Storage::disk('local')->assertExists($record->attachment_path);

        $record->delete();
        $this->delete(route('frontoffice.postal.force', $record->id))->assertSessionHas('status');

        Storage::disk('local')->assertMissing($record->attachment_path);
        Storage::disk('public')->assertMissing($record->attachment_path);
    }

    public function test_the_postal_list_filters_by_type(): void
    {
        $this->postal('Outgoing circular', 'dispatch');
        $this->postal('Incoming notice', 'receive');

        $this->get(route('frontoffice.postal.index', ['type' => 'receive']))->assertOk()
            ->assertSee('Incoming notice')->assertDontSee('Outgoing circular');
        $this->get(route('frontoffice.postal.index'))->assertSee('Incoming notice')->assertSee('Outgoing circular');
        $this->get('/front-office/postal?type[]=x')->assertOk();
    }

    public function test_a_visitor_can_still_be_checked_out_and_an_enquiry_gets_follow_ups(): void
    {
        $visitor = $this->visitor('Guest');
        $this->post(route('frontoffice.visitors.checkout', $visitor))->assertRedirect();
        $this->assertTrue($visitor->fresh()->isCheckedOut());

        $enquiry = $this->enquiry('Parent');
        $this->post(route('frontoffice.enquiries.followups.add', $enquiry), [
            'follow_up_date' => date('Y-m-d'), 'next_follow_up_date' => date('Y-m-d', strtotime('+7 days')), 'response' => 'Will visit',
        ])->assertSessionHasNoErrors();
        $this->get(route('frontoffice.enquiries.show', $enquiry))->assertOk()->assertSee('Will visit');
    }

    // ---- QA FO-1: call duration is a number of minutes, not free text

    public function test_a_call_duration_must_be_a_number_of_minutes(): void
    {
        $call = ['name' => 'C', 'phone' => '01712345678', 'call_type' => 'incoming', 'call_date' => date('Y-m-d')];

        foreach (['abc', '5 min', '-3', '1441', '99999999999', '1.5'] as $bad) {
            $this->post('/front-office/call-logs', $call + ['call_duration' => $bad])->assertSessionHasErrors('call_duration');
        }
        $this->assertSame(0, PhoneCallLog::count());

        $this->post('/front-office/call-logs', $call + ['call_duration' => '12'])->assertSessionHasNoErrors();
        $this->post('/front-office/call-logs', $call + ['call_duration' => '0'])->assertSessionHasNoErrors();
        $this->post('/front-office/call-logs', $call + ['call_duration' => ''])->assertSessionHasNoErrors();
        $this->assertSame(3, PhoneCallLog::count());
    }

    public function test_an_old_free_text_duration_still_shows_and_can_be_corrected(): void
    {
        $legacy = $this->callLog('Old entry');
        $legacy->forceFill(['call_duration' => '5 min'])->save();
        $fresh = $this->callLog('New entry');
        $fresh->forceFill(['call_duration' => '12'])->save();

        $this->get(route('frontoffice.callLogs.index'))->assertOk()->assertSee('5 min')->assertSee('12 min');
        $this->get(route('frontoffice.callLogs.edit', $legacy))->assertOk();
        $this->get(route('frontoffice.callLogs.show', $fresh))->assertOk()->assertSee('12 min');
    }
}
