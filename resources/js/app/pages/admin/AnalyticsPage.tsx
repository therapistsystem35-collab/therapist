import { useMutation, useQueries, useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Alert, Button, Loading, PageHeader, SelectField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchAdminAnalyticsOptions,
    fetchAdminAnalyticsSection,
    queueAdminExport,
} from '../../lib/admin/analyticsApi';

const PRIMARY_SECTIONS = ['kpi_primary', 'revenue', 'kpi_secondary', 'sessions'] as const;

export function AdminAnalyticsPage() {
    const [period, setPeriod] = useState('30_days');
    const [exportMessage, setExportMessage] = useState<string | null>(null);

    const optionsQuery = useQuery({
        queryKey: ['admin', 'analytics', 'options'],
        queryFn: fetchAdminAnalyticsOptions,
    });

    const sectionQueries = useQueries({
        queries: PRIMARY_SECTIONS.map((section) => ({
            queryKey: ['admin', 'analytics', section, period],
            queryFn: () => fetchAdminAnalyticsSection(section, { period }),
        })),
    });

    const exportMutation = useMutation({
        mutationFn: () => queueAdminExport({ type: 'analytics_csv', period }),
        onSuccess: (result) => setExportMessage(`${result.title}. ${result.body}`),
        onError: (error) =>
            setExportMessage(error instanceof ApiError ? error.message : 'Export failed'),
    });

    const errorMessage = useMemo(() => {
        const err = optionsQuery.error ?? sectionQueries.find((q) => q.error)?.error;
        if (!err) {
            return undefined;
        }
        return err instanceof ApiError ? err.message : 'Failed to load admin analytics';
    }, [optionsQuery.error, sectionQueries]);

    return (
        <div className="space-y-4">
            <PageHeader
                title="Admin analytics"
                description="Platform KPIs and chart sections."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <SelectField
                            label="Period"
                            value={period}
                            onChange={(event) => setPeriod(event.target.value)}
                            options={(optionsQuery.data?.meta.presets ?? ['30_days']).map((preset) => ({
                                value: preset,
                                label: preset.replace('_', ' '),
                            }))}
                        />
                        <Button
                            type="button"
                            variant="secondary"
                            busy={exportMutation.isPending}
                            onClick={() => exportMutation.mutate()}
                        >
                            Export CSV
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

            {sectionQueries.some((q) => q.isLoading) ? <Loading label="Loading sections…" /> : null}

            <div className="grid gap-3 lg:grid-cols-2">
                {sectionQueries.map((query, index) => {
                    const section = PRIMARY_SECTIONS[index];
                    const payload = query.data?.data ?? {};
                    const keys = Object.keys(payload).slice(0, 8);

                    return (
                        <section key={section} className="rounded-lg border border-zinc-200 bg-white p-4">
                            <h2 className="text-base font-semibold capitalize text-zinc-900">
                                {section.replaceAll('_', ' ')}
                            </h2>
                            {keys.length === 0 ? (
                                <p className="mt-2 text-sm text-zinc-500">No metrics.</p>
                            ) : (
                                <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                                    {keys.map((key) => (
                                        <div key={key}>
                                            <dt className="text-zinc-500">{key}</dt>
                                            <dd className="font-medium text-zinc-900">
                                                {typeof payload[key] === 'object'
                                                    ? JSON.stringify(payload[key]).slice(0, 80)
                                                    : String(payload[key])}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </section>
                    );
                })}
            </div>
        </div>
    );
}
