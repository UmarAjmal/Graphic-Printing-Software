<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected ?array $permissionSlugCache = null;

    /**
     * Super-admin role bypasses every permission check.
     */
    public function isSuperAdmin(): bool
    {
        return $this->role === config('rbac.super_admin_role', 'admin');
    }

    /**
     * Check if user has admin role
     */
    public function isAdmin(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Check if user has sales role
     */
    public function isSales(): bool
    {
        return $this->role === 'sales';
    }

    /**
     * Check if user has accountant role  
     */
    public function isAccountant(): bool
    {
        return $this->role === 'accountant';
    }

    /**
     * Get the user's role relationship
     */
    public function roleObject()
    {
        return $this->belongsTo(Role::class, 'role', 'slug');
    }

    /**
     * Get user's direct permissions
     */
    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'user_permissions')
                    ->withTimestamps();
    }

    /**
     * Flattened permission slugs for this request (role + extras).
     */
    public function permissionSlugs(): array
    {
        if ($this->permissionSlugCache !== null) {
            return $this->permissionSlugCache;
        }

        if ($this->isSuperAdmin()) {
            return $this->permissionSlugCache = ['*'];
        }

        $direct = $this->permissions()->active()->pluck('slug');
        $fromRole = $this->roleObject
            ? $this->roleObject->permissions()->active()->pluck('slug')
            : collect();

        return $this->permissionSlugCache = $direct->merge($fromRole)->unique()->values()->all();
    }

    /**
     * Get all permissions for user (both direct and through role)
     */
    public function getAllPermissions()
    {
        $directPermissions = $this->permissions()->active()->get();
        $rolePermissions = collect();

        if ($this->roleObject) {
            $rolePermissions = $this->roleObject->permissions()->active()->get();
        }

        return $directPermissions->merge($rolePermissions)->unique('id');
    }

    /**
     * Check if user has a specific permission.
     * Write access also grants read on the same module.
     */
    public function hasPermission($permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $slug = is_string($permission) ? $permission : $permission->slug;
        $canonical = \App\Services\Rbac\RbacSynchronizer::canonical($slug);
        $slugs = $this->permissionSlugs();

        if (in_array($slug, $slugs, true) || in_array($canonical, $slugs, true)) {
            return true;
        }

        foreach ([$slug, $canonical] as $check) {
            if (str_ends_with($check, '.read')) {
                $write = substr($check, 0, -5).'.write';
                if (in_array($write, $slugs, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Check if user has any of the given permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has all of the given permissions
     */
    public function hasAllPermissions(array $permissions): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        foreach ($permissions as $permission) {
            if (!$this->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Give permission to user
     */
    public function givePermission($permission)
    {
        if (is_string($permission)) {
            $permission = Permission::where('slug', $permission)->first();
        }

        if ($permission && !$this->permissions()->where('permission_id', $permission->id)->exists()) {
            $this->permissions()->attach($permission->id);
        }

        return $this;
    }

    /**
     * Revoke permission from user
     */
    public function revokePermission($permission)
    {
        if (is_string($permission)) {
            $permission = Permission::where('slug', $permission)->first();
        }

        if ($permission) {
            $this->permissions()->detach($permission->id);
        }

        return $this;
    }

    /**
     * Sync user permissions
     */
    public function syncPermissions(array $permissions)
    {
        $permissionIds = [];
        
        foreach ($permissions as $permission) {
            if (is_string($permission)) {
                $perm = Permission::where('slug', $permission)->first();
                if ($perm) {
                    $permissionIds[] = $perm->id;
                }
            } else {
                $permissionIds[] = $permission;
            }
        }

        $this->permissions()->sync($permissionIds);
        return $this;
    }

    /**
     * Check specific business permissions
     */
    public function canViewSales(): bool
    {
        return $this->hasPermission('sales.read');
    }

    public function canCreateSales(): bool
    {
        return $this->hasPermission('pos.write');
    }

    public function canEditSales(): bool
    {
        return $this->hasPermission('sales.write');
    }

    public function canDeleteSales(): bool
    {
        return $this->hasPermission('sales.write');
    }

    public function canViewReports(): bool
    {
        return $this->hasPermission('reports.read');
    }

    public function canViewFinancialReports(): bool
    {
        return $this->hasPermission('reports.read');
    }

    public function canManageProducts(): bool
    {
        return $this->hasPermission('products.write');
    }

    public function canViewProducts(): bool
    {
        return $this->hasPermission('products.read');
    }

    public function canManageCustomers(): bool
    {
        return $this->hasPermission('customers.write');
    }

    public function canManageSuppliers(): bool
    {
        return $this->hasPermission('suppliers.write');
    }

    public function canManagePurchases(): bool
    {
        return $this->hasPermission('purchases.write');
    }

    public function canViewInventory(): bool
    {
        return $this->hasPermission('inventory.read');
    }

    public function canManageInventory(): bool
    {
        return $this->hasPermission('inventory.write');
    }

    public function canManageSettings(): bool
    {
        return $this->hasPermission('settings.write');
    }

    public function canBackupSystem(): bool
    {
        return $this->hasPermission('settings.write');
    }

    public function canApproveTransactions(): bool
    {
        return $this->hasPermission('payments.write');
    }

    public function canViewOwnSalesOnly(): bool
    {
        return false;
    }

    public function canUsePOS(): bool
    {
        return $this->hasPermission('pos.read');
    }

    public function canManageUsers(): bool
    {
        return $this->hasPermission('users.write');
    }

    public function canManageCompany(): bool
    {
        return $this->hasPermission('settings.write');
    }

    /**
     * First module this user can open after login.
     */
    public function homeRouteName(): string
    {
        $map = [
            'dashboard.read' => 'dashboard',
            'pos.read' => 'pos.index',
            'sales.read' => 'sales.index',
            'customers.read' => 'customers.index',
            'products.read' => 'products.index',
            'purchases.read' => 'purchases.index',
            'inventory.read' => 'inventory.index',
            'payments.read' => 'payments.index',
            'reports.read' => 'reports.index',
            'users.read' => 'users.index',
            'roles.read' => 'roles.index',
            'settings.read' => 'settings',
        ];

        foreach ($map as $permission => $name) {
            if ($this->hasPermission($permission) && \Illuminate\Support\Facades\Route::has($name)) {
                return $name;
            }
        }

        return 'dashboard';
    }
}
