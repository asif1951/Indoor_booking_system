<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ImageStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class AccountController extends Controller
{
    public function edit()
    {
        return Inertia::render('Admin/Account/Index');
    }

    /** Nam + email. Email bodlate hole ager password dite hobe. */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'string'],
        ]);

        if (strtolower($data['email']) !== strtolower((string) $user->email)) {
            if (empty($data['current_password']) || ! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => 'To change your email, enter your current password correctly.',
                ]);
            }
            $user->email = $data['email'];
        }

        $user->name = $data['name'];
        $user->save();

        return back()->with('success', 'Profile updated.');
    }

    /** Joto boro chobi-i hok, 256x256 WebP (~30 KB) e compress hoye save hoy. */
    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:30720'],
        ]);

        @ini_set('memory_limit', '768M');
        @set_time_limit(60);

        try {
            $img = (new ImageManager(new Driver()))->read($request->file('avatar'))->cover(256, 256);
            $q = 82;
            $bin = (string) $img->toWebp(quality: $q);
            while (strlen($bin) > 40 * 1024 && $q > 40) {
                $q -= 10;
                $bin = (string) $img->toWebp(quality: $q);
            }
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['avatar' => 'This image could not be processed. Try a JPG or PNG.']);
        }

        $path = \App\Support\Tenancy::dir('avatars') . '/' . Str::random(24) . '.webp';
        Storage::disk('public')->put($path, $bin);

        $user = $request->user();
        ImageStore::delete($user->avatar);
        $user->avatar = $path;
        $user->save();

        return back()->with('success', 'Profile photo updated.');
    }

    public function removeAvatar(Request $request)
    {
        $user = $request->user();
        ImageStore::delete($user->avatar);
        $user->avatar = null;
        $user->save();

        return back()->with('success', 'Profile photo removed.');
    }

    /** Admin / Manager nijer password nijei bodlabe (ager password dite hobe). */
    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'string', 'confirmed', 'different:current_password', Password::min(10)->mixedCase()->numbers()],
        ]);

        $request->user()->forceFill(['password' => Hash::make($data['password'])])->save();

        return back()->with('success', 'Password changed successfully.');
    }
}
