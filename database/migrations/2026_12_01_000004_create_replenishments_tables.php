<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('replenishments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('vending_machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['pending', 'completed'])->default('pending');
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'completed_at']);
        });

        Schema::create('replenishment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('replenishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity_before')->default(0);
            $table->unsignedInteger('quantity_added')->default(0);
            $table->unsignedInteger('quantity_after')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replenishment_items');
        Schema::dropIfExists('replenishments');
    }
};
