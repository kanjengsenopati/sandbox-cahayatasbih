<?php

namespace App\Models;

use App\Traits\UuidTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TariffAuditLog extends Model
{
    use HasFactory, UuidTrait;

    protected $fillable = [
        'payment_rate_id',
        'payment_rate_version_id',
        'action',
        'is_dry_run',
        'effective_from_ym',
        'updated_unpaid_count',
        'skipped_paid_count',
        'skipped_inflight_count',
        'skipped_partial_count',
        'metadata',
        'actor_id',
    ];

    protected $casts = [
        'is_dry_run' => 'boolean',
        'effective_from_ym' => 'integer',
        'updated_unpaid_count' => 'integer',
        'skipped_paid_count' => 'integer',
        'skipped_inflight_count' => 'integer',
        'skipped_partial_count' => 'integer',
        'metadata' => 'array',
    ];

    public function paymentRate()
    {
        return $this->belongsTo(PaymentRate::class)->withTrashed();
    }

    public function version()
    {
        return $this->belongsTo(PaymentRateVersion::class, 'payment_rate_version_id')->withTrashed();
    }
}
