<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Modules\FrontOffice\Models\Complaint;
use Modules\FrontOffice\Models\ComplaintType;
use Modules\HumanResource\Models\Staff;

class ComplaintController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index', 'show', 'attachment']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update']),
            new Middleware('permission:front_office.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Complaint::class;
    }

    protected function trashName(Model $model): string
    {
        return $model->complainant_name ?: '#'.$model->getKey();
    }

    public function index(Request $request)
    {
        $complaints = $this->scopeTrash(Complaint::query()->with(['type', 'assignee']), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['complainant_name', 'phone', 'source', 'description', 'type.name']))
            ->when(in_array($request->query('status'), ['open', 'in_progress', 'resolved'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->integer('complaint_type_id'), fn ($q, $id) => $q->where('complaint_type_id', $id))
            ->latest('complaint_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('frontoffice::complaints.index', [
            'complaints' => $complaints,
            'types' => ComplaintType::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(Complaint $complaint)
    {
        $complaint->load(['type', 'assignee']);

        return view('frontoffice::complaints.show', compact('complaint'));
    }

    /**
     * The only way to open a complaint's attachment (QA item D-1): it sits on the private
     * disk, so /storage/frontoffice/... is not reachable. Same rule as the detail page.
     */
    public function attachment(Complaint $complaint)
    {
        return PrivateFile::response($complaint->attachment_path, $complaint->attachmentName());
    }

    public function create()
    {
        return view('frontoffice::complaints.form', ['complaint' => new Complaint(['status' => 'open', 'complaint_date' => now()])] + $this->formData(null));
    }

    public function store(Request $request)
    {
        Complaint::create($this->validated($request));

        return redirect()->route('frontoffice.complaints.index')->with('status', __('a8.complaint_saved'));
    }

    public function edit(Complaint $complaint)
    {
        return view('frontoffice::complaints.form', compact('complaint') + $this->formData($complaint));
    }

    public function update(Request $request, Complaint $complaint)
    {
        $complaint->update($this->validated($request, $complaint));

        return redirect()->route('frontoffice.complaints.index')->with('status', __('a8.complaint_saved'));
    }

    public function destroy(Complaint $complaint)
    {
        $complaint->delete();

        return redirect()->route('frontoffice.complaints.index')->with('status', __('kit.trashed', ['name' => $this->trashName($complaint)]));
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($model->attachment_path) {
            PrivateFile::delete($model->attachment_path);
        }
    }

    private function formData(?Complaint $complaint): array
    {
        return [
            // A complaint keeps its own type selectable even if that type was since switched off.
            'types' => ComplaintType::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $complaint?->complaint_type_id))->orderBy('name')->pluck('name', 'id'),
            'staff' => Staff::where('is_active', true)->orderBy('full_name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->displayName()]),
        ];
    }

    private function validated(Request $request, ?Complaint $complaint = null): array
    {
        $request->validate([
            'complaint_type_id' => ['nullable', Rule::exists('complaint_types', 'id')->whereNull('deleted_at')],
            'complainant_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', new PhoneNumber],
            'source' => ['nullable', 'string', 'max:255'],
            // A record of something that already happened — a future date is a typo.
            'complaint_date' => ['required', 'date', 'after:1990-01-01', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:5000'],
            'action_taken' => ['nullable', 'string', 'max:5000'],
            'assigned_to' => ['nullable', 'exists:staff,id'],
            'status' => ['required', 'in:open,in_progress,resolved'],
            'attachment' => ['nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx'],
        ]);

        $data = $request->only(
            'complaint_type_id',
            'complainant_name',
            'phone',
            'source',
            'complaint_date',
            'description',
            'action_taken',
            'assigned_to',
            'status'
        );

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = PrivateFile::store($request->file('attachment'), 'frontoffice'); // private disk, streamed by the attachment route

            // The replaced file is no longer referenced by anything.
            if ($complaint?->attachment_path) {
                PrivateFile::delete($complaint->attachment_path);
            }
        }

        return $data;
    }
}
