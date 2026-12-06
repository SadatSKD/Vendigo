<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vending_machines', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
        });

        Schema::table('replenishments', function (Blueprint $table) {
            $table->date('service_date')->nullable()->index();
        });

        Schema::table('replenishment_items', function (Blueprint $table) {
            // Draft quantities and check marks do not affect stock until the stop is completed.
            $table->unsignedInteger('actual_quantity_added')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('exception_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('replenishment_items', function (Blueprint $table) {
            $table->dropForeign(['checked_by']);
            $table->dropColumn(['actual_quantity_added', 'checked_at', 'checked_by', 'exception_reason']);
        });
        Schema::table('replenishments', fn (Blueprint $table) => $table->dropColumn('service_date'));
        Schema::table('vending_machines', fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude']));
    }
};
