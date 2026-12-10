<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('replenishments', function (Blueprint $table) {
            // Multiple historical tasks are allowed; only an open task owns this key.
            $table->unsignedBigInteger('open_machine_key')->nullable();
            $table->string('planning_source', 20)->default('manual');
            $table->unsignedInteger('plan_version')->default(1);
            $table->boolean('needs_review')->default(false);
            $table->timestamp('planned_at')->nullable();
            $table->foreignId('plan_edited_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('replenishment_items', function (Blueprint $table) {
            $table->unsignedBigInteger('machine_product_stock_id')->nullable()->index();
            $table->unsignedBigInteger('low_stock_alert_id')->nullable()->index();
            $table->unsignedInteger('suggested_quantity')->nullable();
            $table->unsignedInteger('planned_quantity')->nullable();
            $table->string('planning_note', 255)->nullable();
            $table->unique(['replenishment_id', 'product_id'], 'replenishment_product_unique');
        });
        Schema::create('replenishment_plan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('replenishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->json('details')->nullable();
            $table->timestamp('created_at');
            $table->index(['replenishment_id', 'created_at']);
        });

        // Old pending quantity_added values were suggestions; completed values are actual receipts.
        DB::table('replenishments')->where('status', 'pending')->orderBy('id')->get()
            ->groupBy('vending_machine_id')->each(function ($tasks, $machineId) {
                foreach ($tasks as $position => $task) {
                    if ($position === 0) {
                        DB::table('replenishments')->where('id', $task->id)->update([
                            'open_machine_key' => $machineId, 'planned_at' => $task->created_at,
                        ]);
                    } else {
                        DB::table('replenishments')->where('id', $task->id)->update([
                            'status' => 'cancelled', 'cancelled_at' => now(),
                            'cancellation_reason' => 'Duplicate pending task reconciled during planning upgrade.',
                        ]);
                    }
                }
            });
        DB::table('replenishment_items')->join('replenishments', 'replenishments.id', '=', 'replenishment_items.replenishment_id')
            ->where('replenishments.status', 'pending')
            ->select('replenishment_items.id', 'replenishment_items.product_id', 'replenishment_items.replenishment_id', 'replenishment_items.quantity_added', 'replenishments.vending_machine_id')
            ->orderBy('replenishment_items.id')->get()->each(function ($item) {
                $stock = DB::table('machine_product_stocks')->where('vending_machine_id', $item->vending_machine_id)
                    ->where('product_id', $item->product_id)->first();
                $alert = DB::table('low_stock_alerts')->where('vending_machine_id', $item->vending_machine_id)
                    ->where('product_id', $item->product_id)->whereIn('status', ['active', 'acknowledged'])->first();
                DB::table('replenishment_items')->where('id', $item->id)->update([
                    'machine_product_stock_id' => $stock?->id, 'low_stock_alert_id' => $alert?->id,
                    'suggested_quantity' => $item->quantity_added, 'planned_quantity' => $item->quantity_added,
                ]);
            });
        Schema::table('replenishments', fn (Blueprint $table) => $table->unique('open_machine_key'));
    }

    public function down(): void
    {
        Schema::dropIfExists('replenishment_plan_events');
        Schema::table('replenishment_items', function (Blueprint $table) {
            $table->dropUnique('replenishment_product_unique');
            $table->dropIndex(['machine_product_stock_id']);
            $table->dropIndex(['low_stock_alert_id']);
            $table->dropColumn(['machine_product_stock_id', 'low_stock_alert_id', 'suggested_quantity', 'planned_quantity', 'planning_note']);
        });
        Schema::table('replenishments', function (Blueprint $table) {
            $table->dropUnique(['open_machine_key']);
            $table->dropConstrainedForeignId('plan_edited_by');
            $table->dropColumn(['open_machine_key', 'planning_source', 'plan_version', 'needs_review', 'planned_at']);
        });
    }
};
