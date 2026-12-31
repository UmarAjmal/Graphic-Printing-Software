<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\CustomerCreditPayment;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Services\Reports\PartyLedgerService;
use App\Services\Reports\PdfRenderer;
use App\Services\Reports\ProfitReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        return inertia('Dashboard');
    }

    public function getData(Request $request)
    {
        try {
            [$start, $end, $prevStart, $prevEnd, $periodLabel] = $this->resolvePeriod($request);
            $currency = config('app.currency', 'Rs.');

            $netSales = $this->netSales($start, $end);
            $prevNetSales = $this->netSales($prevStart, $prevEnd);

            $mix = $this->paymentMix($start, $end);
            $prevMix = $this->paymentMix($prevStart, $prevEnd);

            $cashReceived = $this->cashReceived($start, $end);
            $prevCashReceived = $this->cashReceived($prevStart, $prevEnd);

            $expenses = (float) Expense::whereBetween('date', [$start->toDateString(), $end->toDateString()])->sum('amount');
            $prevExpenses = (float) Expense::whereBetween('date', [$prevStart->toDateString(), $prevEnd->toDateString()])->sum('amount');

            $profit = app(ProfitReportService::class)->build($start, $end);
            $summary = $profit['summary'];

            $lowStockItems = Product::where('stock_quantity', '<=', DB::raw('min_qty'))
                ->where('min_qty', '>', 0)
                ->where('active', true)
                ->count();

            return response()->json([
                'period' => [
                    'key' => $request->get('period', 'today'),
                    'label' => $periodLabel,
                    'from' => $start->toDateString(),
                    'to' => $end->toDateString(),
                ],
                'kpis' => [
                    $this->kpi('Net Sales', $currency, $netSales, $prevNetSales, $periodLabel),
                    $this->kpi('Cash Received', $currency, $cashReceived, $prevCashReceived, $periodLabel),
                    $this->kpi('Bank Sales', $currency, $mix['bank'], $prevMix['bank'], $periodLabel),
                    $this->kpi('Expenses', $currency, $expenses, $prevExpenses, $periodLabel),
                ],
                'profit' => [
                    'gross_sales' => $summary['gross_sales'],
                    'net_sales' => $summary['total_sales'],
                    'gross_profit' => $summary['gross_profit'],
                    'net_profit' => $summary['net_profit'],
                    'cash' => $mix['cash'],
                    'credit' => $mix['credit'],
                    'bank' => $mix['bank'],
                    'chart' => $this->profitChart($start, $end, $profit['profitByDate']),
                    'mix' => [
                        'labels' => ['Cash', 'Credit', 'Bank'],
                        'datasets' => [[
                            'data' => [$mix['cash'], $mix['credit'], $mix['bank']],
                            'backgroundColor' => ['#1a6569', '#f97316', '#1c404a'],
                            'borderWidth' => 0,
                        ]],
                    ],
                ],
                'lowStockCount' => $lowStockItems,
            ]);
        } catch (\Exception $e) {
            \Log::error('Dashboard data fetch failed: '.$e->getMessage());

            return response()->json([
                'error' => 'Failed to load dashboard data',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function parties(Request $request)
    {
        [$start, $end] = $this->resolvePeriod($request);
        $type = $request->get('type', 'customer') === 'supplier' ? 'supplier' : 'customer';

        if ($type === 'supplier') {
            $rows = Purchase::query()
                ->trading()
                ->notCancelled()
                ->purchasedBetween($start, $end)
                ->whereNotNull('supplier_id')
                ->with('supplier:id,name,phone,email')
                ->orderByDesc('purchased_at')
                ->limit(200)
                ->get()
                ->unique('supplier_id')
                ->take(20)
                ->values()
                ->map(function (Purchase $purchase) {
                    $supplier = $purchase->supplier;
                    $balance = $supplier ? (float) $supplier->balance : 0;

                    return [
                        'id' => $supplier?->id,
                        'name' => $supplier?->name ?? 'Unknown supplier',
                        'phone' => $supplier?->phone,
                        'amount' => (float) $purchase->grand_total,
                        'time' => optional($purchase->purchased_at)->diffForHumans(),
                        'status' => $purchase->status,
                        'balance' => $balance,
                    ];
                })
                ->filter(fn ($row) => $row['id']);

            return response()->json(['type' => 'supplier', 'rows' => $rows->values()]);
        }

        $rows = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->whereNotNull('customer_id')
            ->with('customer:id,name,phone,email')
            ->orderByDesc('sold_at')
            ->limit(200)
            ->get()
            ->unique('customer_id')
            ->take(20)
            ->values()
            ->map(function (Sale $sale) {
                $customer = $sale->customer;
                $balance = $customer ? (float) $customer->balance : 0;

                return [
                    'id' => $customer?->id,
                        'name' => $customer?->name ?? 'Walk-in Customer',
                    'phone' => $customer?->phone,
                    'amount' => (float) $sale->bill_total,
                    'time' => optional($sale->sold_at)->diffForHumans(),
                    'status' => $this->salePayStatus($sale),
                    'balance' => $balance,
                ];
            })
            ->filter(fn ($row) => $row['id']);

        return response()->json(['type' => 'customer', 'rows' => $rows->values()]);
    }

    public function partySheet(Request $request, string $type, int $id)
    {
        return response()->json($this->partySheetPayload($request, $type, $id));
    }

    public function partySheetPdf(Request $request, string $type, int $id)
    {
        $tab = $request->get('tab', 'docs');
        if (! in_array($tab, ['docs', 'ledger', 'items', 'details'], true)) {
            $tab = 'docs';
        }

        $sheet = $this->partySheetPayload($request, $type, $id);
        $labels = [
            'docs' => $type === 'supplier' ? 'Purchases' : 'Sales',
            'ledger' => 'Party_Ledger',
            'items' => 'Item_Wise_Report',
            'details' => 'Party_Details',
        ];
        $safeName = preg_replace('/[^A-Za-z0-9\-_]+/', '_', (string) ($sheet['party']['name'] ?? 'party')) ?: 'party';
        $filename = $safeName.'_'.$labels[$tab].'_'.$sheet['period']['from'].'_'.$sheet['period']['to'].'.pdf';

        return PdfRenderer::download('reports.party-sheet-pdf', [
            'sheet' => $sheet,
            'tab' => $tab,
            'title' => str_replace('_', ' ', $labels[$tab]),
            'company' => CompanySetting::first(),
        ], $filename, $tab === 'details' ? 'portrait' : 'landscape');
    }

    private function partySheetPayload(Request $request, string $type, int $id): array
    {
        [$start, $end] = $this->resolvePeriod($request);
        $ledgers = app(PartyLedgerService::class);

        if ($type === 'supplier') {
            $supplier = Supplier::findOrFail($id);
            $purchases = Purchase::query()
                ->where('supplier_id', $supplier->id)
                ->trading()
                ->notCancelled()
                ->purchasedBetween($start, $end)
                ->orderByDesc('purchased_at')
                ->get();

            $paid = (float) DB::table('payments')
                ->where('supplier_id', $supplier->id)
                ->where('type', 'paid')
                ->whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])
                ->sum('amount');

            $purchaseTotal = (float) $purchases->sum('grand_total');
            $ledger = $ledgers->supplierLedger($supplier, $start, $end);
            $paidByPurchase = $purchases->isEmpty()
                ? collect()
                : Payment::query()
                    ->whereIn('purchase_id', $purchases->pluck('id'))
                    ->where('type', 'paid')
                    ->selectRaw('purchase_id, SUM(amount) as paid')
                    ->groupBy('purchase_id')
                    ->pluck('paid', 'purchase_id');

            $items = DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->leftJoin('products as pr', 'pr.id', '=', 'pi.product_id')
                ->where('p.supplier_id', $supplier->id)
                ->where('p.status', '!=', 'cancelled')
                ->where('p.purchase_no', 'not like', 'OPB-%')
                ->whereBetween('p.purchased_at', [$start, $end])
                ->selectRaw("COALESCE(pr.name, 'Item') as name, SUM(pi.quantity) as qty, SUM(pi.line_total) as amount")
                ->groupBy(DB::raw("COALESCE(pr.name, 'Item')"))
                ->orderByDesc('amount')
                ->limit(50)
                ->get();

            return [
                'type' => 'supplier',
                'party' => [
                    'id' => $supplier->id,
                    'name' => $supplier->name,
                    'phone' => $supplier->phone,
                    'whatsapp' => $supplier->whatsapp,
                    'email' => $supplier->email,
                    'address' => $supplier->address,
                    'contact_person' => $supplier->contact_person,
                    'opening_balance' => (float) $supplier->opening_balance,
                    'balance' => (float) $supplier->balance,
                ],
                'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
                'stats' => [
                    ['label' => 'Total Purchases', 'count' => $purchases->count(), 'value' => $purchaseTotal],
                    ['label' => 'Amount Paid', 'count' => null, 'value' => $paid],
                    ['label' => 'Payable', 'count' => null, 'value' => max(0, (float) $supplier->balance)],
                ],
                'documents' => $purchases->map(function (Purchase $p) use ($paidByPurchase) {
                    $paidAmt = (float) ($paidByPurchase[$p->id] ?? 0);
                    $bill = (float) $p->grand_total;

                    return [
                        'id' => $p->id,
                        'date' => optional($p->purchased_at)->toDateString(),
                        'number' => $p->purchase_no,
                        'amount' => $bill,
                        'status' => ucfirst((string) $p->status),
                        'payment_status' => $this->billPayStatus($bill, $paidAmt),
                        'url' => route('purchases.show', $p->id),
                    ];
                })->values(),
                'ledger' => collect($ledger['ledger'] ?? [])->map(fn ($row) => [
                    'date' => $row['date'] instanceof Carbon ? $row['date']->toDateString() : Carbon::parse($row['date'])->toDateString(),
                    'description' => $row['description'],
                    'debit' => (float) ($row['purchase_amount'] ?? 0),
                    'credit' => (float) ($row['payment'] ?? 0) + (float) ($row['prepayment'] ?? 0),
                    'balance' => (float) ($row['balance'] ?? 0),
                ])->values(),
                'items' => $items->map(fn ($row) => [
                    'name' => $row->name,
                    'qty' => (float) $row->qty,
                    'amount' => (float) $row->amount,
                ])->values(),
            ];
        }

        $customer = Customer::findOrFail($id);
        $sales = Sale::query()
            ->where('customer_id', $customer->id)
            ->trading()
            ->soldBetween($start, $end)
            ->orderByDesc('sold_at')
            ->get();

        $saleTotal = (float) $sales->sum('bill_total');
        $ledger = $ledgers->customerLedger($customer, $start, $end);
        $received = (float) ($ledger['totals']['credit'] ?? 0);

        $items = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->leftJoin('products as p', 'p.id', '=', 'si.product_id')
            ->where('s.customer_id', $customer->id)
            ->where('s.invoice_no', 'not like', 'OPB-%')
            ->whereBetween('s.sold_at', [$start, $end])
            ->selectRaw("COALESCE(p.name, si.description, 'Item') as name, SUM(si.quantity) as qty, SUM(si.line_total) as amount")
            ->groupBy(DB::raw("COALESCE(p.name, si.description, 'Item')"))
            ->orderByDesc('amount')
            ->limit(50)
            ->get();

        return [
            'type' => 'customer',
            'party' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'whatsapp' => $customer->whatsapp,
                'email' => $customer->email,
                'address' => $customer->address,
                'city' => $customer->city,
                'credit_limit' => (float) $customer->credit_limit,
                'opening_balance' => (float) $customer->opening_balance,
                'balance' => (float) $customer->balance,
            ],
            'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'stats' => [
                ['label' => 'Total Sales', 'count' => $sales->count(), 'value' => $saleTotal],
                ['label' => 'Amount Received', 'count' => null, 'value' => $received],
                ['label' => 'Outstanding', 'count' => null, 'value' => max(0, (float) $customer->balance)],
            ],
            'documents' => $sales->map(fn (Sale $s) => [
                'id' => $s->id,
                'date' => optional($s->sold_at)->toDateString(),
                'number' => $s->invoice_no,
                'amount' => (float) $s->bill_total,
                'status' => ucfirst((string) $s->payment_type),
                'payment_status' => $this->salePayStatus($s),
                'url' => route('sales.show', $s->id),
            ])->values(),
            'ledger' => collect($ledger['transactions'] ?? [])->map(fn ($row) => [
                'date' => $row['formatted_date'] ?? (isset($row['date']) ? Carbon::parse($row['date'])->toDateString() : ''),
                'description' => $row['description'],
                'debit' => (float) ($row['debit'] ?? 0),
                'credit' => (float) ($row['credit'] ?? 0),
                'balance' => (float) ($row['balance'] ?? 0),
            ])->values(),
            'items' => $items->map(fn ($row) => [
                'name' => $row->name,
                'qty' => (float) $row->qty,
                'amount' => (float) $row->amount,
            ])->values(),
        ];
    }

    private function resolvePeriod(Request $request): array
    {
        $key = $request->get('period', 'today');
        $now = Carbon::now();

        if ($key === 'month') {
            $start = $now->copy()->startOfMonth();
            $end = $now->copy()->endOfDay();
            $prevStart = $start->copy()->subMonth()->startOfMonth();
            $prevEnd = $start->copy()->subSecond();
            $label = 'this month';
        } elseif ($key === 'last_month') {
            $start = $now->copy()->subMonth()->startOfMonth();
            $end = $now->copy()->subMonth()->endOfMonth();
            $prevStart = $start->copy()->subMonth()->startOfMonth();
            $prevEnd = $start->copy()->subSecond();
            $label = 'last month';
        } elseif ($key === 'range') {
            $start = Carbon::parse($request->get('from', $now->toDateString()))->startOfDay();
            $end = Carbon::parse($request->get('to', $now->toDateString()))->endOfDay();
            if ($end->lt($start)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }
            $days = max(1, $start->diffInDays($end) + 1);
            $prevEnd = $start->copy()->subSecond();
            $prevStart = $prevEnd->copy()->subDays($days - 1)->startOfDay();
            $label = 'selected range';
        } else {
            $start = $now->copy()->startOfDay();
            $end = $now->copy()->endOfDay();
            $prevStart = $now->copy()->subDay()->startOfDay();
            $prevEnd = $now->copy()->subDay()->endOfDay();
            $label = 'today';
        }

        return [$start, $end, $prevStart, $prevEnd, $label];
    }

    private function netSales(Carbon $start, Carbon $end): float
    {
        $sales = (float) Sale::query()->trading()->soldBetween($start, $end)->sum('bill_total');
        $returns = (float) SaleReturn::query()
            ->whereBetween('returned_at', [$start, $end])
            ->whereHas('sale', fn ($q) => $q->trading())
            ->sum(DB::raw('ABS(grand_total)'));

        return $sales - $returns;
    }

    private function cashReceived(Carbon $start, Carbon $end): float
    {
        $till = (float) Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->sum(DB::raw('COALESCE(paid_amount, 0) - COALESCE(advance_used, 0)'));

        $credit = 0;
        if (DB::getSchemaBuilder()->hasTable('customer_credit_payments')) {
            $credit = (float) CustomerCreditPayment::whereBetween('payment_date', [$start->toDateString(), $end->toDateString()])->sum('amount');
        }

        return $till + $credit;
    }

    private function paymentMix(Carbon $start, Carbon $end): array
    {
        $rows = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->selectRaw("COALESCE(payment_type, 'cash') as payment_type, SUM(bill_total) as total")
            ->groupBy('payment_type')
            ->pluck('total', 'payment_type');

        return [
            'cash' => (float) ($rows['cash'] ?? 0),
            'credit' => (float) ($rows['credit'] ?? 0),
            'bank' => (float) ($rows['bank'] ?? 0),
        ];
    }

    private function profitChart(Carbon $start, Carbon $end, $profitByDate): array
    {
        $mixByDate = Sale::query()
            ->trading()
            ->soldBetween($start, $end)
            ->selectRaw("DATE(sold_at) as date, COALESCE(payment_type, 'cash') as payment_type, SUM(bill_total) as total")
            ->groupBy('date', 'payment_type')
            ->get();

        $days = max(1, $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $labels = [];
        $cash = [];
        $credit = [];
        $bank = [];
        $gross = [];
        $net = [];

        if ($days > 62) {
            $mixByMonth = $mixByDate->groupBy(fn ($row) => substr((string) $row->date, 0, 7));
            $profitByMonth = collect($profitByDate)->groupBy(fn ($row) => substr((string) $row['date'], 0, 7));
            $cursor = $start->copy()->startOfMonth();
            $endMonth = $end->copy()->startOfMonth();

            while ($cursor->lte($endMonth)) {
                $ym = $cursor->format('Y-m');
                $labels[] = $cursor->format('M Y');
                $mRows = $mixByMonth->get($ym, collect());
                $c = (float) $mRows->where('payment_type', 'cash')->sum('total');
                $cr = (float) $mRows->where('payment_type', 'credit')->sum('total');
                $b = (float) $mRows->where('payment_type', 'bank')->sum('total');
                $cash[] = $c;
                $credit[] = $cr;
                $bank[] = $b;
                $gross[] = $c + $cr + $b;
                $net[] = (float) $profitByMonth->get($ym, collect())->sum('profit');
                $cursor->addMonth();
            }
        } else {
            $mixByDay = $mixByDate->groupBy('date');
            $profitMap = collect($profitByDate)->keyBy('date');
            $cursor = $start->copy()->startOfDay();
            for ($i = 0; $i < $days; $i++) {
                $key = $cursor->toDateString();
                $labels[] = $cursor->format($days <= 14 ? 'M j' : 'd M');
                $dayRows = $mixByDay->get($key, collect());
                $c = (float) optional($dayRows->firstWhere('payment_type', 'cash'))->total;
                $cr = (float) optional($dayRows->firstWhere('payment_type', 'credit'))->total;
                $b = (float) optional($dayRows->firstWhere('payment_type', 'bank'))->total;
                $cash[] = $c;
                $credit[] = $cr;
                $bank[] = $b;
                $gross[] = $c + $cr + $b;
                $net[] = (float) ($profitMap[$key]['profit'] ?? 0);
                $cursor->addDay();
            }
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'type' => 'bar',
                    'label' => 'Cash',
                    'data' => $cash,
                    'backgroundColor' => '#1a6569',
                    'stack' => 'sales',
                    'order' => 2,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Credit',
                    'data' => $credit,
                    'backgroundColor' => '#f97316',
                    'stack' => 'sales',
                    'order' => 2,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Bank',
                    'data' => $bank,
                    'backgroundColor' => '#1c404a',
                    'stack' => 'sales',
                    'order' => 2,
                ],
                [
                    'type' => 'line',
                    'label' => 'Gross sales',
                    'data' => $gross,
                    'borderColor' => '#0ea5e9',
                    'backgroundColor' => 'transparent',
                    'borderWidth' => 2,
                    'tension' => 0.25,
                    'order' => 1,
                    'stack' => 'gross-line',
                ],
                [
                    'type' => 'line',
                    'label' => 'Net profit',
                    'data' => $net,
                    'borderColor' => '#7c3aed',
                    'backgroundColor' => 'transparent',
                    'borderWidth' => 2,
                    'tension' => 0.25,
                    'order' => 0,
                    'stack' => 'net-line',
                ],
            ],
        ];
    }

    private function billPayStatus(float $bill, float $paid): string
    {
        if ($bill <= 0 || $paid >= $bill - 0.01) {
            return 'Paid';
        }
        if ($paid > 0) {
            return 'Partial';
        }

        return 'Unpaid';
    }

    private function kpi(string $title, string $currency, float $value, float $previous, string $periodLabel): array
    {
        $change = $previous > 0
            ? (($value - $previous) / $previous) * 100
            : ($value > 0 ? 100 : 0);

        return [
            'title' => $title,
            'value' => $currency.' '.number_format($value, 0),
            'change' => ($change >= 0 ? '+' : '').number_format($change, 1).'%',
            'trend' => $change >= 0 ? 'up' : 'down',
            'icon' => 'CurrencyIcon',
            'compare' => 'vs previous '.$periodLabel,
        ];
    }

    private function salePayStatus(Sale $sale): string
    {
        $bill = (float) $sale->bill_total;
        $paid = (float) $sale->paid_amount;
        if ($bill <= 0 || $paid >= $bill - 0.01) {
            return 'Paid';
        }
        if ($paid > 0) {
            return 'Partial';
        }

        return $sale->payment_type === 'credit' ? 'Credit' : 'Unpaid';
    }
}
