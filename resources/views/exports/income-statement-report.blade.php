{{-- Income Statement PDF export — dompdf: inline CSS only, table layouts. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>TheraLink Income Statement</title>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }

    .page { padding: 28px 32px 40px; }

    .header { width: 100%; border-bottom: 1.5px solid #1a7abf; padding-bottom: 10px; margin-bottom: 14px; }
    .header-table { width: 100%; }
    .header-table td { vertical-align: top; }
    .logo { width: 80px; height: auto; }
    .header-right { text-align: right; font-size: 10px; color: #6b7280; line-height: 1.5; }
    .header-right .title { font-size: 16px; font-weight: bold; color: #111827; }
    .header-right .therapist { font-size: 12px; color: #374151; font-weight: 600; margin-top: 4px; }

    .meta { font-size: 10px; color: #6b7280; margin-bottom: 16px; line-height: 1.6; }

    .section { margin-bottom: 14px; page-break-inside: avoid; }
    .section-title {
        font-size: 10px; font-weight: bold; color: #6b7280;
        text-transform: uppercase; letter-spacing: 0.06em;
        border-bottom: 0.5px solid #e5e7eb;
        padding-bottom: 3px; margin-bottom: 6px;
    }

    table { width: 100%; border-collapse: collapse; font-size: 10px; margin-top: 4px; }
    th { text-align: left; color: #6b7280; font-weight: 600; padding: 4px 6px;
         border-bottom: 0.5px solid #e5e7eb; font-size: 9px; }
    td { padding: 5px 6px; border-bottom: 0.5px solid #f3f4f6; color: #111827; vertical-align: top; }

    .summary-block { width: 100%; margin-bottom: 14px; }
    .summary-block td { width: 25%; text-align: center; padding: 10px 4px; border: 0.5px solid #e5e7eb; background: #f9fafb; }
    .summary-value { font-size: 16px; font-weight: bold; color: #111827; }
    .summary-label { font-size: 9px; color: #9ca3af; margin-top: 3px; }
    .summary-value.positive { color: #16a34a; }
    .summary-value.negative { color: #dc2626; }

    .amount-right { text-align: right; }
    .income-row td { }
    .expense-row td { }

    .footer {
        position: fixed; bottom: 0; left: 0; right: 0;
        text-align: center; font-size: 8px; color: #9ca3af;
        padding: 8px 32px;
    }
</style>
</head>
<body>
<div class="page">
    {{-- Header --}}
    <div class="header">
        <table class="header-table">
            <tr>
                <td style="width: 100px;">
                    @if ($logoDataUri !== '')
                        <img src="{{ $logoDataUri }}" class="logo" alt="TheraLink">
                    @endif
                </td>
                <td class="header-right">
                    <div class="title">Income Statement</div>
                    <div class="therapist">{{ $therapistName }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Meta --}}
    <div class="meta">
        <strong>Period:</strong> {{ $from->format('M d, Y') }} – {{ $to->format('M d, Y') }}<br>
        <strong>Generated:</strong> {{ $generatedAt }}
    </div>

    {{-- Summary block --}}
    <div class="section">
        <div class="section-title">Summary</div>
        <table class="summary-block">
            <tr>
                <td>
                    <div class="summary-value">{{ $formatter::format($statement->totalRevenue, $currency, $lbpRate) }}</div>
                    <div class="summary-label">Total Revenue</div>
                </td>
                <td>
                    <div class="summary-value">{{ $formatter::format($statement->totalExpenses, $currency, $lbpRate) }}</div>
                    <div class="summary-label">Total Expenses</div>
                </td>
                <td>
                    <div class="summary-value {{ $statement->netProfit >= 0 ? 'positive' : 'negative' }}">
                        {{ $formatter::format($statement->netProfit, $currency, $lbpRate) }}
                    </div>
                    <div class="summary-label">Net Profit</div>
                </td>
                <td>
                    <div class="summary-value {{ $statement->marginPercent >= 0 ? 'positive' : 'negative' }}">
                        {{ number_format($statement->marginPercent, 1) }}%
                    </div>
                    <div class="summary-label">Profit Margin</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Expense Breakdown --}}
    @if (!empty($expenseBreakdown))
    <div class="section">
        <div class="section-title">Expense Breakdown</div>
        <table>
            <thead>
                <tr>
                    <th>Category</th>
                    <th class="amount-right">Amount</th>
                    <th class="amount-right">% of Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($expenseBreakdown as $row)
                <tr>
                    <td>{{ $row['category'] }}</td>
                    <td class="amount-right">{{ $formatter::format($row['total'], $currency, $lbpRate) }}</td>
                    <td class="amount-right">{{ number_format($row['pct'], 1) }}%</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif

    {{-- Transactions list --}}
    @if (!empty($statement->series))
    <div class="section">
        <div class="section-title">Period Summary</div>
        <table>
            <thead>
                <tr>
                    <th>Period</th>
                    <th class="amount-right">Revenue</th>
                    <th class="amount-right">Expenses</th>
                    <th class="amount-right">Net</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($statement->series as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="amount-right">{{ $formatter::format($row['income'], $currency, $lbpRate) }}</td>
                    <td class="amount-right">{{ $formatter::format($row['expense'], $currency, $lbpRate) }}</td>
                    <td class="amount-right" style="{{ ($row['income'] - $row['expense']) >= 0 ? 'color:#16a34a' : 'color:#dc2626' }}">
                        {{ $formatter::format($row['income'] - $row['expense'], $currency, $lbpRate) }}
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

<div class="footer">
    TheraLink — Income Statement — Generated {{ $generatedAt }} — Confidential
</div>
</body>
</html>
