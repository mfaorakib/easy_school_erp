<?php

namespace Modules\Access\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Core\Rules\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Access\Enums\Role;
use Modules\Access\Rules\StrongPassword;
use Modules\Access\Support\ActivityLogger;

class ProfileController extends Controller
{
    /**
     * Every logged-in user — any role, admin or guardian — lands here via the
     * same route; only the wrapping layout differs (mirrors LoginController's
     * role-based home redirect).
     */
    public function edit(Request $request)
    {
        $view = $request->user()->hasRole(Role::Parents->value) ? 'guardianportal::profile' : 'profile.edit';

        return view($view, ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            // Format first (QA PH-1: "abc" used to come back as "phone has already been taken"), then uniqueness.
            'phone' => ['nullable', 'bail', new PhoneNumber, Rule::unique('users', 'phone')->ignore($user->id)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ], [
            'email.unique' => __('a11.taken'),
            'phone.unique' => __('a11.taken'),
        ]);

        if ($request->hasFile('photo')) {
            if ($user->photo) {
                Storage::disk('public')->delete($user->photo);
            }
            $data['photo'] = $request->file('photo')->store('avatars', 'public');
        } elseif ($request->boolean('remove_photo')) {
            if ($user->photo) {
                Storage::disk('public')->delete($user->photo);
            }
            $data['photo'] = null;
        }
        unset($data['remove_photo']);

        $user->update($data);

        return back()->with('status', __('ui.profile_updated'));
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            // QA PW-1: not 12345678, not a common password, not the password it already is.
            'password' => ['required', 'confirmed', new StrongPassword($user)],
        ], ['password.confirmed' => __('a11.password_confirmed')]);

        $password = $request->string('password')->toString();
        $user->update(['password' => $password]);

        // QA PW-2: every OTHER session of this account is signed out (see AccessServiceProvider),
        // and this device's "remember me" cookie is re-issued so it keeps working.
        Auth::logoutOtherDevices($password);
        ActivityLogger::log('user.password_changed', 'Changed their own password.', $user);

        return back()->with('status', __('ui.password_updated'));
    }
}
