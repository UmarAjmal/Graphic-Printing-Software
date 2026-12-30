<?php

namespace App\Services\Rbac;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RbacSynchronizer
{
    public function sync(): array
    {
        $created = 0;
        $updated = 0;

        foreach ($this->catalogPermissions() as $row) {
            $permission = Permission::firstOrNew(['slug' => $row['slug']]);
            $wasNew = !$permission->exists;
            $permission->fill($row);
            $permission->is_active = true;
            $permission->save();
            $wasNew ? $created++ : $updated++;
        }

        $this->migrateLegacyAssignments();
        $this->ensureSystemRoles();

        return compact('created', 'updated');
    }

    public function catalogPermissions(): array
    {
        $rows = [];
        foreach (config('rbac.modules', []) as $module) {
            foreach (config('rbac.actions', []) as $action => $actionLabel) {
                $rows[] = [
                    'name' => $module['name'].' '.ucfirst($action),
                    'slug' => $module['key'].'.'.$action,
                    'description' => $actionLabel.' — '.$module['description'],
                    'module' => $module['key'],
                    'action' => $action,
                    'sort_order' => ($module['sort'] ?? 0) + ($action === 'read' ? 0 : 1),
                ];
            }
        }

        return $rows;
    }

    public static function canonical(string $slug): string
    {
        return config('rbac.aliases', [])[$slug] ?? $slug;
    }

    private function migrateLegacyAssignments(): void
    {
        $aliases = config('rbac.aliases', []);
        if ($aliases === [] || !Schema::hasTable('role_permissions')) {
            return;
        }

        $slugToId = Permission::query()->pluck('id', 'slug');

        foreach ($aliases as $old => $canonical) {
            $oldId = $slugToId[$old] ?? null;
            $newId = $slugToId[$canonical] ?? null;
            if (!$oldId || !$newId || $oldId === $newId) {
                continue;
            }

            $roleIds = DB::table('role_permissions')->where('permission_id', $oldId)->pluck('role_id');
            foreach ($roleIds as $roleId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $newId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $userIds = DB::table('user_permissions')->where('permission_id', $oldId)->pluck('user_id');
            foreach ($userIds as $userId) {
                DB::table('user_permissions')->insertOrIgnore([
                    'user_id' => $userId,
                    'permission_id' => $newId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('role_permissions')->where('permission_id', $oldId)->delete();
            DB::table('user_permissions')->where('permission_id', $oldId)->delete();
        }
    }

    private function ensureSystemRoles(): void
    {
        $templates = config('rbac.role_templates', []);
        $hasIsSystem = Schema::hasColumn('roles', 'is_system');

        foreach ($templates as $slug => $template) {
            $payload = [
                'name' => $template['name'],
                'description' => $template['description'],
                'is_active' => true,
            ];
            if ($hasIsSystem) {
                $payload['is_system'] = true;
            }

            $role = Role::firstOrNew(['slug' => $slug]);
            $role->fill($payload);
            $role->save();

            $wanted = $template['permissions'] ?? [];
            if ($wanted === '*') {
                $ids = Permission::query()
                    ->whereIn('slug', collect($this->catalogPermissions())->pluck('slug'))
                    ->pluck('id')
                    ->all();
                $role->permissions()->syncWithoutDetaching($ids);
                continue;
            }

            $ids = Permission::query()->whereIn('slug', $wanted)->pluck('id')->all();
            $role->permissions()->sync($ids);
        }
    }
}
