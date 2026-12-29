<?php

namespace App\Services\Reports;

use App\Models\Customer;
use App\Models\CustomerAdvance;
use App\Models\CustomerCreditPayment;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PartyLedgerService
{
    /**
     * Customer ledger for one party.
     * Debit = they owe us (invoices, refunds paid to them).
     * Credit = they paid us (till cash, on-account, advances, returns).
     */
    public function customerLedger(Customer $customer, Carbon $from, Carbon $to): array
    {
        $opening = $this->customerBalanceBefore($customer->id, $from);
        $transactions = collect();

        $transactions->push([
            'date' => $from->copy()->subSecond(),
            'type' => 'opening_balance',
            'description' => 'Opening Balance',
            'debit' => $opening > 0 ? $opening : 0,
            'credit' => $opening < 0 ? abs($opening) : 0,
            'balance' => $opening,
            'voucher_no' => 'B/F',
        ]);

        $sales = Sale::where('customer_id', $customer->id)
            ->whereBetween('sold_at', [$from, $to])
            ->orderBy('sold_at')
            ->get();

        foreach ($sales as $sale) {
            $isOpb = str_starts_with((string) $sale->invoice_no, 'OPB-');
            $cashPaid = $sale->tillPaidAmount();
            $due = (float) $sale->bill_total - (float) $sale->paid_amount;
            $desc = $isOpb ? 'Opening Balance' : 'Sale Invoice';
            if (!$isOpb && $cashPaid > 0) {
                $desc .= ' (Cash '.number_format($cashPaid, 0).' / Due '.number_format(max(0, $due), 0).')';
            }

            $transactions->push([
                'date' => $sale->sold_at,
                'type' => 'sale',
                'description' => $desc,
                'debit' => (float) $sale->bill_total,
                'credit' => $cashPaid,
                'voucher_no' => $sale->invoice_no,
            ]);
        }

        $returns = SaleReturn::whereHas('sale', fn ($q) => $q->where('customer_id', $customer->id))
            ->whereBetween('returned_at', [$from, $to])
            ->orderBy('returned_at')
            ->get();

        foreach ($returns as $ret) {
            $transactions->push([
                'date' => $ret->returned_at,
                'type' => 'return',
                'description' => 'Sales Return',
                'debit' => 0,
                'credit' => abs((float) $ret->grand_total),
                'voucher_no' => $ret->return_no ?? '-',
            ]);
        }

        $payments = Payment::where('customer_id', $customer->id)
            ->whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('payment_date')
            ->get();

        foreach ($payments as $pay) {
            // Checkout cash/bank is already credited on the sale row via tillPaidAmount().
            if ($pay->sale_id) {
                continue;
            }

            $isReceived = $pay->type === 'received';
            $desc = $isReceived ? 'Cash Received' : 'Cash Paid / Refund';
            if ($pay->note) {
                $desc .= ' - '.$pay->note;
            }

            $sortDate = $pay->created_at && $pay->created_at->isSameDay($pay->payment_date)
                ? $pay->created_at
                : Carbon::parse($pay->payment_date)->endOfDay();

            $transactions->push([
                'date' => $sortDate,
                'type' => 'payment',
                'description' => $desc,
                'debit' => $isReceived ? 0 : (float) $pay->amount,
                'credit' => $isReceived ? (float) $pay->amount : 0,
                'voucher_no' => 'PAY-'.$pay->id,
            ]);
        }

        if (Schema::hasTable('customer_credit_payments')) {
            $creditPayments = CustomerCreditPayment::where('customer_id', $customer->id)
                ->whereBetween('created_at', [$from, $to])
                ->orderBy('created_at')
                ->get();

            foreach ($creditPayments as $cPay) {
                $desc = 'Payment Received';
                if ($cPay->note) {
                    $desc .= ' - '.$cPay->note;
                }
                $transactions->push([
                    'date' => $cPay->created_at,
                    'type' => 'payment',
                    'description' => $desc,
                    'debit' => 0,
                    'credit' => (float) $cPay->amount,
                    'voucher_no' => 'CRP-'.$cPay->id,
                ]);
            }
        }

        $advances = CustomerAdvance::where('customer_id', $customer->id)
            ->where('amount', '>', 0)
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at')
            ->get();

        foreach ($advances as $adv) {
            $transactions->push([
                'date' => $adv->created_at,
                'type' => 'advance',
                'description' => 'Advance Received',
                'debit' => 0,
                'credit' => (float) $adv->amount,
                'voucher_no' => 'ADV-'.$adv->id,
            ]);
        }

        $sorted = $transactions->sort(function ($a, $b) {
            $dateA = $a['date'] instanceof Carbon ? $a['date']->timestamp : strtotime((string) $a['date']);
            $dateB = $b['date'] instanceof Carbon ? $b['date']->timestamp : strtotime((string) $b['date']);
            if ($dateA === $dateB) {
                return strcmp((string) $a['voucher_no'], (string) $b['voucher_no']);
            }

            return $dateA <=> $dateB;
        })->values();

        $running = 0;
        $final = $sorted->map(function ($item) use (&$running) {
            if ($item['type'] === 'opening_balance') {
                $running = $item['balance'];
            } else {
                $running = $running + $item['debit'] - $item['credit'];
                $item['balance'] = $running;
            }
            $item['formatted_date'] = $item['date'] instanceof Carbon
                ? $item['date']->format('Y-m-d')
                : Carbon::parse($item['date'])->format('Y-m-d');

            return $item;
        });

        return [
            'customer' => $customer,
            'transactions' => $final,
            'totals' => [
                'debit' => $final->where('type', '!=', 'opening_balance')->sum('debit'),
                'credit' => $final->where('type', '!=', 'opening_balance')->sum('credit'),
                'closing_balance' => $running,
            ],
        ];
    }

    /**
     * Supplier ledger. Positive balance = we owe the supplier.
     */
    public function supplierLedger(Supplier $supplier, Carbon $from, Carbon $to): array
    {
        $opening = $this->supplierBalanceBefore($supplier->id, $from);
        $ledger = [];
        $balance = $opening;

        $ledger[] = [
            'date' => $from->copy()->subSecond(),
            'description' => 'Opening Balance (B/F)',
            'purchase_amount' => 0,
            'payment' => 0,
            'prepayment' => 0,
            'balance' => $opening,
        ];

        $purchases = Purchase::where('supplier_id', $supplier->id)
            ->notCancelled()
            ->whereBetween('purchased_at', [$from, $to])
            ->orderBy('purchased_at')
            ->get();

        $payments = Payment::where('supplier_id', $supplier->id)
            ->whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('payment_date')
            ->get();

        $rows = collect();
        foreach ($purchases as $purchase) {
            $rows->push(['date' => $purchase->purchased_at, 'type' => 'purchase', 'data' => $purchase]);
        }
        foreach ($payments as $payment) {
            $paymentDate = Carbon::parse($payment->payment_date);
            $sortDate = $payment->created_at
                ? $paymentDate->copy()->setTime(
                    $payment->created_at->hour,
                    $payment->created_at->minute,
                    $payment->created_at->second
                )
                : $paymentDate;
            $rows->push(['date' => $sortDate, 'type' => 'payment', 'data' => $payment]);
        }

        foreach ($rows->sortBy('date') as $row) {
            $entry = [
                'date' => $row['date'],
                'description' => '',
                'purchase_amount' => 0,
                'payment' => 0,
                'prepayment' => 0,
                'balance' => 0,
            ];

            if ($row['type'] === 'purchase') {
                $purchase = $row['data'];
                $isOpb = str_starts_with((string) $purchase->purchase_no, 'OPB-')
                    || $purchase->notes === 'Opening Balance';
                $entry['description'] = $isOpb
                    ? 'Opening Balance'
                    : 'Purchase Invoice #'.$purchase->purchase_no;
                $entry['purchase_amount'] = (float) $purchase->grand_total;
                $balance += (float) $purchase->grand_total;
            } else {
                $payment = $row['data'];
                if ($payment->type === 'paid') {
                    $entry['description'] = 'Payment'.($payment->note ? ' - '.$payment->note : '');
                    $entry['payment'] = (float) $payment->amount;
                    $balance -= (float) $payment->amount;
                } else {
                    $entry['description'] = 'Refund / Charge'.($payment->note ? ' - '.$payment->note : '');
                    $entry['purchase_amount'] = (float) $payment->amount;
                    $balance += (float) $payment->amount;
                }
            }

            $entry['balance'] = $balance;
            $ledger[] = $entry;
        }

        return [
            'supplier' => $supplier,
            'ledger' => $ledger,
            'summary' => [
                'total_purchases' => $purchases->sum('grand_total'),
                'total_payments' => $payments->where('type', 'paid')->sum('amount'),
                'total_prepayments' => 0,
                'balance' => $balance,
            ],
        ];
    }

    public function customerBalancesAsOf(?Carbon $asOf = null): Collection
    {
        $asOf = $asOf ?: now();
        $customers = Customer::query()->orderBy('name')->get(['id', 'name', 'phone']);
        $sales = $this->salesTotals(null, $asOf);
        $returns = $this->returnTotals(null, $asOf);
        $till = $this->tillPaidTotals(null, $asOf);
        $payments = $this->onAccountPaymentTotals('customer_id', null, $asOf);
        $advances = $this->advanceTotals(null, $asOf);
        $creditPays = $this->creditPaymentTotals(null, $asOf);

        return $customers->map(function (Customer $customer) use ($sales, $returns, $till, $payments, $advances, $creditPays) {
            $id = $customer->id;
            $pay = $payments->get($id, ['received' => 0, 'paid' => 0]);
            $balance = ($sales[$id] ?? 0)
                - ($till[$id] ?? 0)
                - ($returns[$id] ?? 0)
                - ($pay['received'] ?? 0)
                - ($advances[$id] ?? 0)
                - ($creditPays[$id] ?? 0)
                + ($pay['paid'] ?? 0);

            return [
                'id' => $id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'balance' => round($balance, 2),
            ];
        });
    }

    public function supplierBalancesAsOf(?Carbon $asOf = null): Collection
    {
        $asOf = $asOf ?: now();
        $suppliers = Supplier::query()->orderBy('name')->get(['id', 'name', 'phone']);
        $purchases = $this->purchaseTotals(null, $asOf);
        $payments = $this->onAccountPaymentTotals('supplier_id', null, $asOf);

        return $suppliers->map(function (Supplier $supplier) use ($purchases, $payments) {
            $id = $supplier->id;
            $pay = $payments->get($id, ['received' => 0, 'paid' => 0]);
            $balance = ($purchases[$id] ?? 0) - ($pay['paid'] ?? 0) + ($pay['received'] ?? 0);

            return [
                'id' => $id,
                'name' => $supplier->name,
                'phone' => $supplier->phone,
                'balance' => round($balance, 2),
            ];
        });
    }

    /**
     * Age outstanding customer invoices using FIFO against on-account receipts.
     */
    public function receivablesAging(?Carbon $asOf = null): Collection
    {
        $asOf = $asOf ?: now();
        $balances = $this->customerBalancesAsOf($asOf)->keyBy('id');

        $invoices = Sale::query()
            ->whereNotNull('customer_id')
            ->where('sold_at', '<=', $asOf)
            ->get(['id', 'customer_id', 'sold_at', 'bill_total', 'paid_amount', 'advance_used']);

        $returnsBySale = SaleReturn::query()
            ->where('returned_at', '<=', $asOf)
            ->selectRaw('sale_id, SUM(ABS(grand_total)) as returned')
            ->groupBy('sale_id')
            ->pluck('returned', 'sale_id');

        $outstandingByCustomer = [];
        foreach ($invoices as $sale) {
            $net = (float) $sale->bill_total
                - $sale->tillPaidAmount()
                - (float) ($returnsBySale[$sale->id] ?? 0);
            if ($net <= 0.009) {
                continue;
            }
            $days = $sale->sold_at ? $sale->sold_at->diffInDays($asOf) : 0;
            $bucket = $this->agingBucket($days);
            $outstandingByCustomer[$sale->customer_id][$bucket] = ($outstandingByCustomer[$sale->customer_id][$bucket] ?? 0) + $net;
        }

        return $balances->map(function ($row) use ($outstandingByCustomer) {
            $aging = $outstandingByCustomer[$row['id']] ?? [];
            $current = round($aging['current'] ?? 0, 2);
            $d30 = round($aging['days_31_60'] ?? 0, 2);
            $d60 = round($aging['days_61_90'] ?? 0, 2);
            $d90 = round($aging['days_90_plus'] ?? 0, 2);
            $aged = $current + $d30 + $d60 + $d90;

            if ($row['balance'] <= 0) {
                return array_merge($row, [
                    'current' => 0,
                    'days_31_60' => 0,
                    'days_61_90' => 0,
                    'days_90_plus' => 0,
                ]);
            }

            if ($aged <= 0) {
                return array_merge($row, [
                    'current' => $row['balance'],
                    'days_31_60' => 0,
                    'days_61_90' => 0,
                    'days_90_plus' => 0,
                ]);
            }

            $scale = min(1, $row['balance'] / $aged);

            return array_merge($row, [
                'current' => round($current * $scale, 2),
                'days_31_60' => round($d30 * $scale, 2),
                'days_61_90' => round($d60 * $scale, 2),
                'days_90_plus' => round($d90 * $scale, 2),
            ]);
        })->values();
    }

    public function payablesAging(?Carbon $asOf = null): Collection
    {
        $asOf = $asOf ?: now();
        $balances = $this->supplierBalancesAsOf($asOf)->keyBy('id');

        $bills = Purchase::query()
            ->notCancelled()
            ->whereNotNull('supplier_id')
            ->where('purchased_at', '<=', $asOf)
            ->get(['id', 'supplier_id', 'purchased_at', 'grand_total']);

        $paymentsBySupplier = Payment::query()
            ->whereNotNull('supplier_id')
            ->where('type', 'paid')
            ->whereDate('payment_date', '<=', $asOf->toDateString())
            ->selectRaw('supplier_id, SUM(amount) as paid')
            ->groupBy('supplier_id')
            ->pluck('paid', 'supplier_id');

        $aged = [];
        foreach ($bills->groupBy('supplier_id') as $supplierId => $group) {
            $remainingCredit = (float) ($paymentsBySupplier[$supplierId] ?? 0);
            $sorted = $group->sortBy('purchased_at');
            foreach ($sorted as $bill) {
                $open = (float) $bill->grand_total;
                if ($remainingCredit >= $open) {
                    $remainingCredit -= $open;
                    continue;
                }
                $open -= $remainingCredit;
                $remainingCredit = 0;
                $days = $bill->purchased_at ? $bill->purchased_at->diffInDays($asOf) : 0;
                $bucket = $this->agingBucket($days);
                $aged[$supplierId][$bucket] = ($aged[$supplierId][$bucket] ?? 0) + $open;
            }
        }

        return $balances->map(function ($row) use ($aged) {
            if ($row['balance'] <= 0) {
                return array_merge($row, [
                    'current' => 0,
                    'days_31_60' => 0,
                    'days_61_90' => 0,
                    'days_90_plus' => 0,
                ]);
            }
            $buckets = $aged[$row['id']] ?? [];
            $current = round($buckets['current'] ?? 0, 2);
            $d30 = round($buckets['days_31_60'] ?? 0, 2);
            $d60 = round($buckets['days_61_90'] ?? 0, 2);
            $d90 = round($buckets['days_90_plus'] ?? 0, 2);
            $sum = $current + $d30 + $d60 + $d90;
            if ($sum <= 0) {
                return array_merge($row, [
                    'current' => $row['balance'],
                    'days_31_60' => 0,
                    'days_61_90' => 0,
                    'days_90_plus' => 0,
                ]);
            }
            $scale = $row['balance'] / $sum;

            return array_merge($row, [
                'current' => round($current * $scale, 2),
                'days_31_60' => round($d30 * $scale, 2),
                'days_61_90' => round($d60 * $scale, 2),
                'days_90_plus' => round($d90 * $scale, 2),
            ]);
        })->values();
    }

    public function allParties(Carbon $start, Carbon $end): array
    {
        $all = collect();
        $partyBalances = [];

        $customers = Customer::query()->orderBy('name')->get(['id', 'name']);
        $customerOpenings = $this->customerBalancesKeyed($start->copy()->subSecond());

        foreach ($customers as $customer) {
            $opening = $customerOpenings[$customer->id] ?? 0;
            $partyKey = 'c_'.$customer->id;
            $partyBalances[$partyKey] = $opening;
            if (abs($opening) >= 0.01) {
                $all->push($this->partyRow(
                    $start->copy()->subSecond(),
                    'B/F',
                    $customer->name,
                    'customer',
                    $customer->id,
                    'Balance Brought Forward',
                    $opening > 0 ? $opening : 0,
                    $opening < 0 ? abs($opening) : 0,
                    'opening_balance',
                    $partyKey
                ));
            }
        }

        $sales = Sale::with('customer:id,name')
            ->whereNotNull('customer_id')
            ->whereBetween('sold_at', [$start, $end])
            ->get();

        foreach ($sales as $sale) {
            $isOpb = str_starts_with((string) $sale->invoice_no, 'OPB-');
            $cashPaid = $sale->tillPaidAmount();
            $due = (float) $sale->bill_total - (float) $sale->paid_amount;
            $desc = $isOpb ? 'Opening Balance' : 'Sale Invoice';
            if (!$isOpb && $cashPaid > 0) {
                $desc .= ' (Cash '.number_format($cashPaid, 0).' / Due '.number_format(max(0, $due), 0).')';
            }
            $all->push($this->partyRow(
                $sale->sold_at,
                $sale->invoice_no,
                $sale->customer->name ?? 'Customer',
                'customer',
                $sale->customer_id,
                $desc,
                (float) $sale->bill_total,
                $cashPaid,
                'sale',
                'c_'.$sale->customer_id
            ));
        }

        $returns = SaleReturn::with('sale.customer:id,name')
            ->whereBetween('returned_at', [$start, $end])
            ->whereHas('sale', fn ($q) => $q->whereNotNull('customer_id'))
            ->get();

        foreach ($returns as $ret) {
            $all->push($this->partyRow(
                $ret->returned_at,
                $ret->return_no ?? '-',
                $ret->sale?->customer?->name ?? 'Customer',
                'customer',
                $ret->sale?->customer_id,
                'Sales Return',
                0,
                abs((float) $ret->grand_total),
                'return',
                'c_'.$ret->sale?->customer_id
            ));
        }

        $custPayments = Payment::with('customer:id,name')
            ->whereNotNull('customer_id')
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
            ->get();

        foreach ($custPayments as $pay) {
            if ($pay->sale_id) {
                continue;
            }
            $isReceived = $pay->type === 'received';
            $sortDate = $pay->created_at && $pay->created_at->isSameDay($pay->payment_date)
                ? $pay->created_at
                : Carbon::parse($pay->payment_date);
            $all->push($this->partyRow(
                $sortDate,
                'PAY-'.$pay->id,
                $pay->customer->name ?? 'Customer',
                'customer',
                $pay->customer_id,
                $isReceived ? 'Cash Received' : 'Cash Paid / Refund',
                $isReceived ? 0 : (float) $pay->amount,
                $isReceived ? (float) $pay->amount : 0,
                'payment',
                'c_'.$pay->customer_id
            ));
        }

        if (Schema::hasTable('customer_credit_payments')) {
            $creditPays = CustomerCreditPayment::with('customer:id,name')
                ->whereBetween('created_at', [$start, $end])
                ->get();
            foreach ($creditPays as $cPay) {
                $all->push($this->partyRow(
                    $cPay->created_at,
                    'CRP-'.$cPay->id,
                    $cPay->customer->name ?? 'Customer',
                    'customer',
                    $cPay->customer_id,
                    'Payment Received',
                    0,
                    (float) $cPay->amount,
                    'payment',
                    'c_'.$cPay->customer_id
                ));
            }
        }

        $advances = CustomerAdvance::with('customer:id,name')
            ->where('amount', '>', 0)
            ->whereBetween('created_at', [$start, $end])
            ->get();
        foreach ($advances as $adv) {
            $all->push($this->partyRow(
                $adv->created_at,
                'ADV-'.$adv->id,
                $adv->customer->name ?? 'Customer',
                'customer',
                $adv->customer_id,
                'Advance Received',
                0,
                (float) $adv->amount,
                'advance',
                'c_'.$adv->customer_id
            ));
        }

        $suppliers = Supplier::query()->orderBy('name')->get(['id', 'name']);
        $supplierOpenings = $this->supplierBalancesKeyed($start->copy()->subSecond());
        foreach ($suppliers as $supplier) {
            $opening = $supplierOpenings[$supplier->id] ?? 0;
            // Supplier payable is a credit in books (negative in Dr-Cr running balance).
            $displayOpening = -$opening;
            $partyKey = 's_'.$supplier->id;
            $partyBalances[$partyKey] = $displayOpening;
            if (abs($displayOpening) >= 0.01) {
                $all->push($this->partyRow(
                    $start->copy()->subSecond(),
                    'B/F',
                    $supplier->name,
                    'supplier',
                    $supplier->id,
                    'Balance Brought Forward',
                    $displayOpening > 0 ? $displayOpening : 0,
                    $displayOpening < 0 ? abs($displayOpening) : 0,
                    'opening_balance',
                    $partyKey
                ));
            }
        }

        $purchases = Purchase::with('supplier:id,name')
            ->notCancelled()
            ->whereNotNull('supplier_id')
            ->whereBetween('purchased_at', [$start, $end])
            ->get();

        foreach ($purchases as $pur) {
            $isOpb = str_starts_with((string) $pur->purchase_no, 'OPB-');
            $all->push($this->partyRow(
                $pur->purchased_at,
                $pur->purchase_no,
                $pur->supplier->name ?? 'Supplier',
                'supplier',
                $pur->supplier_id,
                $isOpb ? 'Opening Balance' : 'Purchase Invoice',
                0,
                (float) $pur->grand_total,
                'purchase',
                's_'.$pur->supplier_id
            ));
        }

        $supPayments = Payment::with('supplier:id,name')
            ->whereNotNull('supplier_id')
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
            ->get();

        foreach ($supPayments as $pay) {
            $isPaid = $pay->type === 'paid';
            $sortDate = $pay->created_at && $pay->created_at->isSameDay($pay->payment_date)
                ? $pay->created_at
                : Carbon::parse($pay->payment_date);
            $all->push($this->partyRow(
                $sortDate,
                'PAY-'.$pay->id,
                $pay->supplier->name ?? 'Supplier',
                'supplier',
                $pay->supplier_id,
                $isPaid ? 'Cash Payment' : 'Cash Received',
                $isPaid ? (float) $pay->amount : 0,
                $isPaid ? 0 : (float) $pay->amount,
                'payment',
                's_'.$pay->supplier_id
            ));
        }

        $sorted = $all->sortBy(fn ($row) => $row['raw_date']->timestamp.'-'.$row['voucher_no'])->values();
        $running = [];
        $final = $sorted->map(function ($row) use (&$running) {
            $key = $row['party_key'];
            if (!isset($running[$key])) {
                $running[$key] = 0;
            }
            $running[$key] = $running[$key] + $row['debit'] - $row['credit'];
            $row['balance'] = $running[$key];
            $row['date'] = $row['raw_date']->format('Y-m-d');
            unset($row['raw_date'], $row['party_key']);

            return $row;
        });

        $totalOpening = array_sum($partyBalances);
        $txn = $final->where('type', '!=', 'opening_balance');
        $totalDebit = $txn->sum('debit');
        $totalCredit = $txn->sum('credit');
        $totalReceived = $txn->filter(fn ($row) => in_array($row['type'], ['payment', 'advance']) || ($row['type'] === 'sale' && $row['credit'] > 0))->sum('credit');
        $totalPaid = $txn->filter(fn ($row) => $row['type'] === 'payment' && $row['debit'] > 0)->sum('debit');

        return [
            'transactions' => $final,
            'totals' => [
                'opening_balance' => $totalOpening,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'total_received' => $totalReceived,
                'total_paid' => $totalPaid,
                'closing_balance' => $totalOpening + $totalDebit - $totalCredit,
            ],
        ];
    }

    public function customerBalanceBefore(int $customerId, Carbon $before): float
    {
        $asOf = $before->copy()->subSecond();
        $sales = (float) Sale::where('customer_id', $customerId)->where('sold_at', '<=', $asOf)->sum('bill_total');
        $till = (float) Sale::where('customer_id', $customerId)->where('sold_at', '<=', $asOf)
            ->selectRaw('COALESCE(SUM(CASE WHEN (COALESCE(paid_amount,0) - COALESCE(advance_used,0)) > 0 THEN (COALESCE(paid_amount,0) - COALESCE(advance_used,0)) ELSE 0 END),0) as till_paid')
            ->value('till_paid');
        $returns = (float) SaleReturn::whereHas('sale', fn ($q) => $q->where('customer_id', $customerId))
            ->where('returned_at', '<=', $asOf)
            ->sum(DB::raw('ABS(grand_total)'));
        $received = (float) Payment::where('customer_id', $customerId)->whereNull('sale_id')->where('type', 'received')
            ->whereDate('payment_date', '<=', $asOf->toDateString())->sum('amount');
        $refunded = (float) Payment::where('customer_id', $customerId)->whereNull('sale_id')->where('type', 'paid')
            ->whereDate('payment_date', '<=', $asOf->toDateString())->sum('amount');
        $advances = (float) CustomerAdvance::where('customer_id', $customerId)->where('amount', '>', 0)
            ->where('created_at', '<=', $asOf)->sum('amount');
        $creditPays = Schema::hasTable('customer_credit_payments')
            ? (float) CustomerCreditPayment::where('customer_id', $customerId)->where('created_at', '<=', $asOf)->sum('amount')
            : 0;

        return round($sales - $till - $returns - $received - $advances - $creditPays + $refunded, 2);
    }

    public function supplierBalanceBefore(int $supplierId, Carbon $before): float
    {
        $asOf = $before->copy()->subSecond();
        $purchases = (float) Purchase::where('supplier_id', $supplierId)->notCancelled()
            ->where('purchased_at', '<=', $asOf)->sum('grand_total');
        $paid = (float) Payment::where('supplier_id', $supplierId)->where('type', 'paid')
            ->whereDate('payment_date', '<=', $asOf->toDateString())->sum('amount');
        $received = (float) Payment::where('supplier_id', $supplierId)->where('type', 'received')
            ->whereDate('payment_date', '<=', $asOf->toDateString())->sum('amount');

        return round($purchases - $paid + $received, 2);
    }

    private function customerBalancesKeyed(Carbon $asOf): array
    {
        return $this->customerBalancesAsOf($asOf)->pluck('balance', 'id')->all();
    }

    private function supplierBalancesKeyed(Carbon $asOf): array
    {
        return $this->supplierBalancesAsOf($asOf)->pluck('balance', 'id')->all();
    }

    private function salesTotals(?Carbon $from, Carbon $to): array
    {
        $q = Sale::query()->whereNotNull('customer_id')->where('sold_at', '<=', $to);
        if ($from) {
            $q->where('sold_at', '>=', $from);
        }

        return $q->selectRaw('customer_id, SUM(bill_total) as total')->groupBy('customer_id')->pluck('total', 'customer_id')->all();
    }

    private function tillPaidTotals(?Carbon $from, Carbon $to): array
    {
        $q = Sale::query()->whereNotNull('customer_id')->where('sold_at', '<=', $to);
        if ($from) {
            $q->where('sold_at', '>=', $from);
        }

        return $q->selectRaw('customer_id, SUM(CASE WHEN (COALESCE(paid_amount,0) - COALESCE(advance_used,0)) > 0 THEN (COALESCE(paid_amount,0) - COALESCE(advance_used,0)) ELSE 0 END) as total')
            ->groupBy('customer_id')
            ->pluck('total', 'customer_id')
            ->all();
    }

    private function returnTotals(?Carbon $from, Carbon $to): array
    {
        $q = SaleReturn::query()
            ->join('sales', 'sales.id', '=', 'sale_returns.sale_id')
            ->whereNotNull('sales.customer_id')
            ->where('sale_returns.returned_at', '<=', $to);
        if ($from) {
            $q->where('sale_returns.returned_at', '>=', $from);
        }

        return $q->selectRaw('sales.customer_id, SUM(ABS(sale_returns.grand_total)) as total')
            ->groupBy('sales.customer_id')
            ->pluck('total', 'customer_id')
            ->all();
    }

    private function onAccountPaymentTotals(string $partyColumn, ?Carbon $from, Carbon $to): Collection
    {
        $q = Payment::query()->whereNotNull($partyColumn)->whereDate('payment_date', '<=', $to->toDateString());
        if ($partyColumn === 'customer_id') {
            $q->whereNull('sale_id');
        }
        if ($from) {
            $q->whereDate('payment_date', '>=', $from->toDateString());
        }

        return $q->selectRaw("{$partyColumn} as party_id,
                SUM(CASE WHEN type = 'received' THEN amount ELSE 0 END) as received,
                SUM(CASE WHEN type = 'paid' THEN amount ELSE 0 END) as paid")
            ->groupBy($partyColumn)
            ->get()
            ->keyBy('party_id');
    }

    private function advanceTotals(?Carbon $from, Carbon $to): array
    {
        $q = CustomerAdvance::query()->where('amount', '>', 0)->where('created_at', '<=', $to);
        if ($from) {
            $q->where('created_at', '>=', $from);
        }

        return $q->selectRaw('customer_id, SUM(amount) as total')->groupBy('customer_id')->pluck('total', 'customer_id')->all();
    }

    private function creditPaymentTotals(?Carbon $from, Carbon $to): array
    {
        if (!Schema::hasTable('customer_credit_payments')) {
            return [];
        }
        $q = CustomerCreditPayment::query()->where('created_at', '<=', $to);
        if ($from) {
            $q->where('created_at', '>=', $from);
        }

        return $q->selectRaw('customer_id, SUM(amount) as total')->groupBy('customer_id')->pluck('total', 'customer_id')->all();
    }

    private function purchaseTotals(?Carbon $from, Carbon $to): array
    {
        $q = Purchase::query()->notCancelled()->whereNotNull('supplier_id')->where('purchased_at', '<=', $to);
        if ($from) {
            $q->where('purchased_at', '>=', $from);
        }

        return $q->selectRaw('supplier_id, SUM(grand_total) as total')->groupBy('supplier_id')->pluck('total', 'supplier_id')->all();
    }

    private function agingBucket(int $days): string
    {
        if ($days <= 30) {
            return 'current';
        }
        if ($days <= 60) {
            return 'days_31_60';
        }
        if ($days <= 90) {
            return 'days_61_90';
        }

        return 'days_90_plus';
    }

    private function partyRow($date, $voucher, $name, $type, $id, $description, $debit, $credit, $rowType, $partyKey): array
    {
        $raw = $date instanceof Carbon ? $date : Carbon::parse($date);

        return [
            'raw_date' => $raw,
            'voucher_no' => $voucher,
            'party_name' => $name,
            'party_type' => $type,
            'party_id' => $id,
            'description' => $description,
            'debit' => $debit,
            'credit' => $credit,
            'type' => $rowType,
            'party_key' => $partyKey,
        ];
    }
}
