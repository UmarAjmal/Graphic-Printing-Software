<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role VARCHAR(80) NOT NULL DEFAULT 'sales'");
            return;
        }

        if ($driver === 'sqlite') {
            // SQLite cannot reliably ALTER ENUM; tests create the column as string.
            return;
        }

        Schema::table('users', function ($table) {
            $table->string('role', 80)->default('sales')->change();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE users MODIFY role ENUM('admin','sales','accountant') NOT NULL DEFAULT 'sales'");
    }
};
