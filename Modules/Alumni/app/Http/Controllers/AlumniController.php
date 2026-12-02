<?php

namespace Modules\Alumni\Http\Controllers;

use App\Core\Rules\PhoneNumber;
use App\Core\Rules\UniqueScoped;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Modules\Alumni\Models\Alumnus;
use Modules\Foundation\Support\GuardsRestore;

class AlumniController extends Controller implements HasMiddleware
{
    use GuardsRestore;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:alumni.view', only: ['index', 'show']),
            new Middleware('permission:alumni.create', only: ['create', 'store']),
            new Middleware('permission:alumni.edit', only: ['edit', 'update']),
            new Middleware('permission:alumni.delete', only: ['destroy', 'restore', 'forceDestroy', 'bulk']),
        ];
    }

    protected function trashModel(): string
    {
        return Alumnus::class;
    }

    public function index(Request $request)
    {
        $passingYear = $request->input('passing_year');

        $alumni = $this->scopeTrash(Alumnus::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'email', 'phone', 'current_occupation']))
            ->when($passingYear, fn ($q) => $q->where('passing_year', (int) $passingYear))
            ->orderByDesc('passing_year')
            ->orderBy('name')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('alumni::alumni.index', [
            'alumni' => $alumni,
            'passingYears' => Alumnus::query()->distinct()->orderByDesc('passing_year')->pluck('passing_year', 'passing_year')->all(),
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
        $alumnus->update($this->validated($request, $alumnus));

        return redirect()->route('alumni.show', $alumnus)->with('status', 'Alumnus updated.');
    }

    public function destroy(Alumnus $alumnus)
    {
        $alumnus->delete();

        return redirect()->route('alumni.index')->with('status', __('kit.trashed', ['name' => $alumnus->name]));
    }

    protected function beforeForceDelete(Model $model): void
    {
        if ($model->photo) {
            Storage::disk('public')->delete($model->photo);
        }
    }

    /** Bringing an alumnus back must not create a second record with the same email. */
    protected function restoreConflict(Model $model): ?string
    {
        if (filled($model->email) && Alumnus::query()->where('email', $model->email)->whereKeyNot($model->id)->exists()) {
            return __('a1.alumni_restore_clash', ['email' => $model->email]);
        }

        return null;
    }

    /** `$alumnus` is the row being edited, so an unchanged email does not clash with itself. */
    private function validated(Request $request, ?Alumnus $alumnus = null): array
    {
        $data = $request->validate([
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
            'name' => ['required', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:200',
                new UniqueScoped(Alumnus::class, 'email', $alumnus?->id, __('a1.alumni_email_taken'))],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'address' => ['nullable', 'string', 'max:1000'],
            'passing_year' => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'last_class' => ['nullable', 'string', 'max:100'],
            'current_occupation' => ['nullable', 'string', 'max:150'],
            'current_organization' => ['nullable', 'string', 'max:150'],
            'facebook_url' => ['nullable', 'url', 'max:255'],
            'linkedin_url' => ['nullable', 'url', 'max:255'],
            'bio' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
