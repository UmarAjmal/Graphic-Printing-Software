<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PendingPayment;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Supplier;
use Illuminate\Support\Facades\Auth;

class OpeningBalanceService
{
    public static function customerInvoiceNo(int $customerId): string
    {
        return 'OPB-'.str_pad((string) $customerId, 5, '0', STR_PAD_LEFT);
    }

    public static function supplierPurchaseNo(int $supplierId): string
    {
        return 'OPB-'.$supplierId;
    }

    /**
     * Create or update the dummy opening-balance invoice so POS, ledgers
     * and pending credit all see the same figure.
     */
    public function syncCustomer(Customer $customer, float $amount): void
    {
        $amount = round(max(0, $amount), 2);
        $invoiceNo = $this->uniqueCustomerInvoiceNo($customer);
        $sale = $this->findCustomerOpeningSale($customer, $invoiceNo);

        if ($amount <= 0) {
            if ($sale) {
                PendingPayment::where('sale_id', $sale->id)->delete();
                $sale->delete();
            }
            $customer->opening_balance = 0;
            $customer->save();

            return;
        }

        $payload = [
            'invoice_no' => $invoiceNo,
            'customer_id' => $customer->id,
            'user_id' => $sale?->user_id ?? Auth::id(),
            'sold_at' => $sale?->sold_at ?? now(),
            'invoice_date' => $sale
                ? ($sale->getAttributes()['invoice_date'] ?? now()->toDateString())
                : now()->toDateString(),
            'payment_type' => 'credit',
            'subtotal' => $amount,
            'discount_total' => 0,
            'tax_total' => 0,
            'utilities_charges' => 0,
            'other_charges' => 0,
            'bill_total' => $amount,
            'previous_balance' => 0,
            'grand_total' => $amount,
            'paid_amount' => 0,
            'current_balance' => $amount,
            'advance_used' => 0,
            'notes' => 'Opening Balance',
        ];

        if ($sale) {
            $sale->update($payload);
        } else {
            $sale = Sale::create($payload);
        }

        PendingPayment::updateOrCreate(
            [
                'sale_id' => $sale->id,
                'customer_id' => $customer->id,
            ],
            [
                'amount_due' => $amount,
                'amount' => $amount,
                'settled' => false,
                'note' => 'Opening Balance',
            ]
        );

        $customer->opening_balance = $amount;
        $customer->save();
    }

    public function syncSupplier(Supplier $supplier, float $amount): void
    {
        $amount = round(max(0, $amount), 2);
        $purchaseNo = $this->uniqueSupplierPurchaseNo($supplier);
        $purchase = $this->findSupplierOpeningPurchase($supplier, $purchaseNo);

        if ($amount <= 0) {
            if ($purchase) {
                PendingPayment::where('purchase_id', $purchase->id)->delete();
                $purchase->delete();
            }
            $supplier->opening_balance = 0;
            $supplier->save();

            return;
        }

        $payload = [
            'purchase_no' => $purchaseNo,
            'supplier_id' => $supplier->id,
            'user_id' => $purchase?->user_id ?? Auth::id(),
            'purchased_at' => $purchase?->purchased_at ?? now(),
            'subtotal' => $amount,
            'discount_total' => 0,
            'tax_total' => 0,
            'other_charges' => 0,
            'shipping_charges' => 0,
            'grand_total' => $amount,
            'status' => 'received',
            'notes' => 'Opening Balance',
        ];

        if ($purchase) {
            $purchase->update($payload);
        } else {
            $purchase = Purchase::create($payload);
        }

        // amount_due = what we still owe. amount stays 0 so historic
        // pendingPayments()->sum('amount') does not wipe the opening payable.
        PendingPayment::updateOrCreate(
            [
                'purchase_id' => $purchase->id,
                'supplier_id' => $supplier->id,
            ],
            [
                'amount_due' => $amount,
                'amount' => 0,
                'settled' => false,
                'is_prepayment' => false,
                'note' => 'Opening Balance',
            ]
        );

        $supplier->opening_balance = $amount;
        $supplier->save();
    }

    private function findCustomerOpeningSale(Customer $customer, string $invoiceNo): ?Sale
    {
        return Sale::where('customer_id', $customer->id)
            ->where(function ($q) use ($invoiceNo) {
                $q->where('invoice_no', $invoiceNo)
                    ->orWhere('notes', 'Opening Balance')
                    ->orWhere('invoice_no', 'like', 'OPB-%');
            })
            ->orderBy('id')
            ->first();
    }

    private function findSupplierOpeningPurchase(Supplier $supplier, string $purchaseNo): ?Purchase
    {
        return Purchase::where('supplier_id', $supplier->id)
            ->where(function ($q) use ($purchaseNo) {
                $q->where('purchase_no', $purchaseNo)
                    ->orWhere('notes', 'Opening Balance')
                    ->orWhere('purchase_no', 'like', 'OPB-%');
            })
            ->orderBy('id')
            ->first();
    }

    private function uniqueCustomerInvoiceNo(Customer $customer): string
    {
        $invoiceNo = self::customerInvoiceNo($customer->id);
        $taken = Sale::where('invoice_no', $invoiceNo)
            ->where(function ($q) use ($customer) {
                $q->whereNull('customer_id')->orWhere('customer_id', '!=', $customer->id);
            })
            ->exists();

        return $taken ? 'OPB-C'.$customer->id : $invoiceNo;
    }

    private function uniqueSupplierPurchaseNo(Supplier $supplier): string
    {
        $purchaseNo = self::supplierPurchaseNo($supplier->id);
        $taken = Purchase::where('purchase_no', $purchaseNo)
            ->where(function ($q) use ($supplier) {
                $q->whereNull('supplier_id')->orWhere('supplier_id', '!=', $supplier->id);
            })
            ->exists();

        return $taken ? 'OPB-S'.$supplier->id : $purchaseNo;
    }
}
