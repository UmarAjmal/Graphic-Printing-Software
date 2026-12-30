<?php

namespace Tests\Feature;

use App\Http\Middleware\PermissionMiddleware;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Rbac\RbacSynchronizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnterpriseRbacTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureRbacSchema();
        app(RbacSynchronizer::class)->sync();
    }

    public function test_catalog_has_read_and_write_for_every_module(): void
    {
        $modules = collect(config('rbac.modules'))->pluck('key');

        foreach ($modules as $module) {
            $this->assertTrue(Permission::where('slug', $module.'.read')->exists(), $module.'.read missing');
            $this->assertTrue(Permission::where('slug', $module.'.write')->exists(), $module.'.write missing');
        }
    }

    public function test_admin_bypasses_every_permission(): void
    {
        $admin = $this->user('admin');

        foreach (config('rbac.modules') as $module) {
            $this->assertTrue($admin->hasPermission($module['key'].'.read'));
            $this->assertTrue($admin->hasPermission($module['key'].'.write'));
        }

        $this->assertTrue($admin->hasPermission('users.view'));
        $this->assertTrue($admin->isSuperAdmin());
    }

    public function test_sales_template_allows_pos_and_blocks_purchases_settings_users(): void
    {
        $sales = $this->user('sales');

        $this->assertTrue($sales->hasPermission('pos.write'));
        $this->assertTrue($sales->hasPermission('customers.write'));
        $this->assertTrue($sales->hasPermission('registers.write'));
        $this->assertTrue($sales->hasPermission('products.read'));
        $this->assertFalse($sales->hasPermission('products.write'));
        $this->assertFalse($sales->hasPermission('purchases.read'));
        $this->assertFalse($sales->hasPermission('purchases.write'));
        $this->assertFalse($sales->hasPermission('settings.write'));
        $this->assertFalse($sales->hasPermission('users.read'));
        $this->assertFalse($sales->hasPermission('roles.write'));
        $this->assertFalse($sales->hasPermission('reports.write'));
    }

    public function test_accountant_can_export_reports_but_cannot_checkout(): void
    {
        $accountant = $this->user('accountant');

        $this->assertTrue($accountant->hasPermission('reports.write'));
        $this->assertTrue($accountant->hasPermission('payments.write'));
        $this->assertTrue($accountant->hasPermission('expenses.write'));
        $this->assertTrue($accountant->hasPermission('purchases.read'));
        $this->assertFalse($accountant->hasPermission('pos.write'));
        $this->assertFalse($accountant->hasPermission('pos.read'));
        $this->assertFalse($accountant->hasPermission('users.write'));
        $this->assertFalse($accountant->hasPermission('settings.write'));
    }

    public function test_write_implies_read_on_the_same_module(): void
    {
        $role = $this->customRole('warehouse', ['inventory.write']);
        $user = $this->user('warehouse');

        $this->assertTrue($user->hasPermission('inventory.write'));
        $this->assertTrue($user->hasPermission('inventory.read'));
        $this->assertFalse($user->hasPermission('products.read'));
    }

    public function test_read_does_not_imply_write(): void
    {
        $this->customRole('viewer', ['customers.read', 'dashboard.read']);
        $user = $this->user('viewer');

        $this->assertTrue($user->hasPermission('customers.read'));
        $this->assertFalse($user->hasPermission('customers.write'));
    }

    public function test_legacy_aliases_map_onto_new_slugs(): void
    {
        $sales = $this->user('sales');

        $this->assertTrue($sales->hasPermission('sales.pos'));
        $this->assertTrue($sales->hasPermission('customers.view'));
        $this->assertFalse($sales->hasPermission('purchases.manage'));
        $this->assertFalse($sales->hasPermission('settings.company'));
    }

    public function test_empty_role_is_denied_everywhere(): void
    {
        $this->customRole('blank', []);
        $user = $this->user('blank');

        $this->assertFalse($user->hasPermission('dashboard.read'));
        $this->assertFalse($user->hasPermission('pos.write'));
        $this->assertSame('dashboard', $user->homeRouteName());
    }

    public function test_middleware_allows_and_denies_per_module_action(): void
    {
        $sales = $this->user('sales');
        $accountant = $this->user('accountant');
        $viewer = $this->user('viewer', ['customers.read']);

        $this->assertSame(200, $this->middlewareStatus($sales, 'pos.write'));
        $this->assertSame(403, $this->middlewareStatus($sales, 'purchases.write'));
        $this->assertSame(200, $this->middlewareStatus($accountant, 'reports.write'));
        $this->assertSame(403, $this->middlewareStatus($accountant, 'pos.write'));
        $this->assertSame(200, $this->middlewareStatus($viewer, 'customers.read'));
        $this->assertSame(403, $this->middlewareStatus($viewer, 'customers.write'));
        $this->assertSame(200, $this->middlewareStatus($viewer, 'customers.read|pos.read'));
    }

    public function test_or_middleware_lets_pos_or_customers_read_search(): void
    {
        $this->customRole('cashier', ['pos.read']);
        $cashier = $this->user('cashier');

        $this->assertSame(200, $this->middlewareStatus($cashier, 'customers.read|pos.read'));
        $this->assertSame(403, $this->middlewareStatus($cashier, 'customers.write'));
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/users')->assertRedirect(route('login'));
        $this->get('/roles')->assertRedirect(route('login'));
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_sales_is_forbidden_from_users_and_roles_pages(): void
    {
        $sales = $this->user('sales');

        $this->actingAs($sales)->get('/users')->assertForbidden();
        $this->actingAs($sales)->get('/users/create')->assertForbidden();
        $this->actingAs($sales)->get('/roles')->assertForbidden();
        $this->actingAs($sales)->get('/roles/create')->assertForbidden();
        $this->actingAs($sales)->get('/settings')->assertForbidden();
    }

    public function test_admin_can_open_users_and_roles(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/users')->assertOk();
        $this->actingAs($admin)->get('/users/create')->assertOk();
        $this->actingAs($admin)->get('/roles')->assertOk();
        $this->actingAs($admin)->get('/roles/create')->assertOk();
        $this->actingAs($admin)->get('/settings')->assertOk();
    }

    public function test_custom_role_can_be_created_assigned_and_deleted(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post('/roles', [
            'name' => 'Store Manager',
            'slug' => 'store-manager',
            'description' => 'Shop floor',
            'is_active' => true,
            'matrix' => [
                'dashboard' => ['read' => true, 'write' => false],
                'pos' => ['read' => true, 'write' => true],
                'products' => ['read' => true, 'write' => false],
            ],
        ])->assertRedirect(route('roles.index'));

        $role = Role::where('slug', 'store-manager')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertTrue($role->permissions()->where('slug', 'pos.write')->exists());
        $this->assertTrue($role->permissions()->where('slug', 'pos.read')->exists());
        $this->assertFalse($role->permissions()->where('slug', 'users.write')->exists());

        $this->actingAs($admin)->post('/users', [
            'name' => 'Floor Staff',
            'email' => 'floor@example.test',
            'password' => 'password12',
            'password_confirmation' => 'password12',
            'role' => 'store-manager',
        ])->assertRedirect(route('users.index'));

        $staff = User::where('email', 'floor@example.test')->firstOrFail();
        $this->assertSame('store-manager', $staff->role);
        $this->assertTrue($staff->hasPermission('pos.write'));
        $this->assertFalse($staff->hasPermission('settings.write'));

        $this->actingAs($admin)->delete('/roles/'.$role->id)
            ->assertRedirect(route('roles.index'))
            ->assertSessionHas('error');

        $staff->delete();

        $this->actingAs($admin)->delete('/roles/'.$role->id)
            ->assertRedirect(route('roles.index'))
            ->assertSessionHas('message');

        $this->assertNull(Role::where('slug', 'store-manager')->first());
    }

    public function test_system_roles_cannot_be_deleted_or_have_slug_changed(): void
    {
        $admin = $this->user('admin');
        $salesRole = Role::where('slug', 'sales')->firstOrFail();

        $this->actingAs($admin)->delete('/roles/'.$salesRole->id)
            ->assertRedirect(route('roles.index'))
            ->assertSessionHas('error');

        $this->actingAs($admin)->put('/roles/'.$salesRole->id, [
            'name' => 'Sales Staff',
            'slug' => 'renamed-sales',
            'description' => 'kept',
            'is_active' => true,
            'matrix' => ['dashboard' => ['read' => true, 'write' => false]],
        ])->assertRedirect(route('roles.index'));

        $this->assertSame('sales', $salesRole->fresh()->slug);
    }

    public function test_admin_role_cannot_be_deactivated(): void
    {
        $admin = $this->user('admin');
        $adminRole = Role::where('slug', 'admin')->firstOrFail();

        $this->actingAs($admin)->from('/roles/'.$adminRole->id.'/edit')->put('/roles/'.$adminRole->id, [
            'name' => 'Administrator',
            'slug' => 'admin',
            'description' => 'full',
            'is_active' => false,
            'matrix' => [],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertTrue($adminRole->fresh()->is_active);
    }

    public function test_last_admin_cannot_be_demoted_or_deleted(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->from('/users/'.$admin->id.'/edit')->put('/users/'.$admin->id, [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'sales',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)->delete('/users/'.$admin->id)
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error');

        $this->assertNotNull($admin->fresh());
    }

    public function test_inactive_role_cannot_be_assigned(): void
    {
        $admin = $this->user('admin');
        $role = $this->customRole('night-shift', ['dashboard.read']);
        $role->update(['is_active' => false]);

        $this->actingAs($admin)->from('/users/create')->post('/users', [
            'name' => 'Night',
            'email' => 'night@example.test',
            'password' => 'password12',
            'password_confirmation' => 'password12',
            'role' => 'night-shift',
        ])->assertRedirect()->assertSessionHasErrors('role');
    }

    public function test_users_with_users_read_only_cannot_create(): void
    {
        $this->customRole('hr-viewer', ['users.read', 'dashboard.read']);
        $viewer = $this->user('hr-viewer');

        $this->actingAs($viewer)->get('/users')->assertOk();
        $this->actingAs($viewer)->get('/users/create')->assertForbidden();
        $this->actingAs($viewer)->post('/users', [
            'name' => 'X',
            'email' => 'x@example.test',
            'password' => 'password12',
            'password_confirmation' => 'password12',
            'role' => 'sales',
        ])->assertForbidden();
    }

    public function test_home_route_follows_first_allowed_module(): void
    {
        $this->customRole('buyer', ['purchases.read']);
        $buyer = $this->user('buyer');

        $this->assertSame('purchases.index', $buyer->homeRouteName());
        $this->assertSame('dashboard', $this->user('sales')->homeRouteName());
    }

    public function test_json_requests_get_json_403(): void
    {
        $sales = $this->user('sales');

        $this->actingAs($sales)
            ->getJson('/users')
            ->assertForbidden()
            ->assertJsonFragment(['message' => 'Access denied. Insufficient permissions.']);
    }

    private function user(string $role, array $extraPermissions = []): User
    {
        if ($extraPermissions !== [] && ! Role::where('slug', $role)->exists()) {
            $this->customRole($role, $extraPermissions);
        }

        return User::query()->create([
            'name' => ucfirst($role).' User',
            'email' => $role.'-'.uniqid().'@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }

    private function customRole(string $slug, array $permissionSlugs): Role
    {
        $role = Role::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'name' => ucwords(str_replace('-', ' ', $slug)),
                'description' => 'Test role',
                'is_active' => true,
                'is_system' => false,
            ]
        );

        $ids = Permission::query()->whereIn('slug', $permissionSlugs)->pluck('id')->all();
        $role->permissions()->sync($ids);

        return $role;
    }

    private function middlewareStatus(User $user, string $permission): int
    {
        $this->actingAs($user);

        $request = Request::create('/rbac-probe', 'GET');
        $request->setUserResolver(fn () => $user);

        try {
            $response = app(PermissionMiddleware::class)->handle(
                $request,
                fn () => response('ok', 200),
                $permission
            );

            return $response->getStatusCode();
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $e->getStatusCode();
        }
    }

    private function ensureRbacSchema(): void
    {
        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role', 80)->default('sales');
            $table->rememberToken();
            $table->timestamps();
        });

        if (! Schema::hasTable('permissions')) {
            Schema::create('permissions', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('description')->nullable();
                $table->string('module')->nullable();
                $table->string('action', 20)->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_system')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('role_permissions')) {
            Schema::create('role_permissions', function ($table) {
                $table->id();
                $table->unsignedBigInteger('role_id');
                $table->unsignedBigInteger('permission_id');
                $table->timestamps();
                $table->unique(['role_id', 'permission_id']);
            });
        }

        if (! Schema::hasTable('user_permissions')) {
            Schema::create('user_permissions', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('permission_id');
                $table->timestamps();
                $table->unique(['user_id', 'permission_id']);
            });
        }
    }
}
