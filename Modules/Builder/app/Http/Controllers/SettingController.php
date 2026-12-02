<?php

namespace Modules\Builder\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Builder\Models\SiteSetting;
use Modules\Builder\Services\BuilderService;

class SettingController extends Controller implements HasMiddleware
{
    /** The only columns this form may write. Nothing else in the request reaches the model. */
    private const FIELDS = [
        'site_name', 'tagline', 'primary_color', 'secondary_color', 'phone', 'email',
        'address', 'facebook', 'twitter', 'youtube', 'linkedin', 'footer_text',
    ];

    public static function middleware(): array
    {
        return [
            new Middleware('permission:builder.settings.manage'),
        ];
    }

    public function edit()
    {
        $settings = SiteSetting::current();

        return view('builder::settings.edit', compact('settings'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'site_name' => ['required', 'string', 'max:255'],
            'tagline' => ['nullable', 'string', 'max:255'],
            // These are printed into a <style> block, so only a real hex colour will do.
            'primary_color' => ['required', 'regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/'],
            'secondary_color' => ['required', 'regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/'],
            'phone' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'facebook' => ['nullable', 'url:http,https', 'max:255'],
            'twitter' => ['nullable', 'url:http,https', 'max:255'],
            'youtube' => ['nullable', 'url:http,https', 'max:255'],
            'linkedin' => ['nullable', 'url:http,https', 'max:255'],
            // The column is 255 characters; the form and the rule agree with it.
            'footer_text' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:4096'],
            'remove_logo' => ['nullable', 'boolean'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,jpg,jpeg,gif,webp', 'max:512'],
            'remove_favicon' => ['nullable', 'boolean'],
        ], [], [
            'primary_color' => 'primary colour',
            'secondary_color' => 'secondary colour',
            'facebook' => 'Facebook link',
            'twitter' => 'Twitter link',
            'youtube' => 'YouTube link',
            'linkedin' => 'LinkedIn link',
        ]);

        $settings = SiteSetting::current();

        $data = array_intersect_key($validated, array_flip(self::FIELDS));
        $oldLogo = $settings->logo_path;
        $oldFavicon = $settings->favicon_path;

        if ($request->hasFile('logo')) {
            $data['logo_path'] = BuilderService::storeMedia($request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            $data['logo_path'] = null;
        }

        // The favicon column arrives with a migration; don't touch it until it's there.
        $hasFavicon = $settings->getConnection()->getSchemaBuilder()->hasColumn($settings->getTable(), 'favicon_path');

        if ($hasFavicon) {
            if ($request->hasFile('favicon')) {
                $data['favicon_path'] = BuilderService::storeMedia($request->file('favicon'));
            } elseif ($request->boolean('remove_favicon')) {
                $data['favicon_path'] = null;
            }
        }

        $settings->update($data);

        if (array_key_exists('logo_path', $data) && $data['logo_path'] !== $oldLogo) {
            BuilderService::deleteMedia($oldLogo);
        }

        if ($hasFavicon && array_key_exists('favicon_path', $data) && $data['favicon_path'] !== $oldFavicon) {
            BuilderService::deleteMedia($oldFavicon);
        }

        return redirect()->route('builder.settings.edit')->with('status', __('a10.settings_saved'));
    }
}
