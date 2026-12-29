<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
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
    <h1>{{ $title }}</h1>
    <div>{{ $period }} — {{ $start_date }} to {{ $end_date }}</div>
    <div>Generated {{ $generated_at }}</div>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Category</th>
                <th>Description</th>
                <th>Source</th>
                <th class="right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($expenses as $expense)
            <tr>
                <td>{{ optional($expense->date)->format('Y-m-d') }}</td>
                <td>{{ $expense->category->name ?? 'Uncategorized' }}</td>
                <td>{{ $expense->description }}</td>
                <td>{{ $expense->payment_source }}</td>
                <td class="right">{{ number_format($expense->amount, 2) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="4" class="right">Total</th>
                <th class="right">{{ number_format($total, 2) }}</th>
            </tr>
        </tfoot>
    </table>
</body>
</html>
