<?php

namespace App\Models;

use App\Traits\UuidTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class PaymentRateVersion extends Model
{
    use HasFactory, UuidTrait, SoftDeletes;

    public const POLICY_GRANDFATHERED = 'GRANDFATHERED';
    public const POLICY_ADJUSTMENT = 'ADJUSTMENT';

    protected $fillable = [
        'payment_rate_id',
        'version_number',
        'effective_from_ym',
        'effective_to_ym',
        'base_amount',
        'extra_amount',
        'total_amount',
        'policy_mode',
        'reason',
        'created_by',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'effective_from_ym' => 'integer',
        'effective_to_ym' => 'integer',
        'base_amount' => 'integer',
        'extra_amount' => 'integer',
        'total_amount' => 'integer',
    ];

    protected static function booted(): void
    {
        $flush = function () {
            try {
                Cache::forget('preloaded_payment_rates');
                Cache::forget('preloaded_payment_rate_versions');
            } catch (\Throwable $e) {
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function paymentRate()
    {
        return $this->belongsTo(PaymentRate::class)->withTrashed();
    }

    public static function toYm(int $year, int $month): int
    {
        return ($year * 100) + $month;
    }

    public function appliesToYm(int $ym): bool
    {
        if ($ym < $this->effective_from_ym) {
            return false;
        }

        if ($this->effective_to_ym !== null && $ym > $this->effective_to_ym) {
            return false;
        }

        return true;
    }

    public function getEffectiveFromLabelAttribute(): string
    {
        return self::formatYmLabel($this->effective_from_ym);
    }

    public function getEffectiveToLabelAttribute(): string
    {
        return $this->effective_to_ym ? self::formatYmLabel($this->effective_to_ym) : 'Seterusnya';
    }

    public static function formatYmLabel(int $ym): string
    {
        $year = intdiv($ym, 100);
        $month = $ym % 100;
        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        return ($months[$month] ?? sprintf('%02d', $month)) . ' ' . $year;
    }
}
