<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Rules\PhoneNumber;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\FrontOffice\Models\Visitor;
use Modules\FrontOffice\Services\FrontOfficeService;

class VisitorController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index', 'show']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update', 'checkout']),
            new Middleware('permission:front_office.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Visitor::class;
    }

    public function index(Request $request)
    {
        $visitors = $this->scopeTrash(Visitor::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'phone', 'purpose', 'to_meet', 'id_card']))
            ->when($request->query('presence') === 'in', fn ($q) => $q->whereNull('out_time'))
            ->when($request->query('presence') === 'out', fn ($q) => $q->whereNotNull('out_time'))
            ->when($this->date($request, 'from'), fn ($q, $d) => $q->whereDate('visit_date', '>=', $d))
            ->when($this->date($request, 'to'), fn ($q, $d) => $q->whereDate('visit_date', '<=', $d))
            ->latest('visit_date')->latest('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('frontoffice::visitors.index', compact('visitors'));
    }

    public function show(Visitor $visitor)
    {
        return view('frontoffice::visitors.show', compact('visitor'));
    }

    public function create()
    {
        return view('frontoffice::visitors.form', ['visitor' => new Visitor(['visit_date' => now(), 'no_of_person' => 1])]);
    }

    public function store(Request $request)
    {
        Visitor::create($this->validated($request));

        return redirect()->route('frontoffice.visitors.index')->with('status', __('a8.visitor_logged'));
    }

    public function edit(Visitor $visitor)
    {
        return view('frontoffice::visitors.form', compact('visitor'));
    }

    public function update(Request $request, Visitor $visitor)
    {
        $visitor->update($this->validated($request));

        return redirect()->route('frontoffice.visitors.index')->with('status', __('a8.visitor_updated'));
    }

    public function destroy(Visitor $visitor)
    {
        $visitor->delete();

        return redirect()->route('frontoffice.visitors.index')->with('status', __('kit.trashed', ['name' => $visitor->name]));
    }

    public function checkout(Visitor $visitor, FrontOfficeService $frontOffice)
    {
        $frontOffice->checkOut($visitor);

        return redirect()->route('frontoffice.visitors.index')->with('status', __('a8.checked_out'));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40', new PhoneNumber],
            'purpose' => ['nullable', 'string', 'max:255'],
            'to_meet' => ['nullable', 'string', 'max:255'],
            'id_card' => ['nullable', 'string', 'max:100'],
            'no_of_person' => ['nullable', 'integer', 'min:1', 'max:1000'],
            // A record of something that already happened — a future date is a typo.
            'visit_date' => ['required', 'date', 'after:1990-01-01', 'before_or_equal:today'],
            'in_time' => ['nullable', 'date_format:H:i'],
            'out_time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        // Leaving before arriving is a typo, and would give a negative stay.
        if (! empty($data['in_time']) && ! empty($data['out_time']) && strtotime($data['out_time']) < strtotime($data['in_time'])) {
            throw ValidationException::withMessages(['out_time' => __('a8.out_before_in')]);
        }

        if (empty($data['no_of_person'])) {
            $data['no_of_person'] = 1;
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
