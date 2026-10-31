import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { CreateAdminPatientModal } from '../../components/admin/CreatePatientModal';
import { DataTableShell } from '../../components/lists/DataTableShell';
import { FilterBar } from '../../components/lists/FilterBar';
import { ListPager } from '../../components/lists/ListPager';
import { Badge, Button, PageHeader, SelectField, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchAdminPatients } from '../../lib/admin/patientsApi';
import { useDeferredFilters } from '../../lib/lists/useDeferredFilters';

const FILTER_DEFAULTS = {
    search: '',
    therapistSearch: '',
    case: 'all',
    account: 'all',
};

export function AdminPatientsListPage() {
    const filters = useDeferredFilters(FILTER_DEFAULTS);
    const [page, setPage] = useState(1);
    const [createOpen, setCreateOpen] = useState(false);

    const query = useQuery({
        queryKey: ['admin', 'patients', filters.applied, page],
        queryFn: () =>
            fetchAdminPatients({
                search: filters.applied.search,
                therapistSearch: filters.applied.therapistSearch,
                case: filters.applied.case,
                account: filters.applied.account,
                page,
            }),
    });

    const rows = query.data?.data ?? [];
    const meta = query.data?.meta;

    const errorMessage = useMemo(() => {
        if (!query.error) {
            return undefined;
        }

        return query.error instanceof ApiError ? query.error.message : 'Failed to load patients';
    }, [query.error]);

    return (
        <div>
            <PageHeader
                title="Patients"
                description="Admin directory — unlink/detail edits stay Filament for now."
                actions={
                    <Button type="button" onClick={() => setCreateOpen(true)}>
                        Add patient
                    </Button>
                }
            />

            <CreateAdminPatientModal open={createOpen} onClose={() => setCreateOpen(false)} />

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
                    label="Patient search"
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
                    hint="Name, email, or phone"
                />
                <TextField
                    label="Therapist"
                    name="therapist_search"
                    value={filters.draft.therapistSearch}
                    onChange={(e) => filters.setDraftField('therapistSearch', e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            setPage(1);
                            filters.apply();
                        }
                    }}
                    hint="Assigned therapist"
                />
                <SelectField
                    label="Case"
                    name="case"
                    value={filters.draft.case}
                    onChange={(e) => filters.setDraftField('case', e.target.value)}
                    options={[
                        { value: 'all', label: 'All cases' },
                        { value: 'open', label: 'Open' },
                        { value: 'closed', label: 'Closed' },
                    ]}
                />
                <SelectField
                    label="Account"
                    name="account"
                    value={filters.draft.account}
                    onChange={(e) => filters.setDraftField('account', e.target.value)}
                    options={[
                        { value: 'all', label: 'All accounts' },
                        { value: 'active', label: 'Active' },
                        { value: 'disabled', label: 'Disabled' },
                    ]}
                />
            </FilterBar>

            <DataTableShell
                loading={query.isLoading}
                fetching={query.isFetching}
                error={errorMessage}
                empty={rows.length === 0}
                filtered={filters.isActive}
                loadingLabel="Loading patients…"
                emptyTitle="No patients yet"
                emptyFilteredTitle="No patients match"
                emptyDescription="Add patients from the legacy Admin panel until Batch C."
                emptyFilteredDescription="Try clearing filters or broadening search."
            >
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-sm">
                        <thead className="border-b border-zinc-200 bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th className="px-3 py-2 font-medium">Patient</th>
                                <th className="px-3 py-2 font-medium">Therapist</th>
                                <th className="px-3 py-2 font-medium">Contact</th>
                                <th className="px-3 py-2 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row, index) => (
                                <tr
                                    key={row.id ?? `row-${index}`}
                                    className="border-b border-zinc-100 last:border-0"
                                >
                                    <td className="px-3 py-2.5">
                                        {row.id ? (
                                            <Link
                                                to={`/admin/patients/${row.id}`}
                                                className="font-medium text-sky-700 hover:underline"
                                            >
                                                {row.name}
                                            </Link>
                                        ) : (
                                            <div className="font-medium text-zinc-900">{row.name}</div>
                                        )}
                                        <div className="text-xs text-zinc-500">{row.file_no ?? '—'}</div>
                                    </td>
                                    <td className="px-3 py-2.5 text-zinc-600">
                                        {row.therapist_name ?? '—'}
                                        {row.relationship_count > 1 ? (
                                            <div className="text-xs text-zinc-500">
                                                +{row.relationship_count - 1} more
                                            </div>
                                        ) : null}
                                    </td>
                                    <td className="px-3 py-2.5 text-zinc-600">
                                        <div>{row.email ?? '—'}</div>
                                        <div className="text-xs">{row.phone ?? '—'}</div>
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <div className="flex flex-wrap gap-1">
                                            <Badge tone={row.has_open_case ? 'warning' : 'neutral'}>
                                                {row.has_open_case ? 'Open case' : 'Closed'}
                                            </Badge>
                                            <Badge tone={row.is_active ? 'success' : 'neutral'}>
                                                {row.is_active ? 'Active' : 'Disabled'}
                                            </Badge>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <ListPager
                    meta={meta}
                    rowCount={rows.length}
                    noun="patient"
                    busy={query.isFetching}
                    onPrev={() => setPage((current) => Math.max(1, current - 1))}
                    onNext={() => setPage((current) => current + 1)}
                />
            </DataTableShell>
        </div>
    );
}
