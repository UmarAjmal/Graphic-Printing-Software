<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Quotation extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CONVERTED = 'converted';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'quotation_no',
        'customer_id',
        'user_id',
        'sale_id',
        'quoted_at',
        'valid_until',
        'subtotal',
        'discount_total',
        'tax_total',
        'bill_total',
        'grand_total',
        'status',
        'custom_customer_name',
        'notes',
        'system_description',
    ];

    protected $casts = [
        'quoted_at' => 'datetime',
        'valid_until' => 'date',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'bill_total' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    protected $appends = [
        'invoice_no',
        'invoice_number',
        'invoice_date',
        'sold_at',
        'payment_type',
        'paid_amount',
        'previous_balance',
        'advance_used',
        'utilities_charges',
        'other_charges',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function saleItems(): HasMany
    {
        return $this->items();
    }

    public function getInvoiceNoAttribute(): string
    {
        return (string) ($this->attributes['quotation_no'] ?? '');
    }

    public function getInvoiceNumberAttribute(): string
    {
        return $this->invoice_no;
    }

    public function getInvoiceDateAttribute()
    {
        return $this->quoted_at;
    }

    public function getSoldAtAttribute()
    {
        return $this->quoted_at;
    }

    public function getPaymentTypeAttribute(): string
    {
        return 'quotation';
    }

    public function getPaidAmountAttribute(): float
    {
        return 0;
    }

    public function getPreviousBalanceAttribute(): float
    {
        return 0;
    }

    public function getAdvanceUsedAttribute(): float
    {
        return 0;
    }

    public function getUtilitiesChargesAttribute(): float
    {
        return 0;
    }

    public function getOtherChargesAttribute(): float
    {
        return 0;
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public static function generateNumber(): string
    {
        $prefix = 'QOT-';

        return DB::transaction(function () use ($prefix) {
            $last = static::where('quotation_no', 'like', $prefix.'%')
                ->orderByRaw('CAST(SUBSTR(quotation_no, ?) AS INTEGER) DESC', [strlen($prefix) + 1])
                ->lockForUpdate()
                ->first();

            $nextNumber = $last
                ? ((int) ltrim(substr($last->quotation_no, strlen($prefix)), '0') ?: 0) + 1
                : 1;

            do {
                $number = $prefix.str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
                $nextNumber++;
            } while (static::where('quotation_no', $number)->exists());

            return $number;
        });
    }

    public function markConverted(Sale $sale): void
    {
        $this->update([
            'status' => self::STATUS_CONVERTED,
            'sale_id' => $sale->id,
        ]);
    }
}
