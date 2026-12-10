<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vending_machines', function (Blueprint $table) {
            $table->timestamp('last_stock_reported_at')->nullable();
        });

        Schema::create('machine_api_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vending_machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 100);
            $table->string('token_prefix', 16)->unique();
            $table->char('token_hash', 64);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('machine_stock_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vending_machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('machine_api_credential_id')->nullable()->constrained('machine_api_credentials')->nullOnDelete();
            $table->uuid('report_id');
            $table->char('payload_hash', 64);
            $table->timestamp('observed_at');
            $table->timestamp('received_at');
            $table->unsignedInteger('item_count');
            $table->timestamps();
            $table->unique(['vending_machine_id', 'report_id']);
        });

        Schema::create('machine_stock_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_id');
            $table->foreignId('vending_machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('machine_product_stock_id')->nullable()->constrained('machine_product_stocks')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('machine_api_credential_id')->nullable()->constrained('machine_api_credentials')->nullOnDelete();
            $table->foreignId('replenishment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('machine_stock_report_id')->nullable()->constrained('machine_stock_reports')->nullOnDelete();
            $table->string('product_name', 160);
            $table->string('source', 30);
            $table->unsignedInteger('quantity_before')->nullable();
            $table->unsignedInteger('quantity_after');
            $table->integer('delta')->nullable();
            $table->unsignedInteger('capacity_at_entry');
            $table->string('reason', 255)->nullable();
            $table->timestamp('observed_at');
            $table->timestamp('received_at');
            $table->timestamps();
            $table->index(['vending_machine_id', 'received_at']);
            $table->index(['product_id', 'received_at']);
            $table->index('batch_id');
        });

        // Existing balances have no trustworthy change history. Record one honest starting point.
        DB::table('machine_product_stocks')->orderBy('id')->chunkById(100, function ($stocks) {
            $names = DB::table('products')->whereIn('id', $stocks->pluck('product_id'))->pluck('name', 'id');
            $now = now();
            $rows = $stocks->map(fn ($stock) => [
                'batch_id' => (string) Str::uuid(),
                'vending_machine_id' => $stock->vending_machine_id,
                'product_id' => $stock->product_id,
                'machine_product_stock_id' => $stock->id,
                'product_name' => $names[$stock->product_id] ?? 'Former product',
                'source' => 'baseline_import',
                'quantity_before' => null,
                'quantity_after' => $stock->quantity,
                'delta' => null,
                'capacity_at_entry' => $stock->capacity,
                'reason' => 'Balance when stock history began',
                'observed_at' => $now,
                'received_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();
            DB::table('machine_stock_entries')->insert($rows);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_stock_entries');
        Schema::dropIfExists('machine_stock_reports');
        Schema::dropIfExists('machine_api_credentials');
        Schema::table('vending_machines', fn (Blueprint $table) => $table->dropColumn('last_stock_reported_at'));
    }
};
