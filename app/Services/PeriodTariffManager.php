<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\PaymentRate;
use App\Models\PaymentRateVersion;
use App\Models\TariffAuditLog;
use App\Models\Transaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PeriodTariffManager
{
    public const INFLIGHT_TRANSACTION_STATUSES = [
        'PENDING',
        'PENDING_PAYMENT',
        'PENDING_CONFIRMATION',
    ];

    /**
     * Resolve effective tariff breakdown for a given PaymentRate and (year, month).
     * Backward-compatible: falls back to PaymentRateItem / PaymentRate::amount when no version exists.
     *
     * @return array{
     *     version_id: ?string,
     *     base_amount: int,
     *     extra_amount: int,
     *     total_amount: int,
     *     policy_mode: string,
     *     has_version: bool
     * }
     */
    public static function resolveBreakdownForRate(PaymentRate $rate, int $month, int $year): array
    {
        $ym = PaymentRateVersion::toYm($year, $month);

        $version = self::findActiveVersionForRate($rate, $ym);
        if ($version) {
            return [
                'version_id' => $version->id,
                'base_amount' => (int) $version->base_amount,
                'extra_amount' => (int) $version->extra_amount,
                'total_amount' => (int) $version->total_amount,
                'policy_mode' => (string) ($version->policy_mode ?: PaymentRateVersion::POLICY_GRANDFATHERED),
                'has_version' => true,
            ];
        }

        // Fallback to existing PaymentRateItem (exact month+year first, then month) or rate->amount
        $item = null;
        if ($rate->relationLoaded('paymentRateItems')) {
            $item = $rate->paymentRateItems->first(fn ($i) => (int) $i->month === $month && (int) $i->year === $year)
                ?? $rate->paymentRateItems->first(fn ($i) => (int) $i->month === $month);
        }

        $fallbackAmount = $item ? (int) $item->amount : (int) $rate->amount;

        return [
            'version_id' => null,
            'base_amount' => $fallbackAmount,
            'extra_amount' => 0,
            'total_amount' => $fallbackAmount,
            'policy_mode' => PaymentRateVersion::POLICY_GRANDFATHERED,
            'has_version' => false,
        ];
    }

    /**
     * Find the active PaymentRateVersion for a rate and YYYYMM key.
     */
    public static function findActiveVersionForRate(PaymentRate $rate, int $ym): ?PaymentRateVersion
    {
        if (!self::versionsTableReady()) {
            return null;
        }

        $versions = $rate->relationLoaded('versions')
            ? $rate->versions
            : PaymentRateVersion::where('payment_rate_id', $rate->id)
                ->orderByDesc('effective_from_ym')
                ->orderByDesc('version_number')
                ->get();

        // Pick latest version whose effective range covers $ym
        $matching = $versions
            ->filter(fn (PaymentRateVersion $v) => $v->appliesToYm($ym))
            ->sortByDesc(fn (PaymentRateVersion $v) => ($v->effective_from_ym * 1000) + $v->version_number)
            ->first();

        return $matching ?: null;
    }

    /**
     * Resolve the monthly base amount for a PaymentRate.
     * Note: For MONTHLY REGULAR rates, payment_rates.amount often stores the 12-month total (e.g. 6.000.000),
     * whereas the per-month tariff is stored in payment_rate_items.amount (e.g. 500.000).
     */
    public static function resolveMonthlyBaseAmount(PaymentRate $rate): int
    {
        $items = $rate->relationLoaded('paymentRateItems')
            ? $rate->paymentRateItems
            : $rate->paymentRateItems()->get();

        $positiveItem = $items
            ->filter(fn ($i) => (int) ($i->amount ?? 0) > 0)
            ->sortBy('month')
            ->first();

        if ($positiveItem) {
            return (int) $positiveItem->amount;
        }

        return (int) $rate->amount;
    }

    /**
     * Create a new effective-period version for a PaymentRate.
     * Automatically closes the previous open-ended version (effective_to_ym = previous month)
     * and cleans up any future conflicting versions (>= effectiveFromYm) so periods never overlap.
     */
    public static function createVersion(
        PaymentRate $rate,
        int $effectiveFromYm,
        int $baseAmount,
        int $extraAmount = 0,
        string $policyMode = PaymentRateVersion::POLICY_GRANDFATHERED,
        ?string $reason = null,
        ?string $actorId = null
    ): PaymentRateVersion {
        return DB::transaction(function () use ($rate, $effectiveFromYm, $baseAmount, $extraAmount, $policyMode, $reason, $actorId) {
            $existing = PaymentRateVersion::where('payment_rate_id', $rate->id)
                ->lockForUpdate()
                ->orderBy('effective_from_ym')
                ->orderBy('version_number')
                ->get();

            // Must include soft-deleted rows so version_number never collides with uq_payment_rate_versions_rate_ver
            $maxVersionEver = (int) (PaymentRateVersion::withTrashed()
                ->where('payment_rate_id', $rate->id)
                ->lockForUpdate()
                ->max('version_number') ?? 0);

            $nextVersionNumber = $maxVersionEver + 1;

            // If there are no active versions and effective_from_ym is mid-year (e.g. 202701),
            // seed baseline from academic year start using monthly base amount (NOT 12-month total).
            if ($existing->isEmpty()) {
                $ayStart = (int) ($rate->billType?->academicYear?->start_year ?? intdiv($effectiveFromYm, 100));
                $baselineFromYm = PaymentRateVersion::toYm($ayStart, 7);
                if ($baselineFromYm < $effectiveFromYm) {
                    $prevYm = self::decrementYm($effectiveFromYm);
                    $monthlyBase = self::resolveMonthlyBaseAmount($rate);
                    PaymentRateVersion::create([
                        'payment_rate_id' => $rate->id,
                        'version_number' => $nextVersionNumber,
                        'effective_from_ym' => $baselineFromYm,
                        'effective_to_ym' => $prevYm,
                        'base_amount' => $monthlyBase,
                        'extra_amount' => 0,
                        'total_amount' => $monthlyBase,
                        'policy_mode' => PaymentRateVersion::POLICY_GRANDFATHERED,
                        'reason' => 'Baseline tarif awal siklus (auto-seeded)',
                        'created_by' => $actorId,
                    ]);
                    $nextVersionNumber++;
                }
            } else {
                // Close any prior version whose effective_from_ym < new effective_from_ym
                // and soft-delete any overlapping future/same-start open versions (>= effectiveFromYm)
                $prevYm = self::decrementYm($effectiveFromYm);
                foreach ($existing as $prev) {
                    if ($prev->effective_from_ym < $effectiveFromYm && ($prev->effective_to_ym === null || $prev->effective_to_ym >= $effectiveFromYm)) {
                        $prev->effective_to_ym = $prevYm;
                        $prev->save();
                    } elseif ($prev->effective_from_ym >= $effectiveFromYm) {
                        $prev->delete();
                    }
                }
            }

            $totalAmount = max(0, $baseAmount + $extraAmount);

            $version = PaymentRateVersion::create([
                'payment_rate_id' => $rate->id,
                'version_number' => $nextVersionNumber,
                'effective_from_ym' => $effectiveFromYm,
                'effective_to_ym' => null,
                'base_amount' => $baseAmount,
                'extra_amount' => $extraAmount,
                'total_amount' => $totalAmount,
                'policy_mode' => $policyMode,
                'reason' => $reason,
                'created_by' => $actorId,
            ]);

            TariffAuditLog::create([
                'payment_rate_id' => $rate->id,
                'payment_rate_version_id' => $version->id,
                'action' => 'CREATE_VERSION',
                'is_dry_run' => false,
                'effective_from_ym' => $effectiveFromYm,
                'metadata' => [
                    'base_amount' => $baseAmount,
                    'extra_amount' => $extraAmount,
                    'total_amount' => $totalAmount,
                    'policy_mode' => $policyMode,
                    'reason' => $reason,
                ],
                'actor_id' => $actorId,
            ]);

            return $version;
        });
    }

    /**
     * Safely delete an erroneous or obsolete tariff version and re-open the preceding version if needed.
     */
    public static function deleteVersion(PaymentRateVersion $version, ?string $actorId = null): void
    {
        DB::transaction(function () use ($version, $actorId) {
            $rateId = $version->payment_rate_id;
            $deletedFromYm = (int) $version->effective_from_ym;
            $deletedToYm = $version->effective_to_ym;

            $version->delete();

            // Re-open the latest remaining version before the deleted one if it had no successor
            $remaining = PaymentRateVersion::where('payment_rate_id', $rateId)
                ->lockForUpdate()
                ->orderBy('effective_from_ym')
                ->orderBy('version_number')
                ->get();

            $latestBefore = $remaining->filter(fn ($v) => $v->effective_from_ym < $deletedFromYm)->last();
            $nextAfter = $remaining->first(fn ($v) => $v->effective_from_ym > $deletedFromYm);

            if ($latestBefore && !$nextAfter && $deletedToYm === null) {
                $latestBefore->effective_to_ym = null;
                $latestBefore->save();
            } elseif ($latestBefore && $nextAfter) {
                $latestBefore->effective_to_ym = self::decrementYm((int) $nextAfter->effective_from_ym);
                $latestBefore->save();
            }

            TariffAuditLog::create([
                'payment_rate_id' => $rateId,
                'payment_rate_version_id' => $version->id,
                'action' => 'DELETE_VERSION',
                'is_dry_run' => false,
                'effective_from_ym' => $deletedFromYm,
                'metadata' => [
                    'version_number' => $version->version_number,
                    'total_amount' => (int) $version->total_amount,
                ],
                'actor_id' => $actorId,
            ]);
        });
    }

    /**
     * Safely apply a PaymentRateVersion to existing bills starting from effective_from_ym.
     *
     * Rules enforced:
     * 1. Under POLICY_GRANDFATHERED: PAID bills are NEVER downgraded; instead locked (is_grandfathered = true).
     * 2. Under POLICY_ADJUSTMENT: PAID bills whose paid_amount < total_amount are reopened to PARTIAL
     *    (amount = total_amount, paid_amount untouched) while preserving 100% of historical transactions/receipts.
     * 3. In-flight transactions (PENDING / PENDING_PAYMENT / PENDING_CONFIRMATION) are skipped (cutover guard).
     * 4. PARTIAL bills are skipped to preserve already-agreed installment balances.
     * 5. Only UNPAID bills >= effective_from_ym (and <= effective_to_ym if set) are updated atomically.
     *
     * @return array{
     *     is_dry_run: bool,
     *     policy_mode: string,
     *     effective_from_ym: int,
     *     updated_unpaid_count: int,
     *     reopened_paid_count: int,
     *     skipped_paid_count: int,
     *     skipped_inflight_count: int,
     *     skipped_partial_count: int,
     *     total_scanned: int
     * }
     */
    public static function applyVersionToBills(
        PaymentRateVersion $version,
        bool $dryRun = true,
        ?string $actorId = null,
        ?string $policyOverride = null
    ): array {
        $lock = Cache::lock('tariff_apply_' . $version->payment_rate_id, 120);
        if (!$lock->get()) {
            throw new \RuntimeException('Proses penerapan versi tarif untuk tarif ini sedang berjalan. Silakan coba beberapa saat lagi.');
        }

        try {
            return DB::transaction(function () use ($version, $dryRun, $actorId, $policyOverride) {
                $effectivePolicy = in_array($policyOverride, [PaymentRateVersion::POLICY_GRANDFATHERED, PaymentRateVersion::POLICY_ADJUSTMENT], true)
                    ? $policyOverride
                    : ($version->policy_mode ?: PaymentRateVersion::POLICY_GRANDFATHERED);

                $rate = PaymentRate::with(['paymentRateItems'])->findOrFail($version->payment_rate_id);
                $rateItemIds = $rate->paymentRateItems->pluck('id')->toArray();

                $billsQuery = Bill::where('bill_type_id', $rate->bill_type_id)
                    ->whereNull('deleted_at');

                if (!empty($rateItemIds)) {
                    $billsQuery->where(function ($q) use ($rateItemIds) {
                        $q->whereIn('payment_rate_item_id', $rateItemIds)
                            ->orWhereNull('payment_rate_item_id');
                    });
                }

                if (!$dryRun) {
                    $billsQuery->lockForUpdate();
                }

                $candidateBills = $billsQuery->get()->filter(function (Bill $bill) use ($version) {
                    $year = (int) ($bill->year ?? 0);
                    $month = (int) ($bill->month ?? 0);
                    if ($year <= 0 || $month < 1 || $month > 12) {
                        return false;
                    }
                    $ym = PaymentRateVersion::toYm($year, $month);
                    return $version->appliesToYm($ym);
                });

                // Find bill IDs tied to in-flight transfer/payment transactions (cutover guard)
                $candidateIds = $candidateBills->pluck('id')->all();
                $inflightBillIds = [];
                if (!empty($candidateIds)) {
                    $inflightBillIds = DB::table('transaction_details')
                        ->join('transactions', 'transactions.id', '=', 'transaction_details.transaction_id')
                        ->whereIn('transaction_details.bill_id', $candidateIds)
                        ->whereNull('transaction_details.deleted_at')
                        ->whereNull('transactions.deleted_at')
                        ->whereIn('transactions.status', self::INFLIGHT_TRANSACTION_STATUSES)
                        ->pluck('transaction_details.bill_id')
                        ->unique()
                        ->flip()
                        ->all();
                }

                $updatedUnpaid = 0;
                $reopenedPaid = 0;
                $skippedPaid = 0;
                $skippedInflight = 0;
                $skippedPartial = 0;
                $now = now();

                foreach ($candidateBills as $bill) {
                    // 1. Handle PAID bills based on effective policy (GRANDFATHERED vs ADJUSTMENT)
                    $isPaidBill = ($bill->status === Bill::STATUS_PAID)
                        || ((int) $bill->paid_amount >= (int) $bill->amount && (int) $bill->amount > 0);

                    if ($isPaidBill) {
                        if ($effectivePolicy === PaymentRateVersion::POLICY_ADJUSTMENT && (int) $bill->paid_amount < (int) $version->total_amount) {
                            // Opsi D (ADJUSTMENT): Reopen PAID -> PARTIAL while preserving 100% of paid_amount & transactions/receipts
                            $reopenedPaid++;
                            if (!$dryRun) {
                                $bill->amount = (int) $version->total_amount;
                                $bill->base_amount_snapshot = (int) $version->base_amount;
                                $bill->extra_amount_snapshot = (int) $version->extra_amount;
                                $bill->status = Bill::STATUS_PARTIAL;
                                $bill->is_grandfathered = false;
                                $bill->locked_at = null;
                                $bill->payment_rate_version_id = $version->id;
                                $bill->save();
                            }
                            continue;
                        }

                        // GRANDFATHERED (or already paid >= new total_amount): immutable amount & status
                        $skippedPaid++;
                        if (!$dryRun && $effectivePolicy === PaymentRateVersion::POLICY_GRANDFATHERED && !$bill->is_grandfathered) {
                            $bill->is_grandfathered = true;
                            $bill->base_amount_snapshot = $bill->base_amount_snapshot ?? (int) $bill->amount;
                            $bill->extra_amount_snapshot = $bill->extra_amount_snapshot ?? 0;
                            $bill->locked_at = $bill->locked_at ?? $now;
                            $bill->save();
                        }
                        continue;
                    }

                    // 2. Cutover guard: skip bills with in-flight PENDING transactions
                    if (isset($inflightBillIds[$bill->id])) {
                        $skippedInflight++;
                        continue;
                    }

                    // 3. Protect PARTIAL bills from silent amount mutation
                    if ($bill->status === Bill::STATUS_PARTIAL || (int) $bill->paid_amount > 0) {
                        $skippedPartial++;
                        continue;
                    }

                    // 4. Safe update for UNPAID bills
                    $needsUpdate = (int) $bill->amount !== (int) $version->total_amount
                        || $bill->payment_rate_version_id !== $version->id
                        || (int) ($bill->extra_amount_snapshot ?? 0) !== (int) $version->extra_amount;

                    if ($needsUpdate) {
                        $updatedUnpaid++;
                        if (!$dryRun) {
                            $bill->amount = (int) $version->total_amount;
                            $bill->base_amount_snapshot = (int) $version->base_amount;
                            $bill->extra_amount_snapshot = (int) $version->extra_amount;
                            $bill->payment_rate_version_id = $version->id;
                            $bill->save();
                        }
                    }
                }

                $summary = [
                    'is_dry_run' => $dryRun,
                    'policy_mode' => $effectivePolicy,
                    'effective_from_ym' => (int) $version->effective_from_ym,
                    'updated_unpaid_count' => $updatedUnpaid,
                    'reopened_paid_count' => $reopenedPaid,
                    'skipped_paid_count' => $skippedPaid,
                    'skipped_inflight_count' => $skippedInflight,
                    'skipped_partial_count' => $skippedPartial,
                    'total_scanned' => $candidateBills->count(),
                ];

                TariffAuditLog::create([
                    'payment_rate_id' => $version->payment_rate_id,
                    'payment_rate_version_id' => $version->id,
                    'action' => $dryRun ? 'DRY_RUN' : 'APPLY_VERSION',
                    'is_dry_run' => $dryRun,
                    'effective_from_ym' => (int) $version->effective_from_ym,
                    'updated_unpaid_count' => $updatedUnpaid,
                    'skipped_paid_count' => $skippedPaid,
                    'skipped_inflight_count' => $skippedInflight,
                    'skipped_partial_count' => $skippedPartial,
                    'metadata' => [
                        'policy_mode' => $effectivePolicy,
                        'reopened_paid_count' => $reopenedPaid,
                        'total_scanned' => $candidateBills->count(),
                        'base_amount' => (int) $version->base_amount,
                        'extra_amount' => (int) $version->extra_amount,
                        'total_amount' => (int) $version->total_amount,
                    ],
                    'actor_id' => $actorId,
                ]);

                if (!$dryRun) {
                    try {
                        Cache::forget('preloaded_payment_rates');
                    } catch (\Throwable $e) {
                    }
                }

                return $summary;
            });
        } finally {
            $lock->release();
        }
    }

    public static function decrementYm(int $ym): int
    {
        $year = intdiv($ym, 100);
        $month = $ym % 100;
        if ($month <= 1) {
            return (($year - 1) * 100) + 12;
        }
        return ($year * 100) + ($month - 1);
    }

    private static function versionsTableReady(): bool
    {
        static $checked = null;
        if ($checked !== null) {
            return $checked;
        }

        try {
            $checked = Schema::hasTable('payment_rate_versions');
        } catch (\Throwable $e) {
            $checked = false;
        }

        return $checked;
    }
}
