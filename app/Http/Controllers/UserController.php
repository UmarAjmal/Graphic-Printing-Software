<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class UserController extends Controller
{
    public function index()
    {
        $users = User::query()
            ->leftJoin('roles', 'roles.slug', '=', 'users.role')
            ->select('users.id', 'users.name', 'users.email', 'users.role', 'users.created_at', 'roles.name as role_name')
            ->orderBy('users.created_at', 'desc')
            ->paginate(15)
            ->through(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_name' => $user->role_name ?: $user->role,
                'created_at' => $user->created_at,
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'can' => [
                'create' => auth()->user()->hasPermission('users.write'),
                'edit' => auth()->user()->hasPermission('users.write'),
                'delete' => auth()->user()->hasPermission('users.write'),
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('Users/Create', [
            'roles' => $this->roleOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'role' => ['required', 'string', Rule::exists('roles', 'slug')->where('is_active', true)],
        ]);

        $validated['password'] = Hash::make($validated['password']);
        $validated['email_verified_at'] = now();

        User::create($validated);

        return redirect()->route('users.index')
            ->with('message', 'User created successfully.');
    }

    public function edit(User $user)
    {
        return Inertia::render('Users/Edit', [
            'user' => $user->only('id', 'name', 'email', 'role'),
            'roles' => $this->roleOptions(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => 'nullable|string|min:8|confirmed',
            'role' => ['required', 'string', Rule::exists('roles', 'slug')->where('is_active', true)],
        ]);

        if ($user->id === auth()->id() && $validated['role'] !== $user->role && $user->isSuperAdmin()) {
            $otherAdmins = User::where('role', 'admin')->where('id', '!=', $user->id)->exists();
            if (!$otherAdmins) {
                return back()->with('error', 'Keep at least one administrator account.');
            }
        }

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        return redirect()->route('users.index')
            ->with('message', 'User updated successfully.');
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('users.index')
                ->with('error', 'You cannot delete your own account.');
        }

        if ($user->isSuperAdmin()) {
            $otherAdmins = User::where('role', 'admin')->where('id', '!=', $user->id)->exists();
            if (!$otherAdmins) {
                return redirect()->route('users.index')
                    ->with('error', 'Keep at least one administrator account.');
            }
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('message', 'User deleted successfully.');
    }

    private function roleOptions()
    {
        return Role::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description'])
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'description' => $role->description,
            ]);
    }
}
