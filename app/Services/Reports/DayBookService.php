<?php

namespace App\Services\Reports;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DayBookService
{
    public function build(Carbon $start, Carbon $end): array
    {
        $rows = collect();

        $sales = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->with('customer:id,name')
            ->get();

        foreach ($sales as $sale) {
            $till = $sale->tillPaidAmount();
            if ($till <= 0) {
                continue;
            }
            $method = $sale->payment_type === 'bank' ? 'bank' : 'cash';
            if (!in_array($sale->payment_type, ['cash', 'bank'], true)) {
                continue;
            }
            $rows->push($this->row(
                $sale->sold_at,
                $sale->invoice_no,
                'Sale — '.($sale->customer->name ?? 'Walk-in'),
                $method === 'cash' ? $till : 0,
                0,
                $method === 'bank' ? $till : 0,
                0
            ));
        }

        $payments = Payment::with(['customer:id,name', 'supplier:id,name'])
            ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
            ->whereNull('sale_id')
            ->get();

        foreach ($payments as $pay) {
            $party = $pay->customer->name ?? $pay->supplier->name ?? 'Party';
            $method = strtolower((string) $pay->payment_method);
            $isBank = in_array($method, ['bank', 'bank_transfer', 'online', 'cheque', 'check'], true);
            $amount = (float) $pay->amount;
            $isIn = $pay->type === 'received';
            $label = ($isIn ? 'Receipt' : 'Payment').' — '.$party.($pay->note ? ' ('.$pay->note.')' : '');

            $rows->push($this->row(
                $pay->created_at && $pay->created_at->isSameDay($pay->payment_date) ? $pay->created_at : Carbon::parse($pay->payment_date),
                'PAY-'.$pay->id,
                $label,
                $isIn && !$isBank ? $amount : 0,
                !$isIn && !$isBank ? $amount : 0,
                $isIn && $isBank ? $amount : 0,
                !$isIn && $isBank ? $amount : 0
            ));
        }

        $expenses = Expense::with('category')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get();

        foreach ($expenses as $expense) {
            $isDrawer = $expense->payment_source === 'drawer';
            $label = ($isDrawer ? 'Drawer expense' : 'External expense').' — '.($expense->category->name ?? 'Uncategorized');
            if ($expense->description) {
                $label .= ': '.$expense->description;
            }
            $rows->push($this->row(
                Carbon::parse($expense->date),
                'EXP-'.$expense->id,
                $label,
                0,
                $isDrawer ? (float) $expense->amount : 0,
                0,
                !$isDrawer ? (float) $expense->amount : 0
            ));
        }

        $sorted = $rows->sortBy(fn ($row) => $row['raw_date']->timestamp.'-'.$row['voucher_no'])->values();

        $cash = 0;
        $bank = 0;
        $final = $sorted->map(function ($row) use (&$cash, &$bank) {
            $cash += $row['cash_in'] - $row['cash_out'];
            $bank += $row['bank_in'] - $row['bank_out'];
            $row['cash_balance'] = $cash;
            $row['bank_balance'] = $bank;
            $row['date'] = $row['raw_date']->format('Y-m-d');
            unset($row['raw_date']);

            return $row;
        });

        return [
            'entries' => $final,
            'summary' => [
                'cash_in' => $final->sum('cash_in'),
                'cash_out' => $final->sum('cash_out'),
                'bank_in' => $final->sum('bank_in'),
                'bank_out' => $final->sum('bank_out'),
                'net_cash' => $cash,
                'net_bank' => $bank,
            ],
        ];
    }

    public function tax(Carbon $start, Carbon $end): array
    {
        $sales = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->selectRaw('COUNT(*) as invoices, COALESCE(SUM(subtotal),0) as taxable, COALESCE(SUM(tax_total),0) as tax, COALESCE(SUM(bill_total),0) as gross')
            ->first();

        $purchases = \App\Models\Purchase::query()
            ->notCancelled()
            ->trading()
            ->purchasedBetween($start, $end)
            ->selectRaw('COUNT(*) as invoices, COALESCE(SUM(subtotal),0) as taxable, COALESCE(SUM(tax_total),0) as tax, COALESCE(SUM(grand_total),0) as gross')
            ->first();

        $outputTax = (float) ($sales->tax ?? 0);
        $inputTax = (float) ($purchases->tax ?? 0);

        return [
            'sales' => [
                'invoices' => (int) ($sales->invoices ?? 0),
                'taxable' => (float) ($sales->taxable ?? 0),
                'tax' => $outputTax,
                'gross' => (float) ($sales->gross ?? 0),
            ],
            'purchases' => [
                'invoices' => (int) ($purchases->invoices ?? 0),
                'taxable' => (float) ($purchases->taxable ?? 0),
                'tax' => $inputTax,
                'gross' => (float) ($purchases->gross ?? 0),
            ],
            'net_tax_payable' => $outputTax - $inputTax,
        ];
    }

    private function row($date, string $voucher, string $particulars, float $cashIn, float $cashOut, float $bankIn, float $bankOut): array
    {
        return [
            'raw_date' => $date instanceof Carbon ? $date : Carbon::parse($date),
            'voucher_no' => $voucher,
            'particulars' => $particulars,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'bank_in' => $bankIn,
            'bank_out' => $bankOut,
        ];
    }
}
