<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Rbac\RbacSynchronizer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureDashboardSchema();
        app(RbacSynchronizer::class)->sync();
    }

    public function test_dashboard_page_and_api_endpoints_load_without_errors(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'dash-admin@test.local',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
        ]);

        $customer = Customer::create([
            'name' => 'Walk-in Customer',
            'phone' => '03001234567',
            'opening_balance' => 0,
            'balance' => 500,
        ]);

        $supplier = Supplier::create([
            'name' => 'Paper Depot',
            'phone' => '03009876543',
            'opening_balance' => 0,
            'balance' => 300,
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Panaflex Roll',
            'sku' => 'PF-001',
            'purchase_rate' => 100,
            'sale_rate' => 200,
            'stock_quantity' => 50,
            'min_qty' => 5,
            'active' => true,
        ]);

        $sale = Sale::create([
            'invoice_no' => 'INV-1001',
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'sold_at' => now(),
            'payment_type' => 'cash',
            'subtotal' => 400,
            'discount_total' => 0,
            'tax_total' => 0,
            'bill_total' => 400,
            'grand_total' => 400,
            'paid_amount' => 400,
            'current_balance' => 0,
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'rate' => 200,
            'line_total' => 400,
        ]);

        $purchase = Purchase::create([
            'purchase_no' => 'PUR-1001',
            'supplier_id' => $supplier->id,
            'user_id' => $admin->id,
            'purchased_at' => now(),
            'status' => 'received',
            'subtotal' => 300,
            'tax_total' => 0,
            'grand_total' => 300,
        ]);

        PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'quantity' => 3,
            'cost_price' => 100,
            'line_total' => 300,
        ]);

        $this->actingAs($admin)->get('/dashboard')->assertOk();

        foreach (['today', 'month', 'last_month', 'range'] as $period) {
            $this->actingAs($admin)
                ->getJson('/api/dashboard/data?period='.$period.'&from='.now()->toDateString().'&to='.now()->toDateString())
                ->assertOk()
                ->assertJsonStructure([
                    'period' => ['key', 'label', 'from', 'to'],
                    'kpis',
                    'profit' => ['gross_sales', 'net_sales', 'gross_profit', 'net_profit', 'cash', 'credit', 'bank', 'chart', 'mix'],
                    'lowStockCount',
                ]);
        }

        $this->actingAs($admin)
            ->getJson('/api/dashboard/parties?period=today&type=customer')
            ->assertOk()
            ->assertJsonPath('type', 'customer')
            ->assertJsonCount(1, 'rows');

        $this->actingAs($admin)
            ->getJson('/api/dashboard/parties?period=today&type=supplier')
            ->assertOk()
            ->assertJsonPath('type', 'supplier')
            ->assertJsonCount(1, 'rows');

        $this->actingAs($admin)
            ->getJson('/api/dashboard/party/customer/'.$customer->id.'?period=today')
            ->assertOk()
            ->assertJsonPath('type', 'customer')
            ->assertJsonCount(1, 'items');

        $this->actingAs($admin)
            ->getJson('/api/dashboard/party/supplier/'.$supplier->id.'?period=today')
            ->assertOk()
            ->assertJsonPath('type', 'supplier')
            ->assertJsonCount(1, 'items');

        $this->actingAs($admin)
            ->getJson('/api/dashboard/data?period=range&from=2026-01-01&to=2026-12-31')
            ->assertOk()
            ->assertJsonCount(12, 'profit.chart.labels');
    }

    private function ensureDashboardSchema(): void
    {
        foreach ([
            'user_permissions', 'role_permissions', 'permissions', 'roles', 'users',
            'sale_return_items', 'sale_returns', 'sale_items', 'sales',
            'purchase_items', 'purchases', 'payments', 'pending_payments',
            'customer_advances', 'customer_credit_payments', 'customers',
            'suppliers', 'products', 'expenses',
        ] as $table) {
            Schema::dropIfExists($table);
        }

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

        Schema::create('roles', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('role_permissions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();
        });

        Schema::create('user_permissions', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();
        });

        Schema::create('customers', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->decimal('credit_limit', 12, 2)->nullable()->default(0);
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->decimal('balance', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('suppliers', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('contact_person')->nullable();
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->decimal('balance', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('sku')->nullable();
            $table->decimal('purchase_rate', 12, 2)->default(0);
            $table->decimal('sale_rate', 12, 2)->default(0);
            $table->decimal('stock_quantity', 12, 2)->default(0);
            $table->decimal('min_qty', 12, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('sales', function ($table) {
            $table->id();
            $table->string('invoice_no');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->string('payment_type')->default('cash');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('bill_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('current_balance', 12, 2)->default(0);
            $table->decimal('advance_used', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('description')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('units_sqft', 12, 2)->nullable();
            $table->decimal('rate', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_returns', function ($table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->string('return_no')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sale_return_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('sale_item_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('units_sqft', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('purchases', function ($table) {
            $table->id();
            $table->string('purchase_no');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('purchased_at')->nullable();
            $table->string('status')->default('received');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('grand_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_items', function ($table) {
            $table->id();
            $table->unsignedBigInteger('purchase_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('quantity', 12, 2)->default(0);
            $table->decimal('cost_price', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function ($table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->string('type')->default('received');
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('payment_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('pending_payments', function ($table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->decimal('balance_amount', 12, 2)->default(0);
            $table->string('payment_type')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('customer_advances', function ($table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->decimal('amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('customer_credit_payments', function ($table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('payment_date')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function ($table) {
            $table->id();
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('date')->nullable();
            $table->timestamps();
        });
    }
}
