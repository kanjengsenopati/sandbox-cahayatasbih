<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            if (!Schema::hasColumn('bills', 'payment_rate_version_id')) {
                $table->uuid('payment_rate_version_id')->nullable()->after('payment_rate_item_id');
                $table->index('payment_rate_version_id', 'idx_bills_payment_rate_version_id');
            }
            if (!Schema::hasColumn('bills', 'base_amount_snapshot')) {
                $table->bigInteger('base_amount_snapshot')->nullable()->after('amount');
            }
            if (!Schema::hasColumn('bills', 'extra_amount_snapshot')) {
                $table->bigInteger('extra_amount_snapshot')->default(0)->after('base_amount_snapshot');
            }
            if (!Schema::hasColumn('bills', 'is_grandfathered')) {
                $table->boolean('is_grandfathered')->default(false)->after('status');
            }
            if (!Schema::hasColumn('bills', 'locked_at')) {
                $table->timestamp('locked_at')->nullable()->after('is_grandfathered');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('bills', 'payment_rate_version_id') ? 'payment_rate_version_id' : null,
                Schema::hasColumn('bills', 'base_amount_snapshot') ? 'base_amount_snapshot' : null,
                Schema::hasColumn('bills', 'extra_amount_snapshot') ? 'extra_amount_snapshot' : null,
                Schema::hasColumn('bills', 'is_grandfathered') ? 'is_grandfathered' : null,
                Schema::hasColumn('bills', 'locked_at') ? 'locked_at' : null,
            ]);

            if (!empty($columns)) {
                if (Schema::hasColumn('bills', 'payment_rate_version_id')) {
                    try {
                        $table->dropIndex('idx_bills_payment_rate_version_id');
                    } catch (\Throwable $e) {
                    }
                }
                $table->dropColumn($columns);
            }
        });
    }
};
