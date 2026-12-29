<?php

namespace App\Services\Reports;

use App\Models\Expense;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ProfitReportService
{
    public function __construct(private PartyLedgerService $ledgers)
    {
    }

    public function build(Carbon $start, Carbon $end): array
    {
        $cogsExpr = 'SUM(CASE WHEN COALESCE(si.units_sqft, 0) > 0 THEN si.units_sqft ELSE si.quantity END * COALESCE(p.purchase_rate, 0))';

        $salesRow = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->selectRaw('COUNT(*) as sales_count, COALESCE(SUM(bill_total),0) as gross_sales, COALESCE(SUM(tax_total),0) as tax_collected')
            ->first();

        $cogsSales = (float) DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.invoice_no', 'not like', 'OPB-%')
            ->whereBetween('s.sold_at', [$start, $end])
            ->selectRaw("{$cogsExpr} as cogs")
            ->value('cogs');

        $returnsRow = SaleReturn::query()
            ->whereBetween('returned_at', [$start, $end])
            ->whereHas('sale', fn ($q) => $q->trading())
            ->selectRaw('COALESCE(SUM(ABS(grand_total)),0) as total_returns, COALESCE(SUM(tax_total),0) as tax_reversed')
            ->first();

        $cogsReturns = (float) DB::table('sale_return_items as sri')
            ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('sale_items as si', 'si.id', '=', 'sri.sale_item_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.invoice_no', 'not like', 'OPB-%')
            ->whereBetween('sr.returned_at', [$start, $end])
            ->selectRaw('SUM(CASE WHEN COALESCE(sri.units_sqft, 0) > 0 THEN sri.units_sqft ELSE sri.quantity END * COALESCE(p.purchase_rate, 0)) as cogs')
            ->value('cogs');

        $grossSales = (float) ($salesRow->gross_sales ?? 0);
        $totalReturns = (float) ($returnsRow->total_returns ?? 0);
        $netSales = $grossSales - $totalReturns;
        $netCogs = (float) $cogsSales - (float) $cogsReturns;
        $grossProfit = $netSales - $netCogs;

        $totalExpenses = (float) Expense::whereBetween('date', [$start->toDateString(), $end->toDateString()])->sum('amount');
        $netProfit = $grossProfit - $totalExpenses;
        $profitMargin = $netSales > 0 ? round(($netProfit / $netSales) * 100, 2) : 0;

        $taxCollected = (float) ($salesRow->tax_collected ?? 0) - (float) ($returnsRow->tax_reversed ?? 0);
        $taxPaid = (float) Purchase::query()
            ->notCancelled()
            ->trading()
            ->purchasedBetween($start, $end)
            ->sum('tax_total');

        $salesByDate = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->selectRaw('DATE(sold_at) as date, SUM(bill_total) as sales')
            ->groupBy('date')
            ->pluck('sales', 'date');

        $cogsByDate = collect(DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.invoice_no', 'not like', 'OPB-%')
            ->whereBetween('s.sold_at', [$start, $end])
            ->selectRaw("DATE(s.sold_at) as date, {$cogsExpr} as cogs")
            ->groupBy(DB::raw('DATE(s.sold_at)'))
            ->get())
            ->pluck('cogs', 'date');

        $returnsByDate = SaleReturn::query()
            ->whereBetween('returned_at', [$start, $end])
            ->whereHas('sale', fn ($q) => $q->trading())
            ->selectRaw('DATE(returned_at) as date, SUM(ABS(grand_total)) as returns')
            ->groupBy('date')
            ->pluck('returns', 'date');

        $returnCogsByDate = collect(DB::table('sale_return_items as sri')
            ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
            ->join('sales as s', 's.id', '=', 'sr.sale_id')
            ->leftJoin('sale_items as si', 'si.id', '=', 'sri.sale_item_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.invoice_no', 'not like', 'OPB-%')
            ->whereBetween('sr.returned_at', [$start, $end])
            ->selectRaw("DATE(sr.returned_at) as date, SUM(CASE WHEN COALESCE(sri.units_sqft, 0) > 0 THEN sri.units_sqft ELSE sri.quantity END * COALESCE(p.purchase_rate, 0)) as cogs")
            ->groupBy(DB::raw('DATE(sr.returned_at)'))
            ->get())
            ->pluck('cogs', 'date');

        $expensesByDate = Expense::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('date, SUM(amount) as total_amount')
            ->groupBy('date')
            ->pluck('total_amount', 'date');

        $allDates = collect()
            ->merge($salesByDate->keys())
            ->merge($returnsByDate->keys())
            ->merge($expensesByDate->keys())
            ->merge($cogsByDate->keys())
            ->unique()
            ->sort()
            ->values();

        $profitByDate = $allDates->map(function ($date) use ($salesByDate, $cogsByDate, $returnsByDate, $returnCogsByDate, $expensesByDate) {
            $daySales = (float) ($salesByDate[$date] ?? 0) - (float) ($returnsByDate[$date] ?? 0);
            $dayCogs = (float) ($cogsByDate[$date] ?? 0) - (float) ($returnCogsByDate[$date] ?? 0);
            $dayExpenses = (float) ($expensesByDate[$date] ?? 0);
            $gross = $daySales - $dayCogs;
            $net = $gross - $dayExpenses;

            return [
                'date' => (string) $date,
                'sales' => $daySales,
                'cogs' => $dayCogs,
                'expenses' => $dayExpenses,
                'profit' => $net,
            ];
        })->values();

        $outstandingAr = $this->ledgers->customerBalancesAsOf($end)->sum(fn ($row) => max(0, $row['balance']));
        $outstandingAp = $this->ledgers->supplierBalancesAsOf($end)->sum(fn ($row) => max(0, $row['balance']));

        return [
            'summary' => [
                'gross_sales' => $grossSales,
                'total_returns' => $totalReturns,
                'total_sales' => $netSales,
                'total_cogs' => $netCogs,
                'gross_profit' => $grossProfit,
                'total_expenses' => $totalExpenses,
                'net_profit' => $netProfit,
                'profit_margin' => $profitMargin,
                'sales_count' => (int) ($salesRow->sales_count ?? 0),
                'total_purchases' => $netCogs,
                'total_receivables' => (float) $outstandingAr,
                'total_payables' => (float) $outstandingAp,
                'tax_collected' => $taxCollected,
                'tax_paid' => $taxPaid,
            ],
            'profitByDate' => $profitByDate,
        ];
    }
}
