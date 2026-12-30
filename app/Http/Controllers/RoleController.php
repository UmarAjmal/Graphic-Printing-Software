<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class RoleController extends Controller
{
    public function index()
    {
        $roles = Role::withCount('permissions', 'users')->orderBy('name')->get();

        return Inertia::render('Roles/Index', [
            'roles' => $roles->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'description' => $role->description,
                'is_active' => $role->is_active,
                'is_system' => $role->isSystem(),
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->users_count,
            ]),
        ]);
    }

    public function create()
    {
        return Inertia::render('Roles/Form', $this->formProps());
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);

        $role = Role::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'description' => $validated['description'] ?? '',
            'is_active' => $validated['is_active'] ?? true,
            'is_system' => false,
        ]);

        $role->permissions()->sync($this->permissionIdsFromMatrix($validated['matrix'] ?? []));

        return redirect()->route('roles.index')
            ->with('message', 'Role created successfully.');
    }

    public function show(Role $role)
    {
        return redirect()->route('roles.edit', $role);
    }

    public function edit(Role $role)
    {
        return Inertia::render('Roles/Form', $this->formProps($role));
    }

    public function update(Request $request, Role $role)
    {
        $validated = $this->validated($request, $role);

        $payload = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? '',
            'is_active' => $validated['is_active'] ?? true,
        ];

        if (!$role->isSystem()) {
            $payload['slug'] = $validated['slug'];
        }

        if ($role->slug === config('rbac.super_admin_role', 'admin') && ($validated['is_active'] ?? true) === false) {
            return back()->with('error', 'The administrator role cannot be deactivated.');
        }

        $role->update($payload);
        $role->permissions()->sync($this->permissionIdsFromMatrix($validated['matrix'] ?? []));

        return redirect()->route('roles.index')
            ->with('message', 'Role updated successfully.');
    }

    public function updatePermissions(Request $request, Role $role)
    {
        return $this->update($request, $role);
    }

    public function destroy(Role $role)
    {
        if ($role->isSystem()) {
            return redirect()->route('roles.index')
                ->with('error', 'System roles cannot be deleted. Deactivate or edit their access instead.');
        }

        if ($role->users()->exists()) {
            return redirect()->route('roles.index')
                ->with('error', 'Reassign users before deleting this role.');
        }

        $role->delete();

        return redirect()->route('roles.index')
            ->with('message', 'Role deleted successfully.');
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        $slugRule = $role
            ? 'required|string|max:80|unique:roles,slug,'.$role->id
            : 'required|string|max:80|unique:roles,slug';

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => $slugRule,
            'description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
            'matrix' => 'array',
            'matrix.*' => 'array',
            'matrix.*.read' => 'boolean',
            'matrix.*.write' => 'boolean',
        ]);

        $data['slug'] = Str::slug($data['slug'] ?: $data['name']);

        return $data;
    }

    private function formProps(?Role $role = null): array
    {
        $modules = collect(config('rbac.modules', []))->map(function ($module) {
            return [
                'key' => $module['key'],
                'name' => $module['name'],
                'description' => $module['description'],
            ];
        })->values();

        $assigned = $role
            ? $role->permissions()->pluck('slug')->all()
            : [];

        $matrix = [];
        foreach ($modules as $module) {
            $key = $module['key'];
            $matrix[$key] = [
                'read' => in_array($key.'.read', $assigned, true) || in_array($key.'.write', $assigned, true),
                'write' => in_array($key.'.write', $assigned, true),
            ];
        }

        return [
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'description' => $role->description,
                'is_active' => $role->is_active,
                'is_system' => $role->isSystem(),
                'is_super' => $role->slug === config('rbac.super_admin_role', 'admin'),
            ] : null,
            'modules' => $modules,
            'matrix' => $matrix,
        ];
    }

    private function permissionIdsFromMatrix(array $matrix): array
    {
        $slugs = [];
        foreach ($matrix as $module => $flags) {
            if (!empty($flags['write'])) {
                $slugs[] = $module.'.write';
                $slugs[] = $module.'.read';
            } elseif (!empty($flags['read'])) {
                $slugs[] = $module.'.read';
            }
        }

        return Permission::query()->whereIn('slug', $slugs)->pluck('id')->all();
    }
}
