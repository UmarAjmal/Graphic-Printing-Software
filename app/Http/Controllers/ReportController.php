<?php

namespace App\Http\Controllers;

use App\Exports\AllPartiesLedgerExport;
use App\Exports\ReportPurchasesExport;
use App\Exports\ReportSalesExport;
use App\Exports\StockReportExport;
use App\Models\Category;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\Supplier;
use App\Services\Reports\DayBookService;
use App\Services\Reports\PartyLedgerService;
use App\Services\Reports\PdfRenderer;
use App\Services\Reports\ProfitReportService;
use App\Services\Reports\ReportPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function __construct(
        private PartyLedgerService $ledgers,
        private ProfitReportService $profitService,
        private DayBookService $dayBook
    ) {
    }

    public function index()
    {
        return Inertia::render('Reports/Index');
    }

    public function sales(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $paymentMethod = $request->input('payment_method');

        $base = Sale::query()->trading()->soldBetween($start, $end);
        if ($paymentMethod && in_array($paymentMethod, ['cash', 'credit', 'bank'], true)) {
            $base->where('payment_type', $paymentMethod);
        }

        $summary = (clone $base)->selectRaw('
                COUNT(*) as total_transactions,
                COALESCE(SUM(bill_total),0) as total_sales,
                COALESCE(AVG(bill_total),0) as avg_transaction,
                COALESCE(SUM(CASE WHEN payment_type = "cash" THEN bill_total ELSE 0 END),0) as cash_sales,
                COALESCE(SUM(CASE WHEN payment_type = "credit" THEN bill_total ELSE 0 END),0) as credit_sales,
                COALESCE(SUM(CASE WHEN payment_type = "bank" THEN bill_total ELSE 0 END),0) as bank_sales
            ')->first();

        $salesByDate = (clone $base)
            ->selectRaw('DATE(sold_at) as date, SUM(bill_total) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $topProducts = SaleItem::query()
            ->whereHas('sale', function ($query) use ($start, $end, $paymentMethod) {
                $query->trading()->soldBetween($start, $end);
                if ($paymentMethod && in_array($paymentMethod, ['cash', 'credit', 'bank'], true)) {
                    $query->where('payment_type', $paymentMethod);
                }
            })
            ->with('product:id,name,sku')
            ->selectRaw('product_id, SUM(quantity) as quantity_sold, SUM(line_total) as total_sales')
            ->groupBy('product_id')
            ->orderByDesc('total_sales')
            ->limit(10)
            ->get()
            ->map(fn ($item) => [
                'id' => $item->product_id,
                'name' => $item->product->name ?? 'Unknown',
                'sku' => $item->product->sku ?? '',
                'quantity_sold' => $item->quantity_sold,
                'total_sales' => $item->total_sales,
                'product' => $item->product,
            ]);

        $topCustomers = (clone $base)
            ->with('customer:id,name,email')
            ->whereNotNull('customer_id')
            ->selectRaw('customer_id, COUNT(*) as transactions, SUM(bill_total) as total_spent')
            ->groupBy('customer_id')
            ->orderByDesc('total_spent')
            ->limit(10)
            ->get();

        $sales = (clone $base)->with(['customer:id,name', 'user:id,name'])
            ->latest('sold_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Reports/Sales', [
            'summary' => $summary,
            'salesByDate' => $salesByDate,
            'topProducts' => $topProducts,
            'topCustomers' => $topCustomers,
            'sales' => $sales,
            'filters' => [
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'payment_method' => $paymentMethod,
            ],
        ]);
    }

    public function purchases(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');

        $base = Purchase::query()->notCancelled()->trading()->purchasedBetween($start, $end);

        $summary = (clone $base)->selectRaw('
                COUNT(*) as total_purchases,
                COALESCE(SUM(grand_total),0) as total_cost,
                COALESCE(AVG(grand_total),0) as avg_purchase,
                COUNT(DISTINCT supplier_id) as unique_suppliers
            ')->first();

        $purchasesByDate = (clone $base)
            ->selectRaw('DATE(purchased_at) as date, SUM(grand_total) as total')
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        $topSuppliers = (clone $base)
            ->with('supplier:id,name,email')
            ->whereNotNull('supplier_id')
            ->selectRaw('supplier_id, COUNT(*) as purchases, SUM(grand_total) as total_cost')
            ->groupBy('supplier_id')
            ->orderByDesc('total_cost')
            ->limit(10)
            ->get();

        $purchases = (clone $base)->with(['supplier:id,name'])
            ->latest('purchased_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Reports/Purchases', [
            'summary' => $summary,
            'purchasesByDate' => $purchasesByDate,
            'topSuppliers' => $topSuppliers,
            'purchases' => $purchases,
            'filters' => [
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
        ]);
    }

    public function expenses(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $categoryId = $request->input('category_id');

        $query = Expense::with('category')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()]);
        if ($categoryId) {
            $query->where('expense_category_id', $categoryId);
        }

        $expenses = (clone $query)->get();
        $totalExpenses = $expenses->sum('amount');
        $count = $expenses->count();

        return Inertia::render('Reports/Expenses', [
            'expenses' => (clone $query)->latest('date')->paginate(20)->withQueryString(),
            'categories' => ExpenseCategory::orderBy('name')->get(),
            'summary' => [
                'total_expenses' => $totalExpenses,
                'avg_expense' => $count > 0 ? $totalExpenses / $count : 0,
                'count' => $count,
                'by_category' => $expenses->groupBy(fn ($item) => $item->category->name ?? 'Uncategorized')
                    ->map->sum('amount')->sortDesc(),
                'by_date' => $expenses->groupBy(fn ($item) => Carbon::parse($item->date)->toDateString())
                    ->map->sum('amount')->sortKeys(),
            ],
            'filters' => [
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'category_id' => $categoryId,
            ],
        ]);
    }

    public function profit(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $analytics = $this->profitService->build($start, $end);

        return Inertia::render('Reports/Profit', [
            'summary' => $analytics['summary'],
            'profitByDate' => $analytics['profitByDate'],
            'filters' => [
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
        ]);
    }

    public function customers(Request $request)
    {
        $customers = Customer::orderBy('name')->get(['id', 'name', 'phone']);

        if (!$request->filled('customer_id')) {
            return Inertia::render('Reports/Customers', [
                'customers' => $customers,
                'filters' => [
                    'date_from' => now()->subMonth()->format('Y-m-d'),
                    'date_to' => now()->format('Y-m-d'),
                ],
            ]);
        }

        $customer = Customer::findOrFail($request->customer_id);
        [$from, $to] = $this->ledgerDates($request);
        $report = $this->ledgers->customerLedger($customer, $from, $to);

        if ($request->input('export') === 'pdf') {
            return PdfRenderer::download('reports.customers-pdf', [
                'customer' => $customer,
                'transactions' => $report['transactions'],
                'totals' => $report['totals'],
                'date_from' => $from->format('Y-m-d'),
                'date_to' => $to->format('Y-m-d'),
                'dateFrom' => $from,
                'dateTo' => $to,
                'company' => CompanySetting::first(),
            ], 'customer_ledger_'.$customer->name.'.pdf');
        }

        return Inertia::render('Reports/Customers', [
            'customers' => $customers,
            'report' => $report,
            'filters' => [
                'customer_id' => $customer->id,
                'date_from' => $from->format('Y-m-d'),
                'date_to' => $to->format('Y-m-d'),
            ],
        ]);
    }

    public function exportCustomersPDF(Request $request)
    {
        if (!$request->filled('customer_id')) {
            return back()->with('error', 'Please select a customer');
        }
        $customer = Customer::findOrFail($request->customer_id);
        [$from, $to] = $this->ledgerDates($request);
        $report = $this->ledgers->customerLedger($customer, $from, $to);

        return PdfRenderer::download('reports.customers-pdf', [
            'customer' => $customer,
            'transactions' => $report['transactions'],
            'totals' => $report['totals'],
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'dateFrom' => $from,
            'dateTo' => $to,
            'company' => CompanySetting::first(),
        ], 'customer_ledger_'.$customer->name.'.pdf');
    }

    public function exportCustomersCSV(Request $request)
    {
        if (!$request->filled('customer_id')) {
            return back()->with('error', 'Please select a customer');
        }
        $customer = Customer::findOrFail($request->customer_id);
        [$from, $to] = $this->ledgerDates($request);
        $report = $this->ledgers->customerLedger($customer, $from, $to);

        $csv = "Date,Type,Description,Voucher,Debit,Credit,Balance\n";
        foreach ($report['transactions'] as $row) {
            $csv .= sprintf(
                '"%s","%s","%s","%s",%.2f,%.2f,%.2f'."\n",
                $row['formatted_date'] ?? '',
                $row['type'] ?? '',
                str_replace('"', "'", $row['description'] ?? ''),
                $row['voucher_no'] ?? '',
                $row['debit'] ?? 0,
                $row['credit'] ?? 0,
                $row['balance'] ?? 0
            );
        }

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="customer_ledger_'.$customer->id.'.csv"');
    }

    public function suppliers(Request $request)
    {
        $suppliers = Supplier::orderBy('name')->get(['id', 'name', 'phone']);
        $report = null;

        if ($request->filled('supplier_id')) {
            $supplier = Supplier::findOrFail($request->supplier_id);
            [$from, $to] = $this->ledgerDates($request);
            $report = $this->ledgers->supplierLedger($supplier, $from, $to);
        }

        return Inertia::render('Reports/Suppliers', [
            'suppliers' => $suppliers,
            'report' => $report,
        ]);
    }

    public function exportSuppliersPDF(Request $request)
    {
        if (!$request->filled('supplier_id')) {
            return back()->with('error', 'Please select a supplier');
        }
        $supplier = Supplier::findOrFail($request->supplier_id);
        [$from, $to] = $this->ledgerDates($request);
        $report = $this->ledgers->supplierLedger($supplier, $from, $to);

        return PdfRenderer::download('reports.suppliers-pdf', [
            'supplier' => $supplier,
            'ledger' => $report['ledger'],
            'summary' => $report['summary'],
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'dateFrom' => $from,
            'dateTo' => $to,
            'company' => CompanySetting::first(),
        ], 'supplier_ledger_'.$supplier->name.'.pdf');
    }

    public function exportSuppliersCSV(Request $request)
    {
        if (!$request->filled('supplier_id')) {
            return back()->with('error', 'Please select a supplier');
        }
        $supplier = Supplier::findOrFail($request->supplier_id);
        [$from, $to] = $this->ledgerDates($request);
        $report = $this->ledgers->supplierLedger($supplier, $from, $to);

        $csv = "Date,Description,Purchase,Payment,Prepayment,Balance\n";
        foreach ($report['ledger'] as $row) {
            $date = $row['date'] instanceof Carbon ? $row['date']->format('Y-m-d') : Carbon::parse($row['date'])->format('Y-m-d');
            $csv .= sprintf(
                '"%s","%s",%.2f,%.2f,%.2f,%.2f'."\n",
                $date,
                str_replace('"', "'", $row['description'] ?? ''),
                $row['purchase_amount'] ?? 0,
                $row['payment'] ?? 0,
                $row['prepayment'] ?? 0,
                $row['balance'] ?? 0
            );
        }

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="supplier_ledger_'.$supplier->id.'.csv"');
    }

    public function stock(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::today()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());
        $format = $request->input('format');
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        $query = Product::with(['category', 'unit', 'panaflexSpec']);
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $sold = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.invoice_no', 'not like', 'OPB-%')
            ->whereBetween('sales.sold_at', [$start, $end])
            ->selectRaw('sale_items.product_id, SUM(sale_items.quantity) as qty, SUM(sale_items.units_sqft) as area')
            ->groupBy('sale_items.product_id')
            ->get()
            ->keyBy('product_id');

        $returned = SaleReturnItem::query()
            ->join('sale_items', 'sale_items.id', '=', 'sale_return_items.sale_item_id')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->whereBetween('sale_returns.returned_at', [$start, $end])
            ->selectRaw('sale_items.product_id, SUM(sale_return_items.quantity) as qty, SUM(sale_return_items.units_sqft) as area')
            ->groupBy('sale_items.product_id')
            ->get()
            ->keyBy('product_id');

        $products = $query->get()->map(function ($product) use ($sold, $returned) {
            $soldRow = $sold->get($product->id);
            $retRow = $returned->get($product->id);
            if ($product->type === 'panaflex_roll') {
                $product->sold_qty_period = (float) ($soldRow->area ?? 0) - (float) ($retRow->area ?? 0);
            } else {
                $product->sold_qty_period = (float) ($soldRow->qty ?? 0) - (float) ($retRow->qty ?? 0);
            }
            $stockQty = (float) $product->current_stock;
            $product->stock_value_cost = $stockQty * (float) $product->purchase_rate;
            $product->stock_value_sale = $stockQty * (float) $product->sale_rate;

            return $product;
        });

        if ($format === 'excel') {
            return Excel::download(new StockReportExport($products), 'stock-report.xlsx');
        }
        if ($format === 'csv') {
            return Excel::download(new StockReportExport($products), 'stock-report.csv', \Maatwebsite\Excel\Excel::CSV);
        }
        if ($format === 'pdf') {
            return view('reports.stock-pdf', [
                'title' => 'Stock Report',
                'start_date' => $start->format('F j, Y'),
                'end_date' => $end->format('F j, Y'),
                'generated_at' => now()->format('F j, Y \a\t g:i A'),
                'products' => $products,
                'totals' => [
                    'total_cost_value' => $products->sum('stock_value_cost'),
                    'total_sale_value' => $products->sum('stock_value_sale'),
                    'total_items' => $products->count(),
                ],
            ]);
        }

        return Inertia::render('Reports/Stock', [
            'products' => $products,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'category_id' => $request->category_id,
                'search' => $request->search,
            ],
            'categories' => Category::all(['id', 'name']),
            'totals' => [
                'total_cost_value' => $products->sum('stock_value_cost'),
                'total_sale_value' => $products->sum('stock_value_sale'),
                'total_items' => $products->count(),
            ],
        ]);
    }

    public function inventory()
    {
        $products = Product::with(['category', 'unit', 'panaflexSpec'])->orderBy('name')->get()
            ->map(function ($product) {
                $qty = (float) $product->current_stock;
                $product->stock_value_cost = $qty * (float) $product->purchase_rate;
                $product->stock_value_sale = $qty * (float) $product->sale_rate;
                $product->is_low = $product->min_stock > 0 && $qty <= (float) $product->min_stock;

                return $product;
            });

        return Inertia::render('Reports/Inventory', [
            'products' => $products,
            'totals' => [
                'total_items' => $products->count(),
                'total_cost_value' => $products->sum('stock_value_cost'),
                'total_sale_value' => $products->sum('stock_value_sale'),
                'low_stock_count' => $products->where('is_low', true)->count(),
            ],
        ]);
    }

    public function lowStock()
    {
        $products = Product::with(['category', 'unit', 'panaflexSpec'])->orderBy('name')->get()
            ->filter(fn ($p) => $p->min_stock > 0 && (float) $p->current_stock <= (float) $p->min_stock)
            ->values()
            ->map(function ($product) {
                $qty = (float) $product->current_stock;
                $product->stock_value_cost = $qty * (float) $product->purchase_rate;
                $product->shortage = max(0, (float) $product->min_stock - $qty);

                return $product;
            });

        return Inertia::render('Reports/LowStock', [
            'products' => $products,
        ]);
    }

    public function allPartiesLedger(Request $request)
    {
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->toDateString());
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();
        $data = $this->ledgers->allParties($start, $end);
        $format = $request->input('format');
        $filename = 'all_parties_ledger_'.date('Y-m-d_His');

        if ($format === 'pdf') {
            return PdfRenderer::download('reports.all-parties-ledger-pdf', [
                'transactions' => $data['transactions'],
                'totals' => $data['totals'],
                'start_date' => $startDate,
                'end_date' => $endDate,
                'company' => CompanySetting::first(),
            ], $filename.'.pdf', 'landscape');
        }
        if ($format === 'excel') {
            return Excel::download(new AllPartiesLedgerExport($data['transactions']), $filename.'.xlsx');
        }
        if ($format === 'csv') {
            return Excel::download(new AllPartiesLedgerExport($data['transactions']), $filename.'.csv', \Maatwebsite\Excel\Excel::CSV);
        }

        return Inertia::render('Reports/AllPartiesLedger', [
            'transactions' => $data['transactions'],
            'filters' => ['start_date' => $startDate, 'end_date' => $endDate],
            'totals' => $data['totals'],
        ]);
    }

    public function receivables(Request $request)
    {
        $type = $request->input('type', 'all');
        $asOf = $request->filled('end_date') ? Carbon::parse($request->end_date)->endOfDay() : now();
        $rows = $this->ledgers->receivablesAging($asOf)
            ->filter(function ($row) use ($type) {
                if (abs($row['balance']) < 1) {
                    return false;
                }
                if ($type === 'receivable') {
                    return $row['balance'] > 0;
                }
                if ($type === 'advance') {
                    return $row['balance'] < 0;
                }

                return true;
            })
            ->sortByDesc('balance')
            ->values();

        return Inertia::render('Reports/Receivables', [
            'customers' => $rows,
            'filters' => [
                'type' => $type,
                'start_date' => $request->start_date,
                'end_date' => $asOf->format('Y-m-d'),
            ],
            'aging_totals' => [
                'current' => $rows->sum('current'),
                'days_31_60' => $rows->sum('days_31_60'),
                'days_61_90' => $rows->sum('days_61_90'),
                'days_90_plus' => $rows->sum('days_90_plus'),
            ],
        ]);
    }

    public function exportReceivablesPDF(Request $request)
    {
        $type = $request->input('type', 'all');
        $asOf = $request->filled('end_date') ? Carbon::parse($request->end_date)->endOfDay() : now();
        $rows = $this->ledgers->receivablesAging($asOf)
            ->filter(function ($row) use ($type) {
                if (abs($row['balance']) < 1) {
                    return false;
                }
                if ($type === 'receivable') {
                    return $row['balance'] > 0;
                }
                if ($type === 'advance') {
                    return $row['balance'] < 0;
                }

                return true;
            })
            ->sortByDesc('balance')
            ->values();

        return PdfRenderer::download('reports.receivables-pdf', [
            'customers' => $rows,
            'type' => $type,
            'asOf' => $asOf,
            'generated_at' => $asOf->format('F j, Y'),
            'company' => CompanySetting::first() ?? (object) ['logo_path' => null, 'company_name' => config('app.name')],
        ], 'receivables.pdf');
    }

    public function payables(Request $request)
    {
        $type = $request->input('type', 'all');
        $asOf = $request->filled('end_date') ? Carbon::parse($request->end_date)->endOfDay() : now();
        $rows = $this->ledgers->payablesAging($asOf)
            ->filter(function ($row) use ($type) {
                if (abs($row['balance']) < 1) {
                    return false;
                }
                if ($type === 'payable') {
                    return $row['balance'] > 0;
                }
                if ($type === 'advance') {
                    return $row['balance'] < 0;
                }

                return true;
            })
            ->sortByDesc('balance')
            ->values();

        return Inertia::render('Reports/Payables', [
            'suppliers' => $rows,
            'filters' => [
                'type' => $type,
                'end_date' => $asOf->format('Y-m-d'),
            ],
            'aging_totals' => [
                'current' => $rows->sum('current'),
                'days_31_60' => $rows->sum('days_31_60'),
                'days_61_90' => $rows->sum('days_61_90'),
                'days_90_plus' => $rows->sum('days_90_plus'),
            ],
        ]);
    }

    public function exportPayablesPDF(Request $request)
    {
        $type = $request->input('type', 'all');
        $asOf = $request->filled('end_date') ? Carbon::parse($request->end_date)->endOfDay() : now();
        $rows = $this->ledgers->payablesAging($asOf)
            ->filter(function ($row) use ($type) {
                if (abs($row['balance']) < 1) {
                    return false;
                }
                if ($type === 'payable') {
                    return $row['balance'] > 0;
                }
                if ($type === 'advance') {
                    return $row['balance'] < 0;
                }

                return true;
            })
            ->sortByDesc('balance')
            ->values();

        return PdfRenderer::download('reports.payables-pdf', [
            'suppliers' => $rows,
            'type' => $type,
            'asOf' => $asOf,
            'company' => CompanySetting::first(),
        ], 'payables.pdf');
    }

    public function dayBook(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $data = $this->dayBook->build($start, $end);

        return Inertia::render('Reports/DayBook', [
            'entries' => $data['entries'],
            'summary' => $data['summary'],
            'filters' => [
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
        ]);
    }

    public function tax(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $data = $this->dayBook->tax($start, $end);

        return Inertia::render('Reports/Tax', [
            'report' => $data,
            'filters' => [
                'period' => $period,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
        ]);
    }

    public function exportSalesPDF(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $sales = $this->salesQuery($request, $start, $end)->with(['customer:id,name', 'user:id,name'])->latest('sold_at')->get();
        $summary = $this->salesQuery($request, $start, $end)->selectRaw('
                COUNT(*) as total_transactions,
                COALESCE(SUM(bill_total),0) as total_sales,
                COALESCE(AVG(bill_total),0) as avg_transaction
            ')->first();

        return view('reports.sales-pdf', [
            'title' => 'Sales Report',
            'period' => ucfirst($period),
            'start_date' => $start->format('F j, Y'),
            'end_date' => $end->format('F j, Y'),
            'generated_at' => now()->format('F j, Y \a\t g:i A'),
            'summary' => $summary,
            'sales' => $sales,
        ]);
    }

    public function exportSalesExcel(Request $request)
    {
        return $this->exportSalesCSV($request, 'excel');
    }

    public function exportSalesCSV(Request $request, $format = 'csv')
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $sales = $this->salesQuery($request, $start, $end)->with(['customer:id,name', 'user:id,name'])->latest('sold_at')->get();
        $filename = "sales-report-{$period}-{$start->format('Y-m-d')}";
        if ($format === 'excel') {
            return Excel::download(new ReportSalesExport($sales), "{$filename}.xlsx");
        }

        $csv = "\xEF\xBB\xBFDate,Invoice No,Customer,Total,Payment Method,Cashier\n";
        foreach ($sales as $sale) {
            $csv .= sprintf('"%s","%s","%s",%.2f,"%s","%s"'."\n",
                optional($sale->sold_at)->format('Y-m-d H:i') ?? optional($sale->created_at)->format('Y-m-d H:i'),
                $sale->invoice_no,
                $sale->customer->name ?? 'Walk-in Customer',
                $sale->bill_total,
                $sale->payment_type,
                $sale->user->name ?? 'Unknown'
            );
        }

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}.csv\"");
    }

    public function exportPurchasesPDF(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $purchases = Purchase::with('supplier:id,name')->notCancelled()->trading()->purchasedBetween($start, $end)->latest('purchased_at')->get();
        $summary = Purchase::notCancelled()->trading()->purchasedBetween($start, $end)->selectRaw('
                COUNT(*) as total_purchases,
                COALESCE(SUM(grand_total),0) as total_cost,
                COALESCE(AVG(grand_total),0) as avg_purchase
            ')->first();

        return view('reports.purchases-pdf', [
            'title' => 'Purchase Report',
            'period' => ucfirst($period),
            'start_date' => $start->format('F j, Y'),
            'end_date' => $end->format('F j, Y'),
            'generated_at' => now()->format('F j, Y \a\t g:i A'),
            'summary' => $summary,
            'purchases' => $purchases,
        ]);
    }

    public function exportPurchasesExcel(Request $request)
    {
        return $this->exportPurchasesCSV($request, 'excel');
    }

    public function exportPurchasesCSV(Request $request, $format = 'csv')
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $purchases = Purchase::with('supplier:id,name')->notCancelled()->trading()->purchasedBetween($start, $end)->latest('purchased_at')->get();
        $filename = "purchases-report-{$period}-{$start->format('Y-m-d')}";
        if ($format === 'excel') {
            return Excel::download(new ReportPurchasesExport($purchases), "{$filename}.xlsx");
        }

        $csv = "Date,Purchase No,Supplier,Total,Status\n";
        foreach ($purchases as $purchase) {
            $csv .= sprintf('"%s","%s","%s",%.2f,"%s"'."\n",
                optional($purchase->purchased_at)->format('Y-m-d'),
                $purchase->purchase_no,
                $purchase->supplier->name ?? '',
                $purchase->grand_total,
                $purchase->status
            );
        }

        return response($csv)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', "attachment; filename=\"{$filename}.csv\"");
    }

    public function exportProfitPDF(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $analytics = $this->profitService->build($start, $end);

        return view('reports.profit-pdf', [
            'title' => 'Profit Report',
            'period' => ucfirst($period),
            'start_date' => $start->format('F j, Y'),
            'end_date' => $end->format('F j, Y'),
            'generated_at' => now()->format('F j, Y \a\t g:i A'),
            'summary' => $analytics['summary'],
            'profitByDate' => $analytics['profitByDate'],
        ]);
    }

    public function exportProfitExcel(Request $request)
    {
        return $this->exportProfitCSV($request, 'excel');
    }

    public function exportProfitCSV(Request $request, $format = 'csv')
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $analytics = $this->profitService->build($start, $end);
        $rows = collect($analytics['profitByDate'])->map(function ($item) {
            $sales = $item['sales'];
            $profit = $item['profit'];

            return array_merge($item, [
                'margin' => $sales > 0 ? round(($profit / $sales) * 100, 2) : 0,
            ]);
        });
        $filename = "profit-report-{$period}-{$start->format('Y-m-d')}";

        $csv = "Date,Sales,COGS,Expenses,Profit,Margin %\n";
        foreach ($rows as $item) {
            $csv .= sprintf('"%s",%.2f,%.2f,%.2f,%.2f,"%.1f%%"'."\n",
                $item['date'],
                $item['sales'],
                $item['cogs'],
                $item['expenses'] ?? 0,
                $item['profit'],
                $item['margin']
            );
        }

        $contentType = $format === 'excel' ? 'application/vnd.ms-excel' : 'text/csv';
        $ext = $format === 'excel' ? 'xls' : 'csv';

        return response($csv)
            ->header('Content-Type', $contentType)
            ->header('Content-Disposition', "attachment; filename=\"{$filename}.{$ext}\"");
    }

    public function exportExpensesPDF(Request $request)
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $query = Expense::with('category')->whereBetween('date', [$start->toDateString(), $end->toDateString()]);
        if ($request->filled('category_id')) {
            $query->where('expense_category_id', $request->category_id);
        }
        $expenses = $query->orderBy('date')->get();

        return view('reports.expenses-pdf', [
            'title' => 'Expense Report',
            'period' => ucfirst($period),
            'start_date' => $start->format('F j, Y'),
            'end_date' => $end->format('F j, Y'),
            'generated_at' => now()->format('F j, Y \a\t g:i A'),
            'expenses' => $expenses,
            'total' => $expenses->sum('amount'),
        ]);
    }

    public function exportExpensesExcel(Request $request)
    {
        return $this->exportExpensesCSV($request, 'excel');
    }

    public function exportExpensesCSV(Request $request, $format = 'csv')
    {
        [$start, $end, $period] = ReportPeriod::fromRequest($request, 'yearly');
        $query = Expense::with('category')->whereBetween('date', [$start->toDateString(), $end->toDateString()]);
        if ($request->filled('category_id')) {
            $query->where('expense_category_id', $request->category_id);
        }
        $expenses = $query->orderBy('date')->get();
        $filename = "expenses-report-{$period}-{$start->format('Y-m-d')}";

        $csv = "Date,Category,Description,Source,Amount\n";
        foreach ($expenses as $expense) {
            $csv .= sprintf('"%s","%s","%s","%s",%.2f'."\n",
                optional($expense->date)->format('Y-m-d'),
                $expense->category->name ?? 'Uncategorized',
                str_replace('"', "'", $expense->description ?? ''),
                $expense->payment_source,
                $expense->amount
            );
        }

        $contentType = $format === 'excel' ? 'application/vnd.ms-excel' : 'text/csv';
        $ext = $format === 'excel' ? 'xls' : 'csv';

        return response($csv)
            ->header('Content-Type', $contentType)
            ->header('Content-Disposition', "attachment; filename=\"{$filename}.{$ext}\"");
    }

    public function getData(Request $request)
    {
        [$start, $end] = ReportPeriod::range('custom', $request->input('start_date'), $request->input('end_date'));
        $analytics = $this->profitService->build($start, $end);

        return response()->json([
            'summary' => [
                'totalSales' => $analytics['summary']['total_sales'],
                'grossProfit' => $analytics['summary']['gross_profit'],
                'totalExpenses' => $analytics['summary']['total_expenses'],
                'totalProfit' => $analytics['summary']['net_profit'],
                'totalOrders' => $analytics['summary']['sales_count'],
                'profitMargin' => $analytics['summary']['profit_margin'],
            ],
            'profitByDate' => $analytics['profitByDate'],
        ]);
    }

    public function exportTopProducts(Request $request)
    {
        return $this->exportSalesCSV($request);
    }

    public function exportTopCustomers(Request $request)
    {
        return $this->exportSalesCSV($request);
    }

    public function exportSalesHistory(Request $request)
    {
        return $this->exportSalesCSV($request);
    }

    private function salesQuery(Request $request, Carbon $start, Carbon $end)
    {
        $query = Sale::query()->trading()->soldBetween($start, $end);
        $paymentMethod = $request->input('payment_method');
        if ($paymentMethod && in_array($paymentMethod, ['cash', 'credit', 'bank'], true)) {
            $query->where('payment_type', $paymentMethod);
        }

        return $query;
    }

    private function ledgerDates(Request $request): array
    {
        $from = $request->date_from ? Carbon::parse($request->date_from)->startOfDay() : now()->subMonth()->startOfDay();
        $to = $request->date_to ? Carbon::parse($request->date_to)->endOfDay() : now()->endOfDay();

        return [$from, $to];
    }
}
