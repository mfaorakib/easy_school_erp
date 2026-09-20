<?php

namespace Modules\Alumni\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Alumni\Models\Alumnus;

class AlumniController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:alumni.view', only: ['index', 'show']),
            new Middleware('permission:alumni.create', only: ['create', 'store']),
            new Middleware('permission:alumni.edit', only: ['edit', 'update']),
            new Middleware('permission:alumni.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request)
    {
        $search = $request->input('search');
        $passingYear = $request->input('passing_year');

        $alumni = Alumnus::query()
            ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->when($passingYear, fn ($q) => $q->where('passing_year', $passingYear))
            ->orderByDesc('passing_year')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return view('alumni::alumni.index', [
            'alumni'       => $alumni,
            'search'       => $search,
            'passingYear'  => $passingYear,
            'passingYears' => Alumnus::query()->distinct()->orderByDesc('passing_year')->pluck('passing_year'),
        ]);
    }

    public function create()
    {
        return view('alumni::alumni.form', ['alumnus' => new Alumnus]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = auth()->id();

        $alumnus = Alumnus::create($data);

        return redirect()->route('alumni.show', $alumnus)->with('status', 'Alumnus registered.');
    }

    public function show(Alumnus $alumnus)
    {
        $alumnus->load(['student', 'creator']);

        return view('alumni::alumni.show', compact('alumnus'));
    }

    public function edit(Alumnus $alumnus)
    {
        return view('alumni::alumni.form', ['alumnus' => $alumnus->load('student')]);
    }

    public function update(Request $request, Alumnus $alumnus)
    {
        $alumnus->update($this->validated($request));

        return redirect()->route('alumni.show', $alumnus)->with('status', 'Alumnus updated.');
    }

    public function destroy(Alumnus $alumnus)
    {
        $alumnus->delete();

        return redirect()->route('alumni.index')->with('status', 'Alumnus deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'student_id'            => ['nullable', 'exists:students,id'],
            'name'                  => ['required', 'string', 'max:200'],
            'email'                 => ['nullable', 'email', 'max:200'],
            'phone'                 => ['nullable', 'string', 'max:30'],
            'address'               => ['nullable', 'string'],
            'passing_year'          => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'last_class'            => ['nullable', 'string', 'max:100'],
            'current_occupation'    => ['nullable', 'string', 'max:150'],
            'current_organization'  => ['nullable', 'string', 'max:150'],
            'facebook_url'          => ['nullable', 'url', 'max:255'],
            'linkedin_url'          => ['nullable', 'url', 'max:255'],
            'bio'                   => ['nullable', 'string'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
