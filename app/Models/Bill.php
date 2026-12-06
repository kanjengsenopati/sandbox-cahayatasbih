<?php

namespace App\Models;

use App\Models\Traits\GeneralTrait;
use Carbon\Carbon;
use App\Traits\UuidTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Bill extends Model
{

    const STATUS_UNPAID = 'UNPAID';
    const STATUS_PAID = 'PAID';
    const STATUS_PARTIAL = 'PARTIAL';
    use HasFactory, UuidTrait, SoftDeletes, GeneralTrait;

    protected static function booted(): void
    {
        // Fix 4: Automatically clear grandfathering lock flags whenever a bill is reverted to UNPAID
        static::updating(function (Bill $bill) {
            if ($bill->status === self::STATUS_UNPAID && (int) ($bill->paid_amount ?? 0) === 0) {
                $bill->is_grandfathered = false;
                $bill->locked_at = null;
            }
        });
    }
    protected $fillable = [
        'bill_type_id',
        'student_id',
        'classroom_id',
        'academic_year_id',
        'month',
        'amount',
        'base_amount_snapshot',
        'extra_amount_snapshot',
        'paid_amount',
        'status',
        'is_grandfathered',
        'locked_at',
        'year',
        'payment_rate_item_id',
        'payment_rate_version_id',
    ];

    protected $casts = [
        'amount' => 'integer',
        'base_amount_snapshot' => 'integer',
        'extra_amount_snapshot' => 'integer',
        'paid_amount' => 'integer',
        'month' => 'integer',
        'is_grandfathered' => 'boolean',
        'locked_at' => 'datetime',
    ];

    protected $appends = [
        'translated_month',
        'translated_status',
        'remaining_amount',
        // 'paid_date',
        // 'payment_method',
    ];

    public static $monthOrder = [
        1 => 1,   // Januari
        2 => 2,   // Februari
        3 => 3,   // Maret
        4 => 4,   // April
        5 => 5,   // Mei
        6 => 6,   // Juni
        7 => 7,   // Juli
        8 => 8,   // Agustus
        9 => 9,   // September
        10 => 10, // Oktober
        11 => 11, // November
        12 => 12, // Desember
    ];

    public function billType()
    {
        return $this->belongsTo(BillType::class)->withTrashed();
    }

    public function student()
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function classroom()
    {
        return $this->belongsTo(Classroom::class)->withTrashed();
    }

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class)->withTrashed();
    }

    public function getTranslatedMonthAttribute()
    {
        $months = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $months[$this->month] ?? null; // Return the month name or null if month is invalid
    }

    // public function getTranslatedMonthAttribute()
    // {
    //     return Carbon::createFromFormat('m', $this->month)->translatedFormat('F');
    // }

    public function getTranslatedStatusAttribute()
    {
        if ($this->status == self::STATUS_UNPAID) {
            return 'Belum Lunas';
        }
        if ($this->status == self::STATUS_PARTIAL) {
            return 'Proses Bayar';
        }
        return 'Lunas';
    }

    public function transactionDetails()
    {
        return $this->hasMany(TransactionDetail::class)->withTrashed();
    }

    public function transactions()
    {
        return $this->hasManyThrough(Transaction::class, TransactionDetail::class, 'bill_id', 'id', 'id', 'transaction_id');
    }

    public function getPaidTransaction()
    {
        return $this->transactions()->where('status', Transaction::STATUS_PAID)->first();
    }

    public function getPaidDateAttribute()
    {
        return $this->getPaidTransaction() ? $this->getPaidTransaction()->paid_at : ($this->status == self::STATUS_PAID ? $this->updated_at : null);
    }

    public function getPaymentMethodAttribute()
    {
        return $this->getPaidTransaction() ? $this->getPaidTransaction()->paymentMethod?->name : ($this->status == self::STATUS_PAID ? 'TUNAI (MANUAL)' : null);
    }

    // get list bank for bill from bill type
    public function banks()
    {
        return $this->hasManyThrough(Bank::class, BillTypeBank::class, 'bill_type_id', 'id', 'bill_type_id', 'bank_id');
    }

    public function scopeHasSchool($query)
    {
        $admin = Auth::guard('web')->user() ?? Auth::user();
        if (!$admin || (method_exists($admin, 'isSuperAdmin') && $admin->isSuperAdmin()) || $admin->hasRole('Super Admin')) {
            return;
        }

        $schoolIds = method_exists($admin, 'getSchoolIds') ? $admin->getSchoolIds() : ($admin->adminSchool ? $admin->adminSchool->pluck('school_id')->toArray() : []);

        $query->whereHas('student', function ($query) use ($schoolIds) {
            $query->whereHas('classroom', function ($query) use ($schoolIds) {
                $query->whereIn('school_id', $schoolIds);
            });
        });
    }

    public function paymentRateItems()
    {
        return $this->belongsTo(PaymentRateItem::class, 'payment_rate_item_id');
    }

    public function paymentRateItem()
    {
        return $this->belongsTo(PaymentRateItem::class, 'payment_rate_item_id');
    }

    public function paymentRateVersion()
    {
        return $this->belongsTo(PaymentRateVersion::class, 'payment_rate_version_id')->withTrashed();
    }

    public function getPaidAmountAttribute($value)
    {
        return $value ?? 0;
    }

    public function getRemainingAmountAttribute()
    {
        return max(0, $this->amount - $this->paid_amount);
    }
}
