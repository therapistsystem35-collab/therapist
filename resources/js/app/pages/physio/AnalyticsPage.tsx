import { useMutation, useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { SimpleBarChart } from '../../components/charts/SimpleBarChart';
import { Alert, Button, Loading, PageHeader, SelectField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchAnalyticsCharts,
    fetchAnalyticsSummary,
    queuePhysioExport,
    type AnalyticsPeriod,
} from '../../lib/physio/analyticsApi';

function asNumberArray(value: unknown): number[] {
    return Array.isArray(value) ? value.map((item) => Number(item) || 0) : [];
}

export function AnalyticsPage() {
    const [period, setPeriod] = useState<AnalyticsPeriod>('monthly');
    const [exportMessage, setExportMessage] = useState<string | null>(null);

    const summaryQuery = useQuery({
        queryKey: ['physio', 'analytics', 'summary', period],
        queryFn: () => fetchAnalyticsSummary({ period }),
    });

    const chartsQuery = useQuery({
        queryKey: ['physio', 'analytics', 'charts', period],
        queryFn: () => fetchAnalyticsCharts({ period }),
    });

    const exportMutation = useMutation({
        mutationFn: (type: 'analytics_pdf' | 'analytics_xlsx' | 'inactive_patients_xlsx') =>
            queuePhysioExport(type, { period }),
        onSuccess: (result) => setExportMessage(`${result.title}. ${result.body}`),
        onError: (error) =>
            setExportMessage(error instanceof ApiError ? error.message : 'Export failed'),
    });

    const errorMessage = useMemo(() => {
        const err = summaryQuery.error ?? chartsQuery.error;
        if (!err) {
            return undefined;
        }
        return err instanceof ApiError ? err.message : 'Failed to load analytics';
    }, [summaryQuery.error, chartsQuery.error]);

    const summary = summaryQuery.data;
    const charts = chartsQuery.data;
    const cards = summary?.stat_cards as Record<string, number | string | boolean> | null;

    const statusLabels = (charts?.appointments_by_status.labels as string[] | undefined) ?? [];
    const statusDatasets = [
        {
            label: 'Completed',
            data: asNumberArray(charts?.appointments_by_status.completed),
            backgroundColor: '#639922',
        },
        {
            label: 'Missed',
            data: asNumberArray(charts?.appointments_by_status.missed),
            backgroundColor: '#DC2626',
        },
        {
            label: 'Cancelled',
            data: asNumberArray(charts?.appointments_by_status.cancelled),
            backgroundColor: '#A1A1AA',
        },
    ];

    return (
        <div className="space-y-4">
            <PageHeader
                title="Analytics"
                description="Practice metrics and charts for the selected period."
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
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            disabled={!summary?.exports_enabled}
                            onClick={() => exportMutation.mutate('analytics_pdf')}
                        >
                            Export PDF
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            disabled={!summary?.exports_enabled}
                            onClick={() => exportMutation.mutate('analytics_xlsx')}
                        >
                            Export Excel
                        </Button>
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load analytics">
                    {errorMessage}
                </Alert>
            ) : null}
            {exportMessage ? <Alert tone="info" title="Export">{exportMessage}</Alert> : null}

            {summaryQuery.isLoading ? <Loading label="Loading summary…" /> : null}

            {cards ? (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ['Sessions completed', cards.sessions_completed],
                        ['Active patients', cards.active_patients],
                        ['New patients', cards.new_patients],
                        ['Sessions in period', cards.sessions_in_period],
                    ].map(([label, value]) => (
                        <div key={String(label)} className="rounded-lg border border-zinc-200 bg-white p-4">
                            <p className="text-xs font-medium uppercase tracking-wide text-zinc-500">
                                {label}
                            </p>
                            <p className="mt-1 text-2xl font-semibold text-zinc-900">{String(value ?? '—')}</p>
                        </div>
                    ))}
                </div>
            ) : null}

            {summary?.key_insight && typeof summary.key_insight === 'object' && !Array.isArray(summary.key_insight) ? (
                <Alert tone="info" title="Insight">
                    {String((summary.key_insight as { text?: string }).text ?? '—')}
                </Alert>
            ) : null}

            <section className="rounded-lg border border-zinc-200 bg-white p-4">
                <h2 className="mb-3 text-base font-semibold text-zinc-900">Appointments by status</h2>
                {chartsQuery.isLoading ? <Loading label="Loading charts…" /> : null}
                {charts ? (
                    <SimpleBarChart
                        labels={statusLabels}
                        datasets={statusDatasets}
                        emptyLabel={
                            charts.appointments_by_status.has_data
                                ? 'No chart points'
                                : 'No appointment data in this period'
                        }
                    />
                ) : null}
            </section>

            {charts && !charts.locked.busiest_days ? (
                <section className="rounded-lg border border-zinc-200 bg-white p-4">
                    <h2 className="mb-3 text-base font-semibold text-zinc-900">Busiest days</h2>
                    <SimpleBarChart
                        labels={(charts.busiest_days.labels as string[] | undefined) ?? []}
                        datasets={[
                            {
                                label: 'Sessions',
                                data: asNumberArray(charts.busiest_days.values ?? charts.busiest_days.counts),
                                backgroundColor: '#1A6B9E',
                            },
                        ]}
                    />
                </section>
            ) : null}
        </div>
    );
}
