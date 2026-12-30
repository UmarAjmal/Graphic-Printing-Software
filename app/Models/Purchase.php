<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class Purchase extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_no',
        'supplier_id',
        'user_id',
        'purchased_at',
        'expected_date',
        'subtotal',
        'discount_total',
        'tax_total',
        'other_charges',
        'shipping_charges',
        'grand_total',
        'status',
        'notes',
    ];

    protected $casts = [
        'purchased_at' => 'datetime',
        'expected_date' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_total' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'other_charges' => 'decimal:2',
        'shipping_charges' => 'decimal:2',
        'grand_total' => 'decimal:2',
    ];

    /**
     * Get the supplier that owns the purchase.
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the user that created the purchase.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the purchase items for the purchase.
     */
    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * Alias for purchaseItems to match frontend expectations
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /**
     * Generate next purchase number
     */
    public static function generatePurchaseNumber(): string
    {
        return DB::transaction(function () {
            $lastPurchase = static::where('purchase_no', 'like', 'PUR-%')
                ->orderByRaw('CAST(SUBSTRING(purchase_no, 5) AS UNSIGNED) DESC')
                ->lockForUpdate()
                ->first();

            $nextNumber = $lastPurchase ? ((int) substr($lastPurchase->purchase_no, 4) + 1) : 1;

            do {
                $purchaseNo = 'PUR-'.str_pad((string) $nextNumber, 7, '0', STR_PAD_LEFT);
                $nextNumber++;
            } while (static::where('purchase_no', $purchaseNo)->exists());

            return $purchaseNo;
        });
    }

    public function scopeNotCancelled($query)
    {
        return $query->where('status', '!=', 'cancelled');
    }

    public function scopeTrading($query)
    {
        return $query->where('purchase_no', 'not like', 'OPB-%');
    }

    public function scopePurchasedBetween($query, $start, $end)
    {
        return $query->whereBetween('purchased_at', [$start, $end]);
    }
}