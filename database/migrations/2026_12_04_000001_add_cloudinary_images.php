<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['products', 'vending_machines', 'users'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                // Keep Cloudinary's handle as well as the delivery URL so images can be replaced or removed.
                $table->string('image_public_id')->nullable();
                $table->string('image_url', 2048)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['products', 'vending_machines', 'users'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['image_public_id', 'image_url']);
            });
        }
    }
};
