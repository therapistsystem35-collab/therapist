import { useMutation, useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { SimpleBarChart } from '../../components/charts/SimpleBarChart';
import { TransactionCategoriesSection } from '../../components/physio/TransactionCategoriesSection';
import { Alert, Button, Loading, PageHeader, SelectField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchIncomeStatement,
    queuePhysioExport,
    type AnalyticsPeriod,
} from '../../lib/physio/analyticsApi';

export function IncomeStatementPage() {
    const [period, setPeriod] = useState<AnalyticsPeriod>('monthly');
    const [currency, setCurrency] = useState<'USD' | 'LBP'>('USD');
    const [exportMessage, setExportMessage] = useState<string | null>(null);

    const query = useQuery({
        queryKey: ['physio', 'income-statement', period, currency],
        queryFn: () => fetchIncomeStatement({ period, currency }),
    });

    const exportMutation = useMutation({
        mutationFn: () =>
            queuePhysioExport('income_statement_pdf', { period, currency }),
        onSuccess: (result) => setExportMessage(`${result.title}. ${result.body}`),
        onError: (error) =>
            setExportMessage(error instanceof ApiError ? error.message : 'Export failed'),
    });

    const errorMessage = useMemo(() => {
        if (!query.error) {
            return undefined;
        }
        return query.error instanceof ApiError ? query.error.message : 'Failed to load income statement';
    }, [query.error]);

    const data = query.data;

    return (
        <div className="space-y-4">
            <PageHeader
                title="Income statement"
                description="Revenue, expenses, and margin for the selected period."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <SelectField
                            label="Period"
                            value={period}
                            onChange={(event) => setPeriod(event.target.value as AnalyticsPeriod)}
                            options={[
                                { value: 'weekly', label: 'This week' },
                                { value: 'monthly', label: 'This month' },
                                { value: 'yearly', label: 'This year' },
                            ]}
                        />
                        <SelectField
                            label="Currency"
                            value={currency}
                            onChange={(event) => setCurrency(event.target.value as 'USD' | 'LBP')}
                            options={[
                                { value: 'USD', label: 'USD' },
                                { value: 'LBP', label: 'LBP' },
                            ]}
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            disabled={!data?.document_exports_enabled}
                            onClick={() => exportMutation.mutate()}
                        >
                            Export PDF
                        </Button>
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load statement">
                    {errorMessage}
                </Alert>
            ) : null}
            {exportMessage ? <Alert tone="info" title="Export">{exportMessage}</Alert> : null}
            {query.isLoading ? <Loading label="Loading statement…" /> : null}

            {data ? (
                <>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {[
                            ['Revenue', data.total_revenue],
                            ['Expenses', data.total_expenses],
                            ['Net profit', data.net_profit],
                            ['Margin %', data.margin_percent],
                        ].map(([label, value]) => (
                            <div key={String(label)} className="rounded-lg border border-zinc-200 bg-white p-4">
                                <p className="text-xs font-medium uppercase tracking-wide text-zinc-500">
                                    {label}
                                </p>
                                <p className="mt-1 text-2xl font-semibold text-zinc-900">
                                    {typeof value === 'number' ? value.toFixed(2) : String(value)}
                                </p>
                            </div>
                        ))}
                    </div>

                    <section className="rounded-lg border border-zinc-200 bg-white p-4">
                        <h2 className="mb-3 text-base font-semibold text-zinc-900">Income vs expenses</h2>
                        <SimpleBarChart
                            labels={data.series.map((row) => row.label)}
                            datasets={[
                                {
                                    label: 'Income',
                                    data: data.series.map((row) => row.income),
                                    backgroundColor: '#639922',
                                },
                                {
                                    label: 'Expense',
                                    data: data.series.map((row) => row.expense),
                                    backgroundColor: '#DC2626',
                                },
                            ]}
                        />
                    </section>

                    <section className="rounded-lg border border-zinc-200 bg-white p-4">
                        <h2 className="mb-3 text-base font-semibold text-zinc-900">Expense breakdown</h2>
                        {data.expense_breakdown.length === 0 ? (
                            <p className="text-sm text-zinc-500">No expenses in this period.</p>
                        ) : (
                            <ul className="divide-y divide-zinc-100 text-sm">
                                {data.expense_breakdown.map((row) => (
                                    <li key={row.category} className="flex justify-between py-2">
                                        <span>{row.category}</span>
                                        <span className="font-medium">{row.total.toFixed(2)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </>
            ) : null}

            <TransactionCategoriesSection />
        </div>
    );
}
