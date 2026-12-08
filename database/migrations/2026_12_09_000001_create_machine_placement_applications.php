<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('machine_placement_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 40)->unique();
            $table->foreignId('applicant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('draft');
            $table->string('venue_name', 120)->nullable();
            $table->string('venue_type', 32)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('area', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('floor_landmark', 160)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('site_contact_name', 120)->nullable();
            $table->string('site_contact_phone', 24)->nullable();
            $table->string('daily_visitors_band', 20)->nullable();
            $table->string('power_available', 12)->nullable();
            $table->string('access_hours', 160)->nullable();
            $table->text('placement_notes')->nullable();
            $table->json('preferred_products')->nullable();
            $table->string('image_url', 1000)->nullable();
            $table->string('image_public_id', 255)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('site_visit_at')->nullable();
            $table->timestamp('installation_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('decision_reason')->nullable();
            $table->foreignId('vending_machine_id')->nullable()->unique()->constrained('vending_machines')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'submitted_at']);
            $table->index(['city', 'status']);
            $table->index(['applicant_id', 'created_at']);
        });

        Schema::create('machine_placement_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('machine_placement_applications')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->text('public_message');
            $table->text('internal_note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['application_id', 'created_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('machine_placement_events');
        Schema::dropIfExists('machine_placement_applications');
    }
};
