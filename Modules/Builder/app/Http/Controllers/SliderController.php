<?php

namespace Modules\Builder\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\Slider;
use Modules\Builder\Rules\SafeLink;
use Modules\Builder\Services\BuilderService;

class SliderController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.settings.manage'),
        ];
    }

    public function index()
    {
        $sliders = Slider::orderBy('position')->orderBy('id')->get();

        return view('builder::sliders.index', compact('sliders'));
    }

    public function create()
    {
        return view('builder::sliders.form', ['slider' => new Slider]);
    }

    public function edit(Slider $slider)
    {
        return view('builder::sliders.form', compact('slider'));
    }

    public function store(Request $request)
    {
        Slider::create($this->data($request));

        return redirect()->route('builder.sliders.index')->with('status', 'Slider created.');
    }

    public function update(Request $request, Slider $slider)
    {
        $data = $this->data($request, $slider);
        $oldImage = $slider->image_path;

        $slider->update($data);

        // The old file is only worth keeping while something points at it.
        if (array_key_exists('image_path', $data) && $data['image_path'] !== $oldImage) {
            BuilderService::deleteMedia($oldImage);
        }

        return redirect()->route('builder.sliders.index')->with('status', 'Slider updated.');
    }

    public function destroy(Slider $slider)
    {
        // Soft-deleted: the row (and so its image) can still be restored.
        $slider->delete();

        return redirect()->route('builder.sliders.index')->with('status', 'Slider deleted.');
    }

    private function data(Request $request, ?Slider $slider = null): array
    {
        $validator = validator($request->all(), [
            'title' => ['nullable', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'link_url' => ['nullable', 'string', 'max:255', new SafeLink],
            'link_label' => ['nullable', 'string', 'max:120'],
            // Stored as an unsigned int; the cap keeps a typo from being a 500.
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], [], ['link_url' => 'link URL']);

        // A slide with no text and no picture renders as a blank coloured panel.
        $validator->after(function ($v) use ($request, $slider) {
            $hasImage = $request->hasFile('image')
                || ($slider?->image_path && ! $request->boolean('remove_image'));

            if (! $request->filled('title') && ! $request->filled('subtitle') && ! $hasImage) {
                $v->errors()->add('title', 'Give the slide a title, a subtitle or an image.');
            }
        });

        $validator->validate();

        $data = $request->only('title', 'subtitle', 'link_url', 'link_label');
        $data['position'] = (int) $request->input('position', 0);
        $data['is_active'] = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            $data['image_path'] = BuilderService::storeMedia($request->file('image'));
        } elseif ($slider && $request->boolean('remove_image')) {
            $data['image_path'] = null;
        }

        return $data;
    }
}
