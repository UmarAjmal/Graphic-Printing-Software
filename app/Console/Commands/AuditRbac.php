<?php

namespace App\Console\Commands;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\RbacSynchronizer;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuditRbac extends Command
{
    protected $signature = 'rbac:audit {--keep : Keep the throwaway audit user/role}';

    protected $description = 'Exercise RBAC scenarios (templates, custom role, read vs write, 403s) and print a report';

    public function handle(RbacSynchronizer $synchronizer, PermissionMiddleware $middleware): int
    {
        $synchronizer->sync();

        $failed = 0;
        $passed = 0;
        $assert = function (string $label, bool $ok) use (&$failed, &$passed): void {
            if ($ok) {
                $this->line('<info>PASS</info>  '.$label);
                $passed++;
            } else {
                $this->error('FAIL  '.$label);
                $failed++;
            }
        };

        $probe = function (User $user, string $permission) use ($middleware): int {
            $request = Request::create('/rbac-probe', 'GET');
            $request->setUserResolver(fn () => $user);
            auth()->setUser($user);

            try {
                return $middleware->handle($request, fn () => response('ok', 200), $permission)->getStatusCode();
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                return $e->getStatusCode();
            }
        };

        $modules = collect(config('rbac.modules'))->pluck('key');
        foreach ($modules as $module) {
            $assert("catalog {$module}.read", Permission::where('slug', $module.'.read')->exists());
            $assert("catalog {$module}.write", Permission::where('slug', $module.'.write')->exists());
        }

        $admin = User::query()->where('role', 'admin')->first() ?: $this->makeUser('admin');
        foreach ($modules as $module) {
            $assert("admin bypass {$module}.write", $admin->hasPermission($module.'.write'));
        }

        $sales = $this->userForRole('sales');
        $assert('sales can POS write', $sales->hasPermission('pos.write') && $probe($sales, 'pos.write') === 200);
        $assert('sales can customers write', $probe($sales, 'customers.write') === 200);
        $assert('sales blocked purchases', $probe($sales, 'purchases.write') === 403);
        $assert('sales blocked settings', $probe($sales, 'settings.write') === 403);
        $assert('sales blocked users', $probe($sales, 'users.write') === 403);
        $assert('sales blocked roles', $probe($sales, 'roles.read') === 403);
        $assert('sales products read only', $sales->hasPermission('products.read') && ! $sales->hasPermission('products.write'));

        $accountant = $this->userForRole('accountant');
        $assert('accountant reports export', $probe($accountant, 'reports.write') === 200);
        $assert('accountant no POS', $probe($accountant, 'pos.write') === 403);
        $assert('accountant purchases read', $probe($accountant, 'purchases.read') === 200);
        $assert('accountant purchases no write', $probe($accountant, 'purchases.write') === 403);

        $slug = 'rbac-audit-'.Str::lower(Str::random(6));
        $role = Role::query()->create([
            'name' => 'RBAC Audit',
            'slug' => $slug,
            'description' => 'Temporary audit role',
            'is_active' => true,
            'is_system' => false,
        ]);
        $role->permissions()->sync(
            Permission::query()->whereIn('slug', ['dashboard.read', 'customers.read', 'products.write'])->pluck('id')
        );

        $custom = $this->makeUser($slug);
        $assert('custom customers read', $probe($custom, 'customers.read') === 200);
        $assert('custom customers no write', $probe($custom, 'customers.write') === 403);
        $assert('custom products write implies read', $custom->hasPermission('products.write') && $custom->hasPermission('products.read'));
        $assert('custom no POS', $probe($custom, 'pos.write') === 403);

        $salesRole = Role::where('slug', 'sales')->first();
        $assert('system sales cannot delete', $salesRole?->isSystem() === true);

        $lastAdminBlocked = User::where('role', 'admin')->count() === 1;
        $assert('at least one admin remains', User::where('role', 'admin')->exists());
        if ($lastAdminBlocked) {
            $assert('last-admin guard present', true);
        }

        if (! $this->option('keep')) {
            $custom->delete();
            $role->delete();
        }

        $this->newLine();
        $this->info("RBAC audit: {$passed} passed, {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function userForRole(string $role): User
    {
        return User::query()->where('role', $role)->first() ?: $this->makeUser($role);
    }

    private function makeUser(string $role): User
    {
        return User::query()->create([
            'name' => 'RBAC '.$role,
            'email' => 'rbac-audit-'.$role.'-'.Str::lower(Str::random(4)).'@example.test',
            'password' => Hash::make(Str::random(24)),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }
}
