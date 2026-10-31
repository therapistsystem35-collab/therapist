import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { CreateTherapistModal } from '../../components/admin/CreateTherapistModal';
import { DataTableShell } from '../../components/lists/DataTableShell';
import { FilterBar } from '../../components/lists/FilterBar';
import { ListPager } from '../../components/lists/ListPager';
import { Badge, Button, PageHeader, SelectField, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchAdminPlanOptions, fetchAdminTherapists } from '../../lib/admin/therapistsApi';
import { useDeferredFilters } from '../../lib/lists/useDeferredFilters';

const FILTER_DEFAULTS = {
    search: '',
    status: 'all',
    planId: 'all',
    endingWithin: 'all',
};

export function TherapistsListPage() {
    const filters = useDeferredFilters(FILTER_DEFAULTS);
    const [page, setPage] = useState(1);
    const [createOpen, setCreateOpen] = useState(false);

    const plansQuery = useQuery({
        queryKey: ['admin', 'plans'],
        queryFn: fetchAdminPlanOptions,
        staleTime: 60_000,
    });

    const query = useQuery({
        queryKey: ['admin', 'therapists', filters.applied, page],
        queryFn: () =>
            fetchAdminTherapists({
                search: filters.applied.search,
                status: filters.applied.status,
                planId: filters.applied.planId,
                endingWithin: filters.applied.endingWithin,
                page,
            }),
    });

    const rows = query.data?.data ?? [];
    const meta = query.data?.meta;

    const planOptions = useMemo(() => {
        const fromApi = (plansQuery.data ?? []).map((plan) => ({
            value: String(plan.id),
            label: plan.name,
        }));

        return [{ value: 'all', label: 'All plans' }, ...fromApi];
    }, [plansQuery.data]);

    const errorMessage = useMemo(() => {
        if (!query.error) {
            return undefined;
        }

        return query.error instanceof ApiError ? query.error.message : 'Failed to load therapists';
    }, [query.error]);

    return (
        <div>
            <PageHeader
                title="Therapists"
                description="Admin therapist directory."
                actions={
                    <Button type="button" onClick={() => setCreateOpen(true)}>
                        Add therapist
                    </Button>
                }
            />

            <CreateTherapistModal open={createOpen} onClose={() => setCreateOpen(false)} />

            <FilterBar
                busy={query.isFetching && !query.isLoading}
                clearVisible={filters.isActive}
                onApply={() => {
                    setPage(1);
                    filters.apply();
                }}
                onClear={() => {
                    setPage(1);
                    filters.clear();
                }}
            >
                <TextField
                    label="Search"
                    name="search"
                    value={filters.draft.search}
                    onChange={(e) => filters.setDraftField('search', e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            setPage(1);
                            filters.apply();
                        }
                    }}
                    hint="Name or email"
                />
                <SelectField
                    label="Status"
                    name="status"
                    value={filters.draft.status}
                    onChange={(e) => filters.setDraftField('status', e.target.value)}
                    options={[
                        { value: 'all', label: 'All' },
                        { value: 'active', label: 'Active' },
                        { value: 'suspended', label: 'Suspended' },
                    ]}
                />
                <SelectField
                    label="Plan"
                    name="plan_id"
                    value={filters.draft.planId}
                    onChange={(e) => filters.setDraftField('planId', e.target.value)}
                    options={planOptions}
                />
                <SelectField
                    label="Ending within"
                    name="ending_within"
                    value={filters.draft.endingWithin}
                    onChange={(e) => filters.setDraftField('endingWithin', e.target.value)}
                    options={[
                        { value: 'all', label: 'Any time' },
                        { value: 'today', label: 'Today' },
                        { value: 'week', label: 'This week' },
                        { value: 'month', label: 'This month' },
                    ]}
                />
            </FilterBar>

            <DataTableShell
                loading={query.isLoading}
                fetching={query.isFetching}
                error={errorMessage}
                empty={rows.length === 0}
                filtered={filters.isActive}
                loadingLabel="Loading therapists…"
                emptyTitle="No therapists yet"
                emptyFilteredTitle="No therapists match"
                emptyDescription="Create therapists from the legacy Admin panel until Batch C."
                emptyFilteredDescription="Try clearing filters or broadening search."
            >
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-sm">
                        <thead className="border-b border-zinc-200 bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th className="px-3 py-2 font-medium">Name</th>
                                <th className="px-3 py-2 font-medium">Contact</th>
                                <th className="px-3 py-2 font-medium">Plan</th>
                                <th className="px-3 py-2 font-medium">Account</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.id} className="border-b border-zinc-100 last:border-0">
                                    <td className="px-3 py-2.5">
                                        <Link
                                            to={`/admin/therapists/${row.id}`}
                                            className="font-medium text-sky-700 hover:underline"
                                        >
                                            {row.name}
                                        </Link>
                                        <div className="text-xs text-zinc-500">{row.type ?? '—'}</div>
                                    </td>
                                    <td className="px-3 py-2.5 text-zinc-600">
                                        <div>{row.email ?? '—'}</div>
                                        <div className="text-xs">{row.phone ?? '—'}</div>
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <Badge tone={row.subscription_active ? 'success' : 'danger'}>
                                            {row.plan_name ?? (row.subscription_active ? 'Active' : 'None')}
                                        </Badge>
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <Badge tone={row.is_active ? 'success' : 'neutral'}>
                                            {row.is_active ? 'Active' : 'Suspended'}
                                        </Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <ListPager
                    meta={meta}
                    rowCount={rows.length}
                    noun="therapist"
                    busy={query.isFetching}
                    onPrev={() => setPage((current) => Math.max(1, current - 1))}
                    onNext={() => setPage((current) => current + 1)}
                />
            </DataTableShell>
        </div>
    );
}
