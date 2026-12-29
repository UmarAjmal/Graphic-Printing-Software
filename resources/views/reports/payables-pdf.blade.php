<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payables Report</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; padding: 20px; }
        h1 { margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #ddd; padding: 8px; }
        th { background: #f2f2f2; text-align: left; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ $company->company_name ?? config('app.name') }}</h1>
    <h2>Payables Aging</h2>
    <div>As of {{ $asOf->format('F j, Y') }} | Filter: {{ ucfirst($type) }}</div>
    <table>
        <thead>
            <tr>
                <th>Supplier</th>
                <th>Phone</th>
                <th class="right">0–30</th>
                <th class="right">31–60</th>
                <th class="right">61–90</th>
                <th class="right">90+</th>
                <th class="right">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach($suppliers as $row)
            <tr>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['phone'] ?? '-' }}</td>
                <td class="right">{{ number_format($row['current'] ?? 0, 2) }}</td>
                <td class="right">{{ number_format($row['days_31_60'] ?? 0, 2) }}</td>
                <td class="right">{{ number_format($row['days_61_90'] ?? 0, 2) }}</td>
                <td class="right">{{ number_format($row['days_90_plus'] ?? 0, 2) }}</td>
                <td class="right">{{ number_format($row['balance'] ?? 0, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
