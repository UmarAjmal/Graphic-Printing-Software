<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('keyboard_shortcuts', function (Blueprint $table) {
            $table->id();
            $table->string('action', 80)->unique();
            $table->string('chord', 80)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('keyboard_shortcuts');
    }
};
