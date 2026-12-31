<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Services\AreaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Quotations/Index');
    }

    public function create(): Response
    {
        $editQuotation = null;
        if (request()->filled('edit_quotation_id')) {
            $editQuotation = Quotation::with(['items.product', 'customer'])
                ->find(request('edit_quotation_id'));
        }

        $walkInCustomer = Customer::query()
            ->where('name', 'Walk-in Customer')
            ->first(['id', 'name', 'phone', 'whatsapp']);

        return Inertia::render('Quotations/Create', [
            'editQuotation' => $editQuotation,
            'walkInCustomer' => $walkInCustomer,
        ]);
    }

    public function tableData(Request $request): JsonResponse
    {
        $query = Quotation::with(['customer', 'user', 'items.product', 'sale'])
            ->orderByDesc('quoted_at');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('quotation_no', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('quoted_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('quoted_at', '<=', $request->date_to);
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $rows = $query->paginate(15);

        return response()->json([
            'data' => collect($rows->items())->map(function (Quotation $quote) {
                return [
                    'id' => $quote->id,
                    'quotation_no' => $quote->quotation_no,
                    'invoice_number' => $quote->quotation_no,
                    'customer' => $quote->customer,
                    'quotation_items' => $quote->items,
                    'grand_total' => $quote->grand_total,
                    'quoted_at' => $quote->quoted_at,
                    'created_at' => $quote->created_at,
                    'status' => $quote->status,
                    'sale_id' => $quote->sale_id,
                    'sale_invoice_no' => $quote->sale?->invoice_no,
                ];
            })->values(),
            'pagination' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->persist($request);
    }

    public function update(Request $request, Quotation $quotation): JsonResponse
    {
        if (! $quotation->isOpen()) {
            return response()->json([
                'success' => false,
                'message' => 'Converted quotations cannot be edited. Open the attached sale instead.',
            ], 422);
        }

        return $this->persist($request, $quotation);
    }

    public function destroy(Quotation $quotation)
    {
        if (! $quotation->isOpen()) {
            return back()->with('error', 'Converted quotations cannot be deleted.');
        }

        $quotation->delete();

        return back()->with('success', 'Quotation deleted.');
    }

    public function printA4(Quotation $quotation)
    {
        return $this->printView($quotation, 'prints.invoice_a4');
    }

    public function print80mm(Quotation $quotation)
    {
        return $this->printView($quotation, 'prints.invoice_80mm');
    }

    private function printView(Quotation $quotation, string $view)
    {
        $quotation->load(['customer', 'user', 'saleItems.product.unit', 'saleItems.product.panaflexSpec']);
        $settings = CompanySetting::first();
        $sale = $quotation;
        $docKind = 'quotation';
        $docTitle = 'Quotation';
        $docNoLabel = 'QOT-No';

        return view($view, compact('sale', 'settings', 'docKind', 'docTitle', 'docNoLabel'));
    }

    private function persist(Request $request, ?Quotation $quotation = null): JsonResponse
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.type' => 'required|in:simple,panaflex_roll,custom',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.rate' => 'required|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.tax' => 'nullable|numeric|min:0',
            'items.*.length' => 'nullable|numeric|min:0',
            'items.*.length_unit' => 'nullable|in:m,ft',
            'items.*.width' => 'nullable|numeric|min:0',
            'items.*.width_unit' => 'nullable|in:in,ft',
            'items.*.description' => 'nullable|string|max:500',
            'discount_total' => 'nullable|numeric|min:0',
            'tax_total' => 'nullable|numeric|min:0',
            'customer_id' => 'nullable|exists:customers,id',
            'invoice_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
            'system_description' => 'nullable|string',
            'custom_customer_name' => 'nullable|string|max:255',
        ]);

        return DB::transaction(function () use ($request, $quotation) {
            $lines = $this->mapItems($request->items);
            $subtotal = collect($lines)->sum('line_total');
            $discountTotal = (float) ($request->discount_total ?? 0);
            $taxTotal = (float) ($request->tax_total ?? 0);
            $billTotal = $subtotal - $discountTotal + $taxTotal;

            $customerId = $request->customer_id;
            if (! $customerId) {
                $walkIn = Customer::where('name', 'Walk-in Customer')->first();
                $customerId = $walkIn?->id;
            }

            $notes = $request->notes;
            if ($request->filled('custom_customer_name')) {
                $notes = trim(($notes ? $notes."\n" : '').'Walk-in Name: '.$request->custom_customer_name);
            }

            $quotedAt = $request->invoice_date
                ? \Carbon\Carbon::parse($request->invoice_date)->setTimeFrom(now())
                : now();

            $payload = [
                'customer_id' => $customerId,
                'user_id' => Auth::id(),
                'quoted_at' => $quotedAt,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_total' => $taxTotal,
                'bill_total' => $billTotal,
                'grand_total' => $billTotal,
                'status' => Quotation::STATUS_OPEN,
                'custom_customer_name' => $request->custom_customer_name,
                'notes' => $notes,
                'system_description' => $request->system_description,
            ];

            if ($quotation) {
                $quotation->update($payload);
                $quotation->items()->delete();
            } else {
                $payload['quotation_no'] = Quotation::generateNumber();
                $quotation = Quotation::create($payload);
            }

            foreach ($lines as $line) {
                QuotationItem::create(array_merge($line, [
                    'quotation_id' => $quotation->id,
                ]));
            }

            return response()->json([
                'success' => true,
                'quotation_id' => $quotation->id,
                'quotation_no' => $quotation->quotation_no,
                'grand_total' => $quotation->grand_total,
                'printable_urls' => [
                    'a4' => route('quotations.print.a4', $quotation->id),
                    '80mm' => route('quotations.print.80mm', $quotation->id),
                ],
                'preview_urls' => [
                    'a4' => route('quotations.print.a4', $quotation->id),
                    '80mm' => route('quotations.print.80mm', $quotation->id),
                ],
            ]);
        });
    }

    private function mapItems(array $items): array
    {
        $mapped = [];

        foreach ($items as $item) {
            $itemDescription = $item['description'] ?? '';

            if (($item['type'] ?? '') === 'custom' || empty($item['product_id'])) {
                $descriptionToStore = $item['name'] ?? 'Custom Item';
                if ($itemDescription) {
                    $descriptionToStore .= '|'.$itemDescription;
                }

                $width = (float) ($item['width'] ?? 0);
                $height = (float) ($item['height'] ?? $item['length'] ?? 0);
                $qty = (float) $item['qty'];
                $rate = (float) $item['rate'];
                $discount = (float) ($item['discount'] ?? 0);
                $isArea = $width > 0 && $height > 0;
                $unitsSqFt = $isArea ? $width * $height * $qty : 0;
                $lineTotal = $isArea ? ($unitsSqFt * $rate) - $discount : ($qty * $rate) - $discount;

                $mapped[] = [
                    'product_id' => null,
                    'description' => $descriptionToStore,
                    'quantity' => $qty,
                    'rate' => $rate,
                    'discount' => $discount,
                    'tax' => $item['tax'] ?? 0,
                    'units_sqft' => $isArea ? $unitsSqFt : 0,
                    'line_total' => $lineTotal,
                    'length_input' => $height > 0 ? $height : null,
                    'length_unit' => $isArea ? 'ft' : null,
                    'width_input' => $width > 0 ? $width : null,
                    'width_unit' => $isArea ? 'ft' : null,
                ];

                continue;
            }

            $userDescription = $item['description'] ?? null;
            if (($item['type'] ?? '') === 'panaflex_roll' && isset($item['length'], $item['width'])) {
                $unitsSqFt = AreaService::calcAreaSqFt(
                    $item['length'] ?? 1,
                    $item['length_unit'] ?? 'ft',
                    $item['width'] ?? 1,
                    $item['width_unit'] ?? 'ft',
                    $item['qty']
                );
            } else {
                $unitsSqFt = (float) $item['qty'];
            }

            $lineTotal = ($unitsSqFt * $item['rate']) - ($item['discount'] ?? 0) + ($item['tax'] ?? 0);

            $mapped[] = [
                'product_id' => $item['product_id'],
                'description' => $userDescription,
                'quantity' => $item['qty'],
                'rate' => $item['rate'],
                'discount' => $item['discount'] ?? 0,
                'tax' => $item['tax'] ?? 0,
                'units_sqft' => $unitsSqFt,
                'line_total' => $lineTotal,
                'length_input' => $item['length'] ?? null,
                'length_unit' => $item['length_unit'] ?? null,
                'width_input' => $item['width'] ?? null,
                'width_unit' => $item['width_unit'] ?? null,
            ];
        }

        return $mapped;
    }
}
