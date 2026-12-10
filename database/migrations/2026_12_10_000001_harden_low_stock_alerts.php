<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('low_stock_alerts', function (Blueprint $table) {
            // A nullable unique key permits many resolved incidents, but only one open incident per stock row.
            $table->unsignedBigInteger('machine_product_stock_id')->nullable()->index();
            $table->unsignedBigInteger('open_stock_key')->nullable();
            $table->unsignedInteger('current_quantity')->nullable();
            $table->unsignedInteger('current_threshold')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->string('resolution_reason', 40)->nullable();
        });

        // Existing trigger snapshots were historically refreshed. Keep their last known values honestly.
        $openKeys = [];
        foreach (DB::table('low_stock_alerts')->orderBy('id')->get() as $alert) {
            $stock = DB::table('machine_product_stocks')
                ->where('vending_machine_id', $alert->vending_machine_id)
                ->where('product_id', $alert->product_id)->first();
            $changes = [
                'machine_product_stock_id' => $stock?->id,
                'current_quantity' => $alert->quantity_at_trigger,
                'current_threshold' => $alert->threshold_at_trigger,
                'last_checked_at' => $alert->updated_at ?? $alert->triggered_at,
            ];
            if (in_array($alert->status, ['active', 'acknowledged'], true)) {
                if (! $stock || isset($openKeys[$stock->id])) {
                    $changes += ['status' => 'resolved', 'resolved_at' => now(),
                        'resolution_reason' => $stock ? 'duplicate_reconciled' : 'stock_removed'];
                } else {
                    $openKeys[$stock->id] = true;
                    $changes['open_stock_key'] = $stock->id;
                }
            }
            DB::table('low_stock_alerts')->where('id', $alert->id)->update($changes);
        }

        Schema::table('low_stock_alerts', function (Blueprint $table) {
            $table->unique('open_stock_key');
        });

        Schema::create('low_stock_alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('low_stock_alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('threshold');
            $table->string('reason', 80)->nullable();
            $table->timestamp('created_at');
            $table->index(['low_stock_alert_id', 'created_at']);
        });

        foreach (DB::table('low_stock_alerts')->get() as $alert) {
            DB::table('low_stock_alert_events')->insert([
                'low_stock_alert_id' => $alert->id, 'action' => 'imported',
                'from_status' => null, 'to_status' => $alert->status,
                'quantity' => $alert->quantity_at_trigger, 'threshold' => $alert->threshold_at_trigger,
                'reason' => 'existing_alert', 'created_at' => $alert->triggered_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('low_stock_alert_events');
        Schema::table('low_stock_alerts', function (Blueprint $table) {
            $table->dropUnique(['open_stock_key']);
            $table->dropConstrainedForeignId('acknowledged_by');
            $table->dropIndex(['machine_product_stock_id']);
            $table->dropColumn(['machine_product_stock_id', 'open_stock_key', 'current_quantity',
                'current_threshold', 'last_checked_at', 'acknowledged_at', 'resolution_reason']);
        });
    }
};
