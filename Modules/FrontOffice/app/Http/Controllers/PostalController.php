<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\FrontOffice\Models\PostalRecord;

class PostalController extends Controller implements HasMiddleware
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
        return PostalRecord::class;
    }

    public function index(Request $request)
    {
        $type = $this->filterType($request);

        $records = $this->scopeTrash(PostalRecord::query(), $request)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->tap(fn ($q) => TableQuery::search($q, $request, ['title', 'party', 'reference_no', 'address']))
            ->when($this->date($request, 'from'), fn ($q, $d) => $q->whereDate('postal_date', '>=', $d))
            ->when($this->date($request, 'to'), fn ($q, $d) => $q->whereDate('postal_date', '<=', $d))
            ->latest('postal_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('frontoffice::postal.index', compact('records', 'type'));
    }

    public function show(PostalRecord $postal)
    {
        return view('frontoffice::postal.show', ['record' => $postal]);
    }

    public function create(Request $request)
    {
        $type = $this->filterType($request) ?? 'dispatch';

        return view('frontoffice::postal.form', ['record' => new PostalRecord(['type' => $type, 'postal_date' => now()])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        PostalRecord::create($data);

        return redirect()
            ->route('frontoffice.postal.index', ['type' => $data['type']])
            ->with('status', __('a8.postal_saved', ['type' => __('ui.'.$data['type'])]));
    }

    public function edit(PostalRecord $postal)
    {
        return view('frontoffice::postal.form', ['record' => $postal]);
    }

    public function update(Request $request, PostalRecord $postal)
    {
        $data = $this->validated($request, $postal);

        $postal->update($data);

        return redirect()
            ->route('frontoffice.postal.index', ['type' => $postal->type])
            ->with('status', __('a8.postal_saved', ['type' => __('ui.'.$postal->type)]));
    }

    /**
     * The only way to open a postal record's attachment (QA item D-1): it sits on the private
     * disk, so /storage/frontoffice/... is not reachable. Same rule as the detail page.
     */
    public function attachment(PostalRecord $postal)
    {
        return PrivateFile::response($postal->attachment_path, $postal->attachmentName());
    }

    public function destroy(PostalRecord $postal)
    {
        $type = $postal->type;

        $postal->delete();

        return redirect()
            ->route('frontoffice.postal.index', ['type' => $type])
            ->with('status', __('kit.trashed', ['name' => $postal->title]));
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($model->attachment_path) {
            PrivateFile::delete($model->attachment_path);
        }
    }

    private function filterType(Request $request): ?string
    {
        $type = $request->input('type');

        return is_string($type) && in_array($type, ['dispatch', 'receive'], true) ? $type : null;
    }

    private function validated(Request $request, ?PostalRecord $postal = null): array
    {
        $request->validate([
            'type' => ['required', 'in:dispatch,receive'],
            'title' => ['required', 'string', 'max:255'],
            'party' => ['nullable', 'string', 'max:255'],
            'reference_no' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            // A record of something that already happened — a future date is a typo.
            'postal_date' => ['required', 'date', 'after:1990-01-01', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:4096', 'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx'],
        ]);

        $data = $request->only('type', 'title', 'party', 'reference_no', 'address', 'postal_date', 'note');

        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = PrivateFile::store($request->file('attachment'), 'frontoffice'); // private disk, streamed by the attachment route

            // The replaced file is no longer referenced by anything.
            if ($postal?->attachment_path) {
                PrivateFile::delete($postal->attachment_path);
            }
        }

        return $data;
    }

    private function date(Request $request, string $key): ?string
    {
        $v = $request->query($key);
        $d = is_string($v) ? \DateTime::createFromFormat('!Y-m-d', $v) : false;

        return $d && $d->format('Y-m-d') === $v ? $v : null;
    }
}
