<?php

namespace Modules\FrontOffice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FrontOffice\Models\AdmissionEnquiry;
use Modules\FrontOffice\Models\Complaint;
use Modules\FrontOffice\Models\ComplaintType;
use Modules\FrontOffice\Models\PhoneCallLog;
use Modules\FrontOffice\Models\PostalRecord;
use Modules\FrontOffice\Models\Visitor;
use Tests\TestCase;

/** Every index / create / show / edit page renders for a super-admin (Blade errors are otherwise invisible). */
class FrontOfficeSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_front_office_page_renders(): void
    {
        $this->seedCore();
        $this->actingAsRole('super-admin');

        $today = date('Y-m-d');
        $enquiry = AdmissionEnquiry::create(['name' => 'Parent One', 'phone' => '01712345678', 'email' => 'p@example.com', 'enquiry_date' => $today, 'status' => 'active']);
        $visitor = Visitor::create(['name' => 'Guest One', 'visit_date' => $today, 'in_time' => '09:30']);
        $postal = PostalRecord::create(['type' => 'receive', 'title' => 'Board letter', 'postal_date' => $today]);
        $type = ComplaintType::create(['name' => 'Fees', 'is_active' => true]);
        $complaint = Complaint::create(['complainant_name' => 'Rina', 'complaint_date' => $today, 'status' => 'open', 'complaint_type_id' => $type->id]);
        $call = PhoneCallLog::create(['name' => 'Caller One', 'phone' => '01712345678', 'call_type' => 'outgoing', 'call_date' => $today, 'call_duration' => '7']);

        $pages = [
            route('frontoffice.enquiries.index'), route('frontoffice.enquiries.index', ['trashed' => 1]), route('frontoffice.enquiries.create'),
            route('frontoffice.enquiries.show', $enquiry), route('frontoffice.enquiries.edit', $enquiry),
            route('frontoffice.visitors.index'), route('frontoffice.visitors.index', ['trashed' => 1]), route('frontoffice.visitors.create'),
            route('frontoffice.visitors.show', $visitor), route('frontoffice.visitors.edit', $visitor),
            route('frontoffice.postal.index'), route('frontoffice.postal.index', ['type' => 'receive']), route('frontoffice.postal.index', ['trashed' => 1]),
            route('frontoffice.postal.create'), route('frontoffice.postal.show', $postal), route('frontoffice.postal.edit', $postal),
            route('frontoffice.complaintTypes.index'), route('frontoffice.complaintTypes.index', ['trashed' => 1]), route('frontoffice.complaintTypes.create'),
            route('frontoffice.complaintTypes.show', $type), route('frontoffice.complaintTypes.edit', $type),
            route('frontoffice.complaints.index'), route('frontoffice.complaints.index', ['trashed' => 1]), route('frontoffice.complaints.create'),
            route('frontoffice.complaints.show', $complaint), route('frontoffice.complaints.edit', $complaint),
            route('frontoffice.callLogs.index'), route('frontoffice.callLogs.index', ['trashed' => 1]), route('frontoffice.callLogs.create'),
            route('frontoffice.callLogs.show', $call), route('frontoffice.callLogs.edit', $call),
        ];

        foreach ($pages as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(route('frontoffice.complaintTypes.show', $type))->assertSee('Rina');
        $this->get(route('frontoffice.callLogs.index'))->assertSee('7 min');
    }
}
