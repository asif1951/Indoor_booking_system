<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function edit()
    {
        return Inertia::render('Admin/Account/Password');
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
