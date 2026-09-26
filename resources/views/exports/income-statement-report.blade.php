{{-- Income Statement PDF export — dompdf: inline CSS only, table layouts. --}}
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>TheraLink Income Statement</title>
<style>
    @include('exports.partials.base-styles', [
        'accent' => '#1a6b9e',
        'bodyFontSize' => '11px',
        'bodyColor' => '#111827',
        'logoWidth' => '160px',
        'pagePadding' => '28px 32px 40px',
        'sectionMb' => '14px',
        'sectionTitleSize' => '10px',
        'tableFontSize' => '10px',
        'thFontSize' => '9px',
        'thPad' => '4px 6px',
        'tdPad' => '5px 6px',
        'headerPadBottom' => '10px',
        'headerMarginBottom' => '14px',
    ])

    .meta { font-size: 10px; color: #6b7280; margin-bottom: 16px; line-height: 1.6; }

    .summary-block { width: 100%; margin-bottom: 14px; }
    .summary-block td { width: 25%; text-align: center; padding: 10px 4px; border: 0.5px solid #e5e7eb; background: #f9fafb; }
    .summary-value { font-size: 16px; font-weight: bold; color: #111827; }
    .summary-label { font-size: 9px; color: #9ca3af; margin-top: 3px; }
    .summary-value.positive { color: #16a34a; }
    .summary-value.negative { color: #dc2626; }

    .amount-right { text-align: right; }
</style>
</head>
<body>
<div class="page">
    @component('exports.partials.document-header', ['rightClass' => 'header-right', 'logoCellWidth' => '100px'])
        <div class="title">Income Statement</div>
        <div class="therapist">{{ $therapistName }}</div>
    @endcomponent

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

@include('exports.partials.footer-fixed', [
    'text' => 'TheraLink — Income Statement — Generated '.$generatedAt.' — Confidential',
])
</body>
</html>
