<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ddd; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { font-size: 9px; text-transform: uppercase; color: #555; }
        .num { text-align: right; white-space: nowrap; }
    </style>
</head>
<body>
    <h1>Expense ledger</h1>
    <table>
        <thead>
            <tr>
                <th>Ref</th>
                <th>Date</th>
                <th>Vendor</th>
                <th>Memo</th>
                <th>Allocation</th>
                <th>Status</th>
                <th class="num">Total</th>
                <th class="num">Paid</th>
                <th class="num">Due</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['expense_number'] }}</td>
                    <td>{{ $row['expense_date'] }}</td>
                    <td>{{ $row['vendor_name'] }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['department_or_project'] }}</td>
                    <td>{{ $row['payment_status'] }}</td>
                    <td class="num">{{ $row['amount'] }}</td>
                    <td class="num">{{ $row['paid_amount'] }}</td>
                    <td class="num">{{ $row['balance'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
