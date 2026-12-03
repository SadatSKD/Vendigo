<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vending_machines', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('location');
            $table->string('model')->nullable();
            $table->string('contact_person')->nullable();
            $table->unsignedInteger('threshold')->nullable();
            $table->timestamp('last_reported_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'last_reported_at']);
        });

        Schema::create('machine_product_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vending_machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('capacity')->default(20);
            $table->unsignedInteger('item_threshold')->nullable();
            $table->timestamps();
            $table->unique(['vending_machine_id', 'product_id']);
            $table->index('quantity');
        });

        Schema::create('vendigo_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('default_low_stock_threshold')->default(5);
            $table->unsignedInteger('offline_after_hours')->default(2);
            $table->timestamps();
        });
        DB::table('vendigo_settings')->insert(['default_low_stock_threshold' => 5, 'offline_after_hours' => 2, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('vendigo_settings');
        Schema::dropIfExists('machine_product_stocks');
        Schema::dropIfExists('vending_machines');
    }
};
