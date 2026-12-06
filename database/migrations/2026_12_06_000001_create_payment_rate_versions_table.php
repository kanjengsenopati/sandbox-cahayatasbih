<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_rate_versions')) {
            return;
        }

        Schema::create('payment_rate_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payment_rate_id');
            $table->unsignedInteger('version_number')->default(1);
            // Monotonic YYYYMM key, e.g. 202607 (Juli 2026), 202701 (Januari 2027)
            $table->unsignedInteger('effective_from_ym');
            // NULL means active indefinitely until a newer version supersedes it
            $table->unsignedInteger('effective_to_ym')->nullable();
            $table->bigInteger('base_amount');
            $table->bigInteger('extra_amount')->default(0);
            $table->bigInteger('total_amount');
            $table->string('policy_mode', 32)->default('GRANDFATHERED');
            $table->string('reason', 255)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['payment_rate_id', 'version_number'], 'uq_payment_rate_versions_rate_ver');
            $table->index(['payment_rate_id', 'effective_from_ym', 'effective_to_ym'], 'idx_prv_rate_effective_range');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_rate_versions');
    }
};
