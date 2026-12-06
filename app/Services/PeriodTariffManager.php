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
     * Create a new effective-period version for a PaymentRate.
     * Automatically closes the previous open-ended version (effective_to_ym = previous month)
     * so periods remain strictly contiguous without overlap.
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

            $nextVersionNumber = ($existing->max('version_number') ?? 0) + 1;

            // If this is the first version and effective_from_ym is mid-year (e.g. 202701),
            // seed v1 baseline from academic year start so historical months stay documented.
            if ($existing->isEmpty()) {
                $ayStart = (int) ($rate->billType?->academicYear?->start_year ?? intdiv($effectiveFromYm, 100));
                $baselineFromYm = PaymentRateVersion::toYm($ayStart, 7);
                if ($baselineFromYm < $effectiveFromYm) {
                    $prevYm = self::decrementYm($effectiveFromYm);
                    PaymentRateVersion::create([
                        'payment_rate_id' => $rate->id,
                        'version_number' => 1,
                        'effective_from_ym' => $baselineFromYm,
                        'effective_to_ym' => $prevYm,
                        'base_amount' => (int) $rate->amount,
                        'extra_amount' => 0,
                        'total_amount' => (int) $rate->amount,
                        'policy_mode' => PaymentRateVersion::POLICY_GRANDFATHERED,
                        'reason' => 'Baseline tarif awal siklus (auto-seeded)',
                        'created_by' => $actorId,
                    ]);
                    $nextVersionNumber = 2;
                }
            } else {
                // Close any prior open-ended version whose effective_from_ym < new effective_from_ym
                $prevYm = self::decrementYm($effectiveFromYm);
                foreach ($existing as $prev) {
                    if ($prev->effective_from_ym < $effectiveFromYm && ($prev->effective_to_ym === null || $prev->effective_to_ym >= $effectiveFromYm)) {
                        $prev->effective_to_ym = $prevYm;
                        $prev->save();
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
     * Safely apply a PaymentRateVersion to existing bills starting from effective_from_ym.
     *
     * Rules enforced:
     * 1. PAID bills are NEVER downgraded to PARTIAL under GRANDFATHERED policy; instead they are locked (is_grandfathered = true).
     * 2. In-flight transactions (PENDING / PENDING_PAYMENT / PENDING_CONFIRMATION) are skipped (cutover guard).
     * 3. PARTIAL bills are skipped to preserve already-agreed installment balances.
     * 4. Only UNPAID bills >= effective_from_ym (and <= effective_to_ym if set) are updated atomically.
     *
     * @return array{
     *     is_dry_run: bool,
     *     effective_from_ym: int,
     *     updated_unpaid_count: int,
     *     skipped_paid_count: int,
     *     skipped_inflight_count: int,
     *     skipped_partial_count: int,
     *     total_scanned: int
     * }
     */
    public static function applyVersionToBills(
        PaymentRateVersion $version,
        bool $dryRun = true,
        ?string $actorId = null
    ): array {
        $lock = Cache::lock('tariff_apply_' . $version->payment_rate_id, 120);
        if (!$lock->get()) {
            throw new \RuntimeException('Proses penerapan versi tarif untuk tarif ini sedang berjalan. Silakan coba beberapa saat lagi.');
        }

        try {
            return DB::transaction(function () use ($version, $dryRun, $actorId) {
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
                $skippedPaid = 0;
                $skippedInflight = 0;
                $skippedPartial = 0;
                $now = now();

                foreach ($candidateBills as $bill) {
                    // 1. Protect PAID bills (Grandfathering: immutable amount & status)
                    if ($bill->status === Bill::STATUS_PAID || ((int) $bill->paid_amount >= (int) $bill->amount && (int) $bill->amount > 0)) {
                        $skippedPaid++;
                        if (!$dryRun && $version->policy_mode === PaymentRateVersion::POLICY_GRANDFATHERED && !$bill->is_grandfathered) {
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
                    'effective_from_ym' => (int) $version->effective_from_ym,
                    'updated_unpaid_count' => $updatedUnpaid,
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
