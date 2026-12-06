<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tariff_audit_logs')) {
            return;
        }

        Schema::create('tariff_audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_rate_id');
            $table->uuid('payment_rate_version_id')->nullable();
            $table->string('action', 64); // CREATE_VERSION, DRY_RUN, APPLY_VERSION
            $table->boolean('is_dry_run')->default(false);
            $table->unsignedInteger('effective_from_ym');
            $table->unsignedInteger('updated_unpaid_count')->default(0);
            $table->unsignedInteger('skipped_paid_count')->default(0);
            $table->unsignedInteger('skipped_inflight_count')->default(0);
            $table->unsignedInteger('skipped_partial_count')->default(0);
            $table->json('metadata')->nullable();
            $table->uuid('actor_id')->nullable();
            $table->timestamps();

            $table->index(['payment_rate_id', 'created_at'], 'idx_tariff_audit_rate_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tariff_audit_logs');
    }
};
