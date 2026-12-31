<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class UserController extends Controller
{
    /**
     * 1st admin = shobcheye chhoto id er user. Take keu delete korte pare na,
     * ar onno keu edit o korte pare na (se nijei sudhu nijer info change korte pare).
     */
    private function firstAdminId(): int
    {
        return (int) User::min('id');
    }

    public function index(Request $request)
    {
        $firstId = $this->firstAdminId();
        $meId    = (int) $request->user()->id;

        $f = [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 80),
            'role'   => in_array($request->query('role'), ['admin', 'manager'], true) ? $request->query('role') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';

        $users = User::orderBy('id')
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)))
            ->when($f['role'], fn ($q, $v) => $q->where('role', $v))
            ->paginate(15, ['id', 'name', 'email', 'avatar', 'role', 'created_at'])->withQueryString()
            ->through(function ($u) use ($firstId, $meId) {
                $isFirst = (int) $u->id === $firstId;
                $isMe    = (int) $u->id === $meId;

                return [
                    'id'         => $u->id,
                    'name'       => $u->name,
                    'email'      => $u->email,
                    'role'       => $u->role === 'manager' ? 'manager' : 'admin',
                    'avatar'     => $u->avatar ? '/storage/' . $u->avatar : null,
                    'created_at' => optional($u->created_at)->toDateString(),
                    'is_first'   => $isFirst,
                    'is_me'      => $isMe,
                    'can_edit'   => ! $isFirst || $isMe,
                    'can_delete' => ! $isFirst && ! $isMe,
                ];
            });

        return Inertia::render('Admin/User/Index', [
            'users'   => $users,
            'filters' => $f,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->mixedCase()->numbers()],
            'role'     => ['required', Rule::in(['admin', 'manager'])],
        ]);

        $max = \App\Support\Tenancy::limit('max_users');
        if ($max !== null && User::count() >= $max) {
            return back()->withErrors(['name' => "Your plan allows {$max} users. Upgrade the plan to add more."]);
        }

        $user = new User();
        $user->forceFill([
            'name'              => $data['name'],
            'email'             => $data['email'],
            'password'          => Hash::make($data['password']),
            'role'              => $data['role'],
            'email_verified_at' => now(), // dashboard route e 'verified' middleware ache
        ])->save();

        return back()->with('success', 'User created.');
    }

    public function update(Request $request, User $user)
    {
        if ((int) $user->id === $this->firstAdminId() && (int) $request->user()->id !== (int) $user->id) {
            return back()->withErrors(['user' => 'The first admin can only be edited by themselves.']);
        }

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'confirmed', Password::min(10)->mixedCase()->numbers()],
            'role'     => ['required', Rule::in(['admin', 'manager'])],
        ]);

        // First admin er role kokhono bodlano jabe na; nijer role nijei bodlate parbe na.
        if ((int) $user->id !== $this->firstAdminId() && (int) $user->id !== (int) $request->user()->id) {
            $user->role = $data['role'];
        }

        $user->name  = $data['name'];
        $user->email = $data['email'];

        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        return back()->with('success', 'User updated.');
    }

    public function destroy(Request $request, User $user)
    {
        if ((int) $user->id === $this->firstAdminId()) {
            return back()->withErrors(['user' => 'The first admin can never be deleted.']);
        }

        if ((int) $user->id === (int) $request->user()->id) {
            return back()->withErrors(['user' => 'You cannot delete your own account.']);
        }

        $user->delete();

        return back()->with('success', 'User deleted.');
    }
}