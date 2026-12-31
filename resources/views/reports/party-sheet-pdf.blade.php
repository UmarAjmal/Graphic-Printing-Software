<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — {{ $sheet['party']['name'] ?? '' }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #1c404a; margin: 0; padding: 18px; }
        .head { display: table; width: 100%; border-bottom: 2px solid #1c404a; padding-bottom: 10px; margin-bottom: 14px; }
        .head-left, .head-right { display: table-cell; vertical-align: top; }
        .head-right { text-align: right; }
        .company { font-size: 16px; font-weight: bold; color: #1c404a; }
        .muted { color: #5c7380; font-size: 10px; }
        h1 { font-size: 15px; margin: 0 0 4px; color: #1c404a; }
        .stats { width: 100%; border-collapse: collapse; margin: 0 0 12px; }
        .stats td { width: 25%; padding: 8px 10px; border: 1px solid #d5e0e4; background: #f4f8f9; }
        .stats span { display: block; font-size: 9px; text-transform: uppercase; letter-spacing: .04em; color: #5c7380; }
        .stats strong { display: block; font-size: 13px; margin-top: 2px; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #1c404a; color: #fff; font-size: 9px; text-transform: uppercase; letter-spacing: .04em; text-align: left; padding: 6px 7px; }
        table.grid td { border-bottom: 1px solid #e4ecee; padding: 5px 7px; }
        .right { text-align: right; }
        .details { width: 100%; }
        .details td { padding: 6px 0; border-bottom: 1px solid #e4ecee; }
        .details td:first-child { width: 160px; color: #5c7380; }
        .foot { margin-top: 16px; font-size: 9px; color: #5c7380; }
    </style>
</head>
<body>
    @php
        $party = $sheet['party'] ?? [];
        $period = $sheet['period'] ?? [];
        $money = fn ($n) => 'Rs. '.number_format((float) $n, 2);
    @endphp
    <div class="head">
        <div class="head-left">
            <div class="company">{{ $company->company_name ?? 'Al-Raza Graphics' }}</div>
            <div class="muted">{{ $company->address ?? '' }}</div>
        </div>
        <div class="head-right">
            <h1>{{ $title }}</h1>
            <div>{{ $party['name'] ?? '' }} · {{ strtoupper($sheet['type'] ?? '') }}</div>
            <div class="muted">{{ $period['from'] ?? '' }} to {{ $period['to'] ?? '' }}</div>
        </div>
    </div>

    @if($tab === 'docs')
        <table class="stats">
            <tr>
                @foreach(($sheet['stats'] ?? []) as $stat)
                    <td>
                        <span>{{ $stat['label'] }}</span>
                        <strong>
                            @if(isset($stat['count']) && $stat['count'] !== null){{ $stat['count'] }} · @endif
                            {{ $money($stat['value'] ?? 0) }}
                        </strong>
                    </td>
                @endforeach
            </tr>
        </table>
        <table class="grid">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>{{ ($sheet['type'] ?? '') === 'supplier' ? 'Purchase ID' : 'Sale ID' }}</th>
                    <th class="right">Amount</th>
                    <th>Status</th>
                    <th>Payment</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($sheet['documents'] ?? []) as $row)
                    <tr>
                        <td>{{ is_array($row) ? ($row['date'] ?? '') : $row->date }}</td>
                        <td>{{ is_array($row) ? ($row['number'] ?? '') : $row->number }}</td>
                        <td class="right">{{ $money(is_array($row) ? ($row['amount'] ?? 0) : $row->amount) }}</td>
                        <td>{{ is_array($row) ? ($row['status'] ?? '') : $row->status }}</td>
                        <td>{{ is_array($row) ? ($row['payment_status'] ?? '') : $row->payment_status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No records found.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif($tab === 'ledger')
        <table class="grid">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Particulars</th>
                    <th class="right">Debit</th>
                    <th class="right">Credit</th>
                    <th class="right">Balance</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($sheet['ledger'] ?? []) as $row)
                    <tr>
                        <td>{{ is_array($row) ? ($row['date'] ?? '') : $row->date }}</td>
                        <td>{{ is_array($row) ? ($row['description'] ?? '') : $row->description }}</td>
                        <td class="right">{{ $money(is_array($row) ? ($row['debit'] ?? 0) : $row->debit) }}</td>
                        <td class="right">{{ $money(is_array($row) ? ($row['credit'] ?? 0) : $row->credit) }}</td>
                        <td class="right">{{ $money(is_array($row) ? ($row['balance'] ?? 0) : $row->balance) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No ledger rows.</td></tr>
                @endforelse
            </tbody>
        </table>
    @elseif($tab === 'items')
        <table class="grid">
            <thead>
                <tr>
                    <th>Item</th>
                    <th class="right">Qty</th>
                    <th class="right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse(($sheet['items'] ?? []) as $item)
                    <tr>
                        <td>{{ is_array($item) ? ($item['name'] ?? '') : $item->name }}</td>
                        <td class="right">{{ number_format((float) (is_array($item) ? ($item['qty'] ?? 0) : $item->qty), 2) }}</td>
                        <td class="right">{{ $money(is_array($item) ? ($item['amount'] ?? 0) : $item->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No items in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    @else
        <table class="details">
            <tr><td>Name</td><td>{{ $party['name'] ?? '—' }}</td></tr>
            <tr><td>Phone</td><td>{{ $party['phone'] ?? '—' }}</td></tr>
            <tr><td>WhatsApp</td><td>{{ $party['whatsapp'] ?? '—' }}</td></tr>
            <tr><td>Email</td><td>{{ $party['email'] ?? '—' }}</td></tr>
            <tr><td>Address</td><td>{{ $party['address'] ?? '—' }}</td></tr>
            @if(($sheet['type'] ?? '') === 'customer')
                <tr><td>Credit limit</td><td>{{ $money($party['credit_limit'] ?? 0) }}</td></tr>
            @endif
            <tr><td>Opening balance</td><td>{{ $money($party['opening_balance'] ?? 0) }}</td></tr>
            <tr><td>Current balance</td><td>{{ $money($party['balance'] ?? 0) }}</td></tr>
        </table>
    @endif

    <div class="foot">Generated {{ now()->format('d M Y h:i A') }}</div>
</body>
</html>
