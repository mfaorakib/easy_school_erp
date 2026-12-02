<?php

namespace Modules\Builder\Http\Controllers;

use App\Core\Concerns\ManagesTrash;
use App\Core\Support\TableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\Testimonial;
use Modules\Builder\Services\BuilderService;

class TestimonialController extends Controller implements HasMiddleware
{
    use ManagesTrash;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.settings.manage'),
        ];
    }

    protected function trashModel(): string
    {
        return Testimonial::class;
    }

    public function index(Request $request)
    {
        $testimonials = $this->scopeTrash(Testimonial::query(), $request)
            ->tap(fn ($q) => TableQuery::search($q, $request, ['name', 'designation', 'organization', 'quote']))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('position')
            ->orderBy('id')
            ->paginate(TableQuery::perPage($request))
            ->withQueryString();

        return view('builder::testimonials.index', compact('testimonials'));
    }

    public function show(Testimonial $testimonial)
    {
        return view('builder::testimonials.show', compact('testimonial'));
    }

    public function create()
    {
        return view('builder::testimonials.form', ['testimonial' => new Testimonial]);
    }

    public function edit(Testimonial $testimonial)
    {
        return view('builder::testimonials.form', compact('testimonial'));
    }

    public function store(Request $request)
    {
        Testimonial::create($this->data($request));

        return redirect()->route('builder.testimonials.index')->with('status', __('a10.testimonial_created'));
    }

    public function update(Request $request, Testimonial $testimonial)
    {
        $data = $this->data($request, $testimonial);
        $oldPhoto = $testimonial->photo_path;

        $testimonial->update($data);

        if (array_key_exists('photo_path', $data) && $data['photo_path'] !== $oldPhoto) {
            BuilderService::deleteMedia($oldPhoto);
        }

        return redirect()->route('builder.testimonials.index')->with('status', __('a10.testimonial_updated'));
    }

    public function destroy(Testimonial $testimonial)
    {
        $testimonial->delete();

        return redirect()->route('builder.testimonials.index')->with('status', __('kit.trashed', ['name' => $testimonial->name]));
    }

    /** The photo goes with the testimonial only when it is deleted for good. */
    protected function beforeForceDelete(Model $model): void
    {
        BuilderService::deleteMedia($model->photo_path);
    }

    private function data(Request $request, ?Testimonial $testimonial = null): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'designation' => ['nullable', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
            // The column is TEXT (65,535 bytes - fewer characters in Bengali). A
            // testimonial is a pull-quote, so a few thousand characters is generous.
            'quote' => ['required', 'string', 'max:2000'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'],
            'remove_photo' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data = $request->only('name', 'designation', 'organization', 'quote', 'rating');
        $data['position'] = (int) $request->input('position', 0);
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('photo')) {
            $data['photo_path'] = BuilderService::storeMedia($request->file('photo'));
        } elseif ($testimonial && $request->boolean('remove_photo')) {
            $data['photo_path'] = null;
        }

        return $data;
    }
}
