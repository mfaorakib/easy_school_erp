<?php

namespace Modules\FrontOffice\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Modules\FrontOffice\Models\Visitor;
use Modules\FrontOffice\Services\FrontOfficeService;

class VisitorController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:front_office.view', only: ['index']),
            new Middleware('permission:front_office.create', only: ['create', 'store']),
            new Middleware('permission:front_office.edit', only: ['edit', 'update', 'checkout']),
            new Middleware('permission:front_office.delete', only: ['destroy']),
        ];
    }

    public function index()
    {
        $visitors = Visitor::latest('visit_date')->latest('id')->paginate(20);

        return view('frontoffice::visitors.index', compact('visitors'));
    }

    public function create()
    {
        return view('frontoffice::visitors.form', ['visitor' => new Visitor]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        Visitor::create($data);

        return redirect()->route('frontoffice.visitors.index')->with('status', 'Visitor logged.');
    }

    public function edit(Visitor $visitor)
    {
        return view('frontoffice::visitors.form', compact('visitor'));
    }

    public function update(Request $request, Visitor $visitor)
    {
        $visitor->update($this->validated($request));

        return redirect()->route('frontoffice.visitors.index')->with('status', 'Visitor updated.');
    }

    public function destroy(Visitor $visitor)
    {
        $visitor->delete();

        return redirect()->route('frontoffice.visitors.index')->with('status', 'Visitor deleted.');
    }

    public function checkout(Visitor $visitor, FrontOfficeService $frontOffice)
    {
        $frontOffice->checkOut($visitor);

        return redirect()->route('frontoffice.visitors.index')->with('status', 'Checked out.');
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
            'visit_date' => ['required', 'date', 'before_or_equal:today'],
            'in_time' => ['nullable'],
            'out_time' => ['nullable'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        // Leaving before arriving is a typo, and would give a negative stay.
        if (! empty($data['in_time']) && ! empty($data['out_time']) && strtotime($data['out_time']) < strtotime($data['in_time'])) {
            throw ValidationException::withMessages(['out_time' => 'The out time cannot be earlier than the in time.']);
        }

        if (empty($data['no_of_person'])) {
            $data['no_of_person'] = 1;
        }

        return $data;
    }
}
