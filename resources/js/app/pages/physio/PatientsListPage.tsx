import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { DataTableShell } from '../../components/lists/DataTableShell';
import { FilterBar } from '../../components/lists/FilterBar';
import { ListPager } from '../../components/lists/ListPager';
import { CreatePatientModal } from '../../components/physio/CreatePatientModal';
import { Badge, Button, PageHeader, SelectField, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { useDeferredFilters } from '../../lib/lists/useDeferredFilters';
import { fetchPhysioPatients } from '../../lib/physio/patientsApi';

const FILTER_DEFAULTS = {
    search: '',
    case: 'all',
    account: 'all',
    practice: 'all',
};

export function PatientsListPage() {
    const filters = useDeferredFilters(FILTER_DEFAULTS);
    const [cursor, setCursor] = useState<string | null>(null);
    const [createOpen, setCreateOpen] = useState(false);

    const query = useQuery({
        queryKey: ['physio', 'patients', filters.applied, cursor],
        queryFn: () =>
            fetchPhysioPatients({
                search: filters.applied.search,
                case: filters.applied.case,
                account: filters.applied.account,
                practice: filters.applied.practice,
                cursor,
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
                description="Caseload list — pin/reorder and link-existing stay Filament for now."
                actions={
                    <Button type="button" onClick={() => setCreateOpen(true)}>
                        Add patient
                    </Button>
                }
            />

            <CreatePatientModal open={createOpen} onClose={() => setCreateOpen(false)} />

            <FilterBar
                busy={query.isFetching && !query.isLoading}
                clearVisible={filters.isActive}
                onApply={() => {
                    setCursor(null);
                    filters.apply();
                }}
                onClear={() => {
                    setCursor(null);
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
                            setCursor(null);
                            filters.apply();
                        }
                    }}
                    hint="At least 2 characters"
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
                    label="Portal"
                    name="account"
                    value={filters.draft.account}
                    onChange={(e) => filters.setDraftField('account', e.target.value)}
                    options={[
                        { value: 'all', label: 'All portals' },
                        { value: 'active', label: 'Active' },
                        { value: 'not_activated', label: 'Not activated' },
                    ]}
                />
                <SelectField
                    label="Practice"
                    name="practice"
                    value={filters.draft.practice}
                    onChange={(e) => filters.setDraftField('practice', e.target.value)}
                    options={[
                        { value: 'all', label: 'All practices' },
                        { value: 'clinic', label: 'Clinic' },
                        { value: 'private', label: 'Private' },
                        { value: 'both', label: 'Both' },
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
                emptyDescription="Add patients from the legacy Physio panel until create lands in React."
                emptyFilteredDescription="Try clearing search or changing filters."
            >
                <div className="overflow-x-auto">
                    <table className="min-w-full text-left text-sm">
                        <thead className="border-b border-zinc-200 bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th className="px-3 py-2 font-medium">Name</th>
                                <th className="px-3 py-2 font-medium">Phone</th>
                                <th className="px-3 py-2 font-medium">Portal</th>
                                <th className="px-3 py-2 font-medium">Case</th>
                                <th className="px-3 py-2 font-medium">Links</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((row) => (
                                <tr key={row.id} className="border-b border-zinc-100 last:border-0">
                                    <td className="px-3 py-2.5">
                                        <div className="font-medium text-zinc-900">{row.name}</div>
                                        {row.is_pinned ? <Badge tone="info">Pinned</Badge> : null}
                                    </td>
                                    <td className="px-3 py-2.5 text-zinc-600">{row.phone ?? '—'}</td>
                                    <td className="px-3 py-2.5">
                                        <Badge
                                            tone={row.portal_status === 'active' ? 'success' : 'warning'}
                                        >
                                            {row.portal_label}
                                        </Badge>
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <Badge tone={row.has_open_case ? 'info' : 'neutral'}>
                                            {row.has_open_case ? 'Open' : 'Closed'}
                                        </Badge>
                                    </td>
                                    <td className="px-3 py-2.5">
                                        <div className="flex flex-wrap gap-3">
                                            <Link
                                                to={`/physio/patients/${row.id}/cases`}
                                                className="text-sky-700 hover:underline"
                                            >
                                                Cases
                                            </Link>
                                            <Link
                                                to={`/physio/patients/${row.id}/appointments`}
                                                className="text-sky-700 hover:underline"
                                            >
                                                Appointments
                                            </Link>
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
                    onPrev={() => setCursor(meta?.prev_cursor ?? null)}
                    onNext={() => setCursor(meta?.next_cursor ?? null)}
                />
            </DataTableShell>
        </div>
    );
}
