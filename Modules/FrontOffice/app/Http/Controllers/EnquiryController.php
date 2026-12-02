<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\AcademicCore\Models\SchoolClass;
use Modules\FrontOffice\Models\AdmissionEnquiry;
use Modules\FrontOffice\Services\FrontOfficeService;
use Modules\HumanResource\Models\Staff;

class EnquiryController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index', 'show']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update', 'addFollowup']),
            new Middleware('permission:front_office.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return AdmissionEnquiry::class;
    }

    public function index(Request $request)
    {
        $enquiries = $this->scopeTrash(AdmissionEnquiry::query()->with(['schoolClass', 'assignee']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'phone', 'email', 'source']))
            ->when(in_array($request->query('status'), ['active', 'won', 'lost'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->integer('class_id'), fn ($q, $id) => $q->where('class_id', $id))
            ->latest('enquiry_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('frontoffice::enquiries.index', [
            'enquiries' => $enquiries,
            'classes' => SchoolClass::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create()
    {
        return view('frontoffice::enquiries.form', [
            'enquiry' => new AdmissionEnquiry(['status' => 'active', 'enquiry_date' => now(), 'no_of_child' => 1]),
        ] + $this->dropdowns());
    }

    public function store(Request $request)
    {
        AdmissionEnquiry::create($this->validated($request));

        return redirect()->route('frontoffice.enquiries.index')->with('status', __('a8.enquiry_saved'));
    }

    public function show(AdmissionEnquiry $enquiry)
    {
        $enquiry->load(['schoolClass', 'assignee']);

        $followups = $enquiry->followups()->with('creator')->paginate(10, ['*'], 'followups_page')->withQueryString();

        return view('frontoffice::enquiries.show', compact('enquiry', 'followups'));
    }

    public function edit(AdmissionEnquiry $enquiry)
    {
        return view('frontoffice::enquiries.form', compact('enquiry') + $this->dropdowns());
    }

    public function update(Request $request, AdmissionEnquiry $enquiry)
    {
        $enquiry->update($this->validated($request));

        return redirect()->route('frontoffice.enquiries.index')->with('status', __('a8.enquiry_saved'));
    }

    public function destroy(AdmissionEnquiry $enquiry)
    {
        $enquiry->delete();

        return redirect()->route('frontoffice.enquiries.index')->with('status', __('kit.trashed', ['name' => $enquiry->name]));
    }

    public function addFollowup(Request $request, AdmissionEnquiry $enquiry, FrontOfficeService $frontOffice)
    {
        $request->validate([
            'follow_up_date' => ['required', 'date', 'after:1990-01-01', 'before:2100-01-01'],
            // The next follow-up cannot be before the one being logged now.
            'next_follow_up_date' => ['nullable', 'date', 'after_or_equal:follow_up_date', 'before:2100-01-01'],
            'response' => ['nullable', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $frontOffice->addFollowup($enquiry, $request->only('follow_up_date', 'next_follow_up_date', 'response', 'note'));

        return redirect()->route('frontoffice.enquiries.show', $enquiry)->with('status', __('a8.followup_added'));
    }

    private function dropdowns(): array
    {
        return [
            'classes' => SchoolClass::active()->orderBy('name')->pluck('name', 'id'),
            'staff' => Staff::where('is_active', true)->orderBy('full_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]),
        ];
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', new PhoneNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'class_id' => ['nullable', Rule::exists('classes', 'id')],
            'source' => ['nullable', 'string', 'max:255'],
            'no_of_child' => ['nullable', 'integer', 'min:1', 'max:50'],
            'enquiry_date' => ['required', 'date', 'after:1990-01-01', 'before_or_equal:today'],
            // A follow-up booked for a day before the enquiry came in is a typo.
            'next_follow_up_date' => ['nullable', 'date', 'after_or_equal:enquiry_date', 'before:2100-01-01'],
            'assigned_to' => ['nullable', 'exists:staff,id'],
            'status' => ['required', 'in:active,won,lost'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($data['no_of_child'])) {
            $data['no_of_child'] = 1;
        }

        return $data;
    }
}
