<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\PaymentRate;
use App\Models\PaymentRateVersion;
use App\Models\TariffAuditLog;
use App\Services\PeriodTariffManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PeriodTariffManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Run hermetically on SQLite in-memory so tests do not require a local MySQL daemon
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('cache.default', 'array');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        // Ensure minimal tables exist in SQLite in-memory test DB
        if (!Schema::hasTable('academic_years')) {
            Schema::create('academic_years', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('name')->default('2026/2027');
                $table->integer('start_year')->default(2026);
                $table->integer('end_year')->default(2027);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('bill_types')) {
            Schema::create('bill_types', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('academic_year_id')->nullable();
                $table->string('name')->default('SYAHRIAH');
                $table->string('type')->default('MONTHLY');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('payment_rates')) {
            Schema::create('payment_rates', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('bill_type_id');
                $table->bigInteger('amount');
                $table->string('type')->default('REGULAR');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('payment_rate_items')) {
            Schema::create('payment_rate_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('payment_rate_id');
                $table->integer('month');
                $table->integer('year')->nullable();
                $table->bigInteger('amount');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('bills')) {
            Schema::create('bills', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('bill_type_id');
                $table->uuid('student_id');
                $table->uuid('classroom_id');
                $table->uuid('academic_year_id');
                $table->integer('month');
                $table->integer('year')->nullable();
                $table->bigInteger('amount');
                $table->bigInteger('paid_amount')->default(0);
                $table->string('status')->default('UNPAID');
                $table->uuid('payment_rate_item_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('transactions')) {
            Schema::create('transactions', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('status')->default('PENDING');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('transaction_details')) {
            Schema::create('transaction_details', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('transaction_id');
                $table->uuid('bill_id');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // Run our 3 additive migrations
        (require base_path('database/migrations/2026_12_06_000001_create_payment_rate_versions_table.php'))->up();
        (require base_path('database/migrations/2026_12_06_000002_add_rate_snapshot_columns_to_bills_table.php'))->up();
        (require base_path('database/migrations/2026_12_06_000003_create_tariff_audit_logs_table.php'))->up();
    }

    public function test_create_version_resolves_period_tariffs_for_smp_and_pondok(): void
    {
        $smpRate = PaymentRate::create([
            'bill_type_id' => (string) Str::uuid(),
            'amount' => 500000,
            'type' => PaymentRate::TYPE_REGULAR,
        ]);

        $pondokRate = PaymentRate::create([
            'bill_type_id' => (string) Str::uuid(),
            'amount' => 400000,
            'type' => PaymentRate::TYPE_REGULAR,
        ]);

        // Create v2 effective Jan 2027 (+Rp 100.000)
        PeriodTariffManager::createVersion($smpRate, 202701, 500000, 100000, PaymentRateVersion::POLICY_GRANDFATHERED, 'Extra Jan 2027');
        PeriodTariffManager::createVersion($pondokRate, 202701, 400000, 100000, PaymentRateVersion::POLICY_GRANDFATHERED, 'Extra Jan 2027');

        // Des 2026 (202612) -> falls back to old rate (or baseline v1)
        $smpDes = PeriodTariffManager::resolveBreakdownForRate($smpRate->fresh(), 12, 2026);
        $this->assertSame(500000, $smpDes['total_amount']);
        $this->assertSame(0, $smpDes['extra_amount']);

        // Jan 2027 (202701) & Jul 2027 (202707) -> new rate applies indefinitely
        $smpJan = PeriodTariffManager::resolveBreakdownForRate($smpRate->fresh(), 1, 2027);
        $this->assertSame(600000, $smpJan['total_amount']);
        $this->assertSame(500000, $smpJan['base_amount']);
        $this->assertSame(100000, $smpJan['extra_amount']);

        $smpJul = PeriodTariffManager::resolveBreakdownForRate($smpRate->fresh(), 7, 2027);
        $this->assertSame(600000, $smpJul['total_amount']);

        $pondokJan = PeriodTariffManager::resolveBreakdownForRate($pondokRate->fresh(), 1, 2027);
        $this->assertSame(500000, $pondokJan['total_amount']);
        $this->assertSame(400000, $pondokJan['base_amount']);
        $this->assertSame(100000, $pondokJan['extra_amount']);
    }

    public function test_apply_version_protects_paid_and_inflight_bills_and_updates_unpaid_only(): void
    {
        $billTypeId = (string) Str::uuid();
        $classroomId = (string) Str::uuid();
        $academicYearId = (string) Str::uuid();

        $rate = PaymentRate::create([
            'bill_type_id' => $billTypeId,
            'amount' => 500000,
            'type' => PaymentRate::TYPE_REGULAR,
        ]);

        // 1. Student A: ALREADY PAID Jan 2027 (Grandfathered)
        $paidBill = Bill::create([
            'bill_type_id' => $billTypeId,
            'student_id' => (string) Str::uuid(),
            'classroom_id' => $classroomId,
            'academic_year_id' => $academicYearId,
            'month' => 1,
            'year' => 2027,
            'amount' => 500000,
            'paid_amount' => 500000,
            'status' => Bill::STATUS_PAID,
        ]);

        // 2. Student B: UNPAID Jan 2027 (must update to 600000)
        $unpaidBill = Bill::create([
            'bill_type_id' => $billTypeId,
            'student_id' => (string) Str::uuid(),
            'classroom_id' => $classroomId,
            'academic_year_id' => $academicYearId,
            'month' => 1,
            'year' => 2027,
            'amount' => 500000,
            'paid_amount' => 0,
            'status' => Bill::STATUS_UNPAID,
        ]);

        // 3. Student C: UNPAID Jan 2027 with IN-FLIGHT PENDING_CONFIRMATION transfer (cutover guard)
        $inflightBill = Bill::create([
            'bill_type_id' => $billTypeId,
            'student_id' => (string) Str::uuid(),
            'classroom_id' => $classroomId,
            'academic_year_id' => $academicYearId,
            'month' => 1,
            'year' => 2027,
            'amount' => 500000,
            'paid_amount' => 0,
            'status' => Bill::STATUS_UNPAID,
        ]);

        $txId = (string) Str::uuid();
        DB::table('transactions')->insert([
            'id' => $txId,
            'status' => 'PENDING_CONFIRMATION',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('transaction_details')->insert([
            'id' => (string) Str::uuid(),
            'transaction_id' => $txId,
            'bill_id' => $inflightBill->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 4. Student B: UNPAID Des 2026 (before effective date -> untouched)
        $desBill = Bill::create([
            'bill_type_id' => $billTypeId,
            'student_id' => $unpaidBill->student_id,
            'classroom_id' => $classroomId,
            'academic_year_id' => $academicYearId,
            'month' => 12,
            'year' => 2026,
            'amount' => 500000,
            'paid_amount' => 0,
            'status' => Bill::STATUS_UNPAID,
        ]);

        $version = PeriodTariffManager::createVersion(
            $rate,
            202701,
            500000,
            100000,
            PaymentRateVersion::POLICY_GRANDFATHERED,
            'Penyesuaian Jan 2027'
        );

        // Step 1: Dry-run must NOT mutate any bills
        $drySummary = PeriodTariffManager::applyVersionToBills($version, true);
        $this->assertTrue($drySummary['is_dry_run']);
        $this->assertSame(1, $drySummary['updated_unpaid_count']);
        $this->assertSame(1, $drySummary['skipped_paid_count']);
        $this->assertSame(1, $drySummary['skipped_inflight_count']);
        $this->assertSame(500000, (int) $unpaidBill->fresh()->amount);

        // Step 2: Real apply
        $applySummary = PeriodTariffManager::applyVersionToBills($version, false);
        $this->assertFalse($applySummary['is_dry_run']);
        $this->assertSame(1, $applySummary['updated_unpaid_count']);
        $this->assertSame(1, $applySummary['skipped_paid_count']);
        $this->assertSame(1, $applySummary['skipped_inflight_count']);

        // Assert PAID bill remained PAID at 500000 and is_grandfathered = true
        $paidFresh = $paidBill->fresh();
        $this->assertSame(Bill::STATUS_PAID, $paidFresh->status);
        $this->assertSame(500000, (int) $paidFresh->amount);
        $this->assertSame(500000, (int) $paidFresh->paid_amount);
        $this->assertTrue((bool) $paidFresh->is_grandfathered);

        // Assert UNPAID bill Jan 2027 updated to 600000 with snapshot
        $unpaidFresh = $unpaidBill->fresh();
        $this->assertSame(Bill::STATUS_UNPAID, $unpaidFresh->status);
        $this->assertSame(600000, (int) $unpaidFresh->amount);
        $this->assertSame(500000, (int) $unpaidFresh->base_amount_snapshot);
        $this->assertSame(100000, (int) $unpaidFresh->extra_amount_snapshot);
        $this->assertSame($version->id, $unpaidFresh->payment_rate_version_id);

        // Assert IN-FLIGHT bill remained 500000 (cutover guard)
        $this->assertSame(500000, (int) $inflightBill->fresh()->amount);

        // Assert Des 2026 bill remained 500000
        $this->assertSame(500000, (int) $desBill->fresh()->amount);

        // Assert audit logs recorded (CREATE_VERSION + DRY_RUN + APPLY_VERSION)
        $this->assertSame(3, TariffAuditLog::where('payment_rate_id', $rate->id)->count());
    }

    public function test_adjustment_policy_reopens_paid_bill_to_partial_while_preserving_transactions(): void
    {
        $billTypeId = (string) Str::uuid();
        $classroomId = (string) Str::uuid();
        $academicYearId = (string) Str::uuid();

        $rate = PaymentRate::create([
            'bill_type_id' => $billTypeId,
            'amount' => 6000000, // 12-month annual total (empirical DB fact)
            'type' => PaymentRate::TYPE_REGULAR,
        ]);

        // Monthly item stores Rp 500.000/month
        DB::table('payment_rate_items')->insert([
            'id' => (string) Str::uuid(),
            'payment_rate_id' => $rate->id,
            'month' => 1,
            'year' => 2027,
            'amount' => 500000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Fix 1 check: resolveMonthlyBaseAmount must return 500.000, NOT 6.000.000
        $this->assertSame(500000, PeriodTariffManager::resolveMonthlyBaseAmount($rate));

        // Student already PAID Jan 2027 at 500.000 with preserved historical transaction
        $paidBill = Bill::create([
            'bill_type_id' => $billTypeId,
            'student_id' => (string) Str::uuid(),
            'classroom_id' => $classroomId,
            'academic_year_id' => $academicYearId,
            'month' => 1,
            'year' => 2027,
            'amount' => 500000,
            'paid_amount' => 500000,
            'status' => Bill::STATUS_PAID,
            'is_grandfathered' => true,
            'locked_at' => now(),
        ]);

        $origTxId = (string) Str::uuid();
        DB::table('transactions')->insert([
            'id' => $origTxId,
            'status' => 'PAID',
            'created_at' => now()->subMonths(5),
            'updated_at' => now()->subMonths(5),
        ]);
        DB::table('transaction_details')->insert([
            'id' => (string) Str::uuid(),
            'transaction_id' => $origTxId,
            'bill_id' => $paidBill->id,
            'created_at' => now()->subMonths(5),
            'updated_at' => now()->subMonths(5),
        ]);

        // Create ADJUSTMENT version effective Jan 2027 (+100k)
        $version = PeriodTariffManager::createVersion(
            $rate,
            202701,
            500000,
            100000,
            PaymentRateVersion::POLICY_ADJUSTMENT,
            'Extra Jan 2027 (Opsi D)'
        );

        // Verify auto-seeded v1 used monthly base 500.000 (not 6.000.000)
        $v1 = PaymentRateVersion::where('payment_rate_id', $rate->id)->where('version_number', 1)->first();
        $this->assertNotNull($v1);
        $this->assertSame(500000, (int) $v1->base_amount);

        // Dry-run ADJUSTMENT
        $dry = PeriodTariffManager::applyVersionToBills($version, true);
        $this->assertSame(1, $dry['reopened_paid_count']);
        $this->assertSame(Bill::STATUS_PAID, $paidBill->fresh()->status);

        // Apply ADJUSTMENT
        $applied = PeriodTariffManager::applyVersionToBills($version, false);
        $this->assertSame(1, $applied['reopened_paid_count']);
        $this->assertSame(0, $applied['skipped_paid_count']);

        $fresh = $paidBill->fresh();
        $this->assertSame(Bill::STATUS_PARTIAL, $fresh->status);
        $this->assertSame(600000, (int) $fresh->amount);
        $this->assertSame(500000, (int) $fresh->paid_amount);
        $this->assertSame(100000, (int) $fresh->remaining_amount);
        $this->assertFalse((bool) $fresh->is_grandfathered);
        $this->assertNull($fresh->locked_at);

        // Verify original historical transaction is 100% preserved
        $this->assertSame('PAID', DB::table('transactions')->where('id', $origTxId)->value('status'));
        $this->assertSame(1, DB::table('transaction_details')->where('transaction_id', $origTxId)->where('bill_id', $paidBill->id)->count());
    }

    public function test_anti_overlap_delete_version_and_revert_clears_grandfathering_lock(): void
    {
        $rate = PaymentRate::create([
            'bill_type_id' => (string) Str::uuid(),
            'amount' => 500000,
            'type' => PaymentRate::TYPE_REGULAR,
        ]);

        // Create a future version Feb 2027, then create Jan 2027 -> Feb 2027 must be cleaned up (no overlap!)
        PeriodTariffManager::createVersion($rate, 202702, 6000000, 100000);
        $vJan = PeriodTariffManager::createVersion($rate, 202701, 500000, 100000);

        $activeFeb = PeriodTariffManager::resolveBreakdownForRate($rate->fresh(), 2, 2027);
        $this->assertSame(600000, $activeFeb['total_amount']);

        // Delete vJan -> baseline v1 should reopen cleanly
        PeriodTariffManager::deleteVersion($vJan);
        $afterDelete = PeriodTariffManager::resolveBreakdownForRate($rate->fresh(), 2, 2027);
        $this->assertSame(500000, $afterDelete['total_amount']);

        // Regression test (MySQL 1062): delete ALL active versions, then recreate -> must increment version_number past soft-deleted rows
        foreach (PaymentRateVersion::where('payment_rate_id', $rate->id)->get() as $v) {
            PeriodTariffManager::deleteVersion($v);
        }
        $vRecreated = PeriodTariffManager::createVersion($rate, 202701, 500000, 100000, PaymentRateVersion::POLICY_ADJUSTMENT);
        $this->assertGreaterThan(2, (int) $vRecreated->version_number);
        $this->assertSame(600000, PeriodTariffManager::resolveBreakdownForRate($rate->fresh(), 1, 2027)['total_amount']);

        // Fix 4: Reverting a grandfathered PAID bill to UNPAID clears is_grandfathered & locked_at
        $bill = Bill::create([
            'bill_type_id' => $rate->bill_type_id,
            'student_id' => (string) Str::uuid(),
            'classroom_id' => (string) Str::uuid(),
            'academic_year_id' => (string) Str::uuid(),
            'month' => 1,
            'year' => 2027,
            'amount' => 500000,
            'paid_amount' => 500000,
            'status' => Bill::STATUS_PAID,
            'is_grandfathered' => true,
            'locked_at' => now(),
        ]);

        $bill->update(['status' => Bill::STATUS_UNPAID, 'paid_amount' => 0]);
        $reverted = $bill->fresh();
        $this->assertFalse((bool) $reverted->is_grandfathered);
        $this->assertNull($reverted->locked_at);
    }
}
