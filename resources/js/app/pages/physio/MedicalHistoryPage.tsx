import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, useParams } from 'react-router-dom';
import {
    Alert,
    Button,
    EmptyState,
    FormFieldError,
    FormModal,
    Loading,
    PageHeader,
    TextField,
} from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchPatient } from '../../lib/physio/casesApi';
import {
    createHistoryRecord,
    deleteHistoryRecord,
    fetchMedicalHistory,
    updateHistoryRecord,
    updateSleepPattern,
    type MedicalHistorySection,
} from '../../lib/physio/medicalHistoryApi';

const TABS: { id: MedicalHistorySection | 'sleep'; label: string }[] = [
    { id: 'chronic', label: 'Chronic' },
    { id: 'allergy', label: 'Allergies' },
    { id: 'surgical', label: 'Surgical' },
    { id: 'rehab', label: 'Rehab' },
    { id: 'medications', label: 'Medications' },
    { id: 'sleep', label: 'Sleep' },
];

type NamedForm = { name: string; since: string; notes: string };
type SurgicalForm = {
    surgery_name: string;
    surgery_date: string;
    hospital: string;
    surgeon: string;
    notes: string;
};
type RehabForm = {
    condition: string;
    treatment_type: string;
    duration: string;
    clinic: string;
    notes: string;
};
type MedForm = {
    name: string;
    dosage: string;
    frequency: string;
    start_date: string;
    end_date: string;
};

const emptyNamed = (): NamedForm => ({ name: '', since: '', notes: '' });
const emptySurgical = (): SurgicalForm => ({
    surgery_name: '',
    surgery_date: '',
    hospital: '',
    surgeon: '',
    notes: '',
});
const emptyRehab = (): RehabForm => ({
    condition: '',
    treatment_type: '',
    duration: '',
    clinic: '',
    notes: '',
});
const emptyMed = (): MedForm => ({
    name: '',
    dosage: '',
    frequency: '',
    start_date: '',
    end_date: '',
});

export function MedicalHistoryPage() {
    const { patientId = '' } = useParams();
    const queryClient = useQueryClient();
    const [tab, setTab] = useState<(typeof TABS)[number]['id']>('chronic');
    const [createOpen, setCreateOpen] = useState(false);
    const [editId, setEditId] = useState<string | null>(null);
    const [namedForm, setNamedForm] = useState<NamedForm>(emptyNamed);
    const [surgicalForm, setSurgicalForm] = useState<SurgicalForm>(emptySurgical);
    const [rehabForm, setRehabForm] = useState<RehabForm>(emptyRehab);
    const [medForm, setMedForm] = useState<MedForm>(emptyMed);
    const [sleepForm, setSleepForm] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});

    const patientQuery = useQuery({
        queryKey: ['physio', 'patient', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPatient(patientId),
    });

    const historyQuery = useQuery({
        queryKey: ['physio', 'medical-history', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchMedicalHistory(patientId),
    });

    const bundle = historyQuery.data;

    useEffect(() => {
        if (bundle && tab === 'sleep') {
            setSleepForm(bundle.sleep_pattern ?? '');
        }
    }, [bundle, tab]);

    const invalidate = async (): Promise<void> => {
        await queryClient.invalidateQueries({ queryKey: ['physio', 'medical-history', patientId] });
    };

    const saveMutation = useMutation({
        mutationFn: async () => {
            if (tab === 'sleep') {
                return updateSleepPattern(patientId, sleepForm.trim() === '' ? null : sleepForm);
            }

            const section = tab as MedicalHistorySection;
            const payload =
                section === 'chronic' || section === 'allergy'
                    ? {
                          name: namedForm.name,
                          since: namedForm.since || null,
                          notes: namedForm.notes || null,
                      }
                    : section === 'surgical'
                      ? {
                            surgery_name: surgicalForm.surgery_name,
                            surgery_date: surgicalForm.surgery_date || null,
                            hospital: surgicalForm.hospital || null,
                            surgeon: surgicalForm.surgeon || null,
                            notes: surgicalForm.notes || null,
                        }
                      : section === 'rehab'
                        ? {
                              condition: rehabForm.condition,
                              treatment_type: rehabForm.treatment_type || null,
                              duration: rehabForm.duration || null,
                              clinic: rehabForm.clinic || null,
                              notes: rehabForm.notes || null,
                          }
                        : {
                              name: medForm.name,
                              dosage: medForm.dosage || null,
                              frequency: medForm.frequency || null,
                              start_date: medForm.start_date || null,
                              end_date: medForm.end_date || null,
                          };

            if (editId) {
                return updateHistoryRecord(patientId, section, editId, payload);
            }

            return createHistoryRecord(patientId, section, payload);
        },
        onSuccess: async () => {
            setFieldErrors({});
            setCreateOpen(false);
            setEditId(null);
            await invalidate();
        },
        onError: (error) => {
            if (error instanceof ApiError) {
                setFieldErrors(error.fieldErrors ?? {});
            }
        },
    });

    const deleteMutation = useMutation({
        mutationFn: async ({
            section,
            id,
        }: {
            section: MedicalHistorySection;
            id: string;
        }) => deleteHistoryRecord(patientId, section, id),
        onSuccess: invalidate,
    });

    const errorMessage = useMemo(() => {
        const err = patientQuery.error ?? historyQuery.error;
        if (!err) {
            return undefined;
        }

        return err instanceof ApiError ? err.message : 'Failed to load medical history';
    }, [patientQuery.error, historyQuery.error]);

    function openCreate(): void {
        setEditId(null);
        setNamedForm(emptyNamed());
        setSurgicalForm(emptySurgical());
        setRehabForm(emptyRehab());
        setMedForm(emptyMed());
        setFieldErrors({});
        setCreateOpen(true);
    }

    function openEditNamed(id: string, name: string, since: string | null, notes: string | null): void {
        setEditId(id);
        setNamedForm({ name, since: since ?? '', notes: notes ?? '' });
        setFieldErrors({});
        setCreateOpen(true);
    }

    const modalTitle =
        tab === 'chronic'
            ? editId
                ? 'Edit chronic condition'
                : 'Add chronic condition'
            : tab === 'allergy'
              ? editId
                  ? 'Edit allergy'
                  : 'Add allergy'
              : tab === 'surgical'
                ? editId
                    ? 'Edit surgery'
                    : 'Add surgery'
                : tab === 'rehab'
                  ? editId
                      ? 'Edit rehab'
                      : 'Add rehab'
                  : editId
                    ? 'Edit medication'
                    : 'Add medication';

    return (
        <div className="space-y-4">
            <PageHeader
                title={
                    patientQuery.data
                        ? `${patientQuery.data.name} — Medical history`
                        : 'Medical history'
                }
                description="Chronic conditions, allergies, surgical and rehab history, medications, and sleep."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link
                            to={`/physio/patients/${patientId}/cases`}
                            className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
                        >
                            Cases
                        </Link>
                        {tab !== 'sleep' ? (
                            <Button type="button" onClick={openCreate}>
                                Add
                            </Button>
                        ) : null}
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load medical history">
                    {errorMessage}
                </Alert>
            ) : null}

            <div className="flex flex-wrap gap-2">
                {TABS.map((item) => (
                    <button
                        key={item.id}
                        type="button"
                        className={`rounded-md px-3 py-1.5 text-sm ring-1 ring-zinc-300 ${
                            tab === item.id ? 'bg-sky-50 font-semibold text-sky-800' : 'bg-white'
                        }`}
                        onClick={() => {
                            setTab(item.id);
                            if (item.id === 'sleep' && bundle) {
                                setSleepForm(bundle.sleep_pattern ?? '');
                            }
                        }}
                    >
                        {item.label}
                        {bundle && item.id !== 'sleep'
                            ? ` (${bundle.counts[item.id as MedicalHistorySection]})`
                            : ''}
                    </button>
                ))}
            </div>

            {historyQuery.isLoading || patientQuery.isLoading ? (
                <Loading label="Loading medical history…" />
            ) : null}

            {bundle && tab === 'chronic' ? (
                <RecordList
                    emptyTitle="No chronic conditions"
                    rows={bundle.chronic.map((row) => ({
                        id: row.id,
                        title: row.name,
                        meta: [row.since, row.notes].filter(Boolean).join(' · '),
                    }))}
                    onEdit={(id) => {
                        const row = bundle.chronic.find((item) => item.id === id);
                        if (row) {
                            openEditNamed(row.id, row.name, row.since, row.notes);
                        }
                    }}
                    onDelete={(id) => deleteMutation.mutate({ section: 'chronic', id })}
                    busy={deleteMutation.isPending}
                />
            ) : null}

            {bundle && tab === 'allergy' ? (
                <RecordList
                    emptyTitle="No allergies"
                    rows={bundle.allergies.map((row) => ({
                        id: row.id,
                        title: row.name,
                        meta: [row.since, row.notes].filter(Boolean).join(' · '),
                    }))}
                    onEdit={(id) => {
                        const row = bundle.allergies.find((item) => item.id === id);
                        if (row) {
                            openEditNamed(row.id, row.name, row.since, row.notes);
                        }
                    }}
                    onDelete={(id) => deleteMutation.mutate({ section: 'allergy', id })}
                    busy={deleteMutation.isPending}
                />
            ) : null}

            {bundle && tab === 'surgical' ? (
                <RecordList
                    emptyTitle="No surgical history"
                    rows={bundle.surgical.map((row) => ({
                        id: row.id,
                        title: row.surgery_name,
                        meta: [row.surgery_date, row.hospital, row.surgeon]
                            .filter(Boolean)
                            .join(' · '),
                    }))}
                    onEdit={(id) => {
                        const row = bundle.surgical.find((item) => item.id === id);
                        if (!row) {
                            return;
                        }
                        setEditId(row.id);
                        setSurgicalForm({
                            surgery_name: row.surgery_name,
                            surgery_date: row.surgery_date ?? '',
                            hospital: row.hospital ?? '',
                            surgeon: row.surgeon ?? '',
                            notes: row.notes ?? '',
                        });
                        setFieldErrors({});
                        setCreateOpen(true);
                    }}
                    onDelete={(id) => deleteMutation.mutate({ section: 'surgical', id })}
                    busy={deleteMutation.isPending}
                />
            ) : null}

            {bundle && tab === 'rehab' ? (
                <RecordList
                    emptyTitle="No prior rehab"
                    rows={bundle.rehab.map((row) => ({
                        id: row.id,
                        title: row.condition,
                        meta: [row.treatment_type, row.clinic, row.duration]
                            .filter(Boolean)
                            .join(' · '),
                    }))}
                    onEdit={(id) => {
                        const row = bundle.rehab.find((item) => item.id === id);
                        if (!row) {
                            return;
                        }
                        setEditId(row.id);
                        setRehabForm({
                            condition: row.condition,
                            treatment_type: row.treatment_type ?? '',
                            duration: row.duration ?? '',
                            clinic: row.clinic ?? '',
                            notes: row.notes ?? '',
                        });
                        setFieldErrors({});
                        setCreateOpen(true);
                    }}
                    onDelete={(id) => deleteMutation.mutate({ section: 'rehab', id })}
                    busy={deleteMutation.isPending}
                />
            ) : null}

            {bundle && tab === 'medications' ? (
                <RecordList
                    emptyTitle="No medications"
                    rows={bundle.medications.map((row) => ({
                        id: row.id,
                        title: row.name,
                        meta: [row.dosage, row.frequency, row.start_date, row.end_date]
                            .filter(Boolean)
                            .join(' · '),
                    }))}
                    onEdit={(id) => {
                        const row = bundle.medications.find((item) => item.id === id);
                        if (!row) {
                            return;
                        }
                        setEditId(row.id);
                        setMedForm({
                            name: row.name,
                            dosage: row.dosage ?? '',
                            frequency: row.frequency ?? '',
                            start_date: row.start_date ?? '',
                            end_date: row.end_date ?? '',
                        });
                        setFieldErrors({});
                        setCreateOpen(true);
                    }}
                    onDelete={(id) => deleteMutation.mutate({ section: 'medications', id })}
                    busy={deleteMutation.isPending}
                />
            ) : null}

            {bundle && tab === 'sleep' ? (
                <form
                    className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        saveMutation.mutate();
                    }}
                >
                    <label className="block text-sm font-medium text-zinc-800">
                        Sleep pattern
                        <textarea
                            className="mt-1 w-full rounded-md border border-zinc-300 px-3 py-2 text-sm"
                            rows={5}
                            value={sleepForm}
                            onChange={(event) => setSleepForm(event.target.value)}
                        />
                    </label>
                    <FormFieldError message={fieldErrors.sleep_pattern?.[0]} />
                    <Button type="submit" busy={saveMutation.isPending} busyLabel="Saving…">
                        Save sleep pattern
                    </Button>
                </form>
            ) : null}

            <FormModal
                open={createOpen && tab !== 'sleep'}
                title={modalTitle}
                onClose={() => {
                    if (!saveMutation.isPending) {
                        setCreateOpen(false);
                        setEditId(null);
                    }
                }}
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    saveMutation.mutate();
                }}
                busy={saveMutation.isPending}
                submitLabel={editId ? 'Save changes' : 'Add'}
            >
                {(tab === 'chronic' || tab === 'allergy') && (
                    <>
                        <TextField
                            label={tab === 'chronic' ? 'Condition' : 'Allergy'}
                            value={namedForm.name}
                            onChange={(event) =>
                                setNamedForm((current) => ({ ...current, name: event.target.value }))
                            }
                        />
                        <FormFieldError message={fieldErrors.name?.[0]} />
                        <TextField
                            label="Since"
                            type="date"
                            value={namedForm.since}
                            onChange={(event) =>
                                setNamedForm((current) => ({
                                    ...current,
                                    since: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Notes"
                            value={namedForm.notes}
                            onChange={(event) =>
                                setNamedForm((current) => ({
                                    ...current,
                                    notes: event.target.value,
                                }))
                            }
                        />
                    </>
                )}

                {tab === 'surgical' && (
                    <>
                        <TextField
                            label="Surgery"
                            value={surgicalForm.surgery_name}
                            onChange={(event) =>
                                setSurgicalForm((current) => ({
                                    ...current,
                                    surgery_name: event.target.value,
                                }))
                            }
                        />
                        <FormFieldError message={fieldErrors.surgery_name?.[0]} />
                        <TextField
                            label="Date"
                            type="date"
                            value={surgicalForm.surgery_date}
                            onChange={(event) =>
                                setSurgicalForm((current) => ({
                                    ...current,
                                    surgery_date: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Hospital"
                            value={surgicalForm.hospital}
                            onChange={(event) =>
                                setSurgicalForm((current) => ({
                                    ...current,
                                    hospital: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Surgeon"
                            value={surgicalForm.surgeon}
                            onChange={(event) =>
                                setSurgicalForm((current) => ({
                                    ...current,
                                    surgeon: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Notes"
                            value={surgicalForm.notes}
                            onChange={(event) =>
                                setSurgicalForm((current) => ({
                                    ...current,
                                    notes: event.target.value,
                                }))
                            }
                        />
                    </>
                )}

                {tab === 'rehab' && (
                    <>
                        <TextField
                            label="Condition"
                            value={rehabForm.condition}
                            onChange={(event) =>
                                setRehabForm((current) => ({
                                    ...current,
                                    condition: event.target.value,
                                }))
                            }
                        />
                        <FormFieldError message={fieldErrors.condition?.[0]} />
                        <TextField
                            label="Treatment type"
                            value={rehabForm.treatment_type}
                            onChange={(event) =>
                                setRehabForm((current) => ({
                                    ...current,
                                    treatment_type: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Duration"
                            value={rehabForm.duration}
                            onChange={(event) =>
                                setRehabForm((current) => ({
                                    ...current,
                                    duration: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Clinic"
                            value={rehabForm.clinic}
                            onChange={(event) =>
                                setRehabForm((current) => ({
                                    ...current,
                                    clinic: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Notes"
                            value={rehabForm.notes}
                            onChange={(event) =>
                                setRehabForm((current) => ({
                                    ...current,
                                    notes: event.target.value,
                                }))
                            }
                        />
                    </>
                )}

                {tab === 'medications' && (
                    <>
                        <TextField
                            label="Medication"
                            value={medForm.name}
                            onChange={(event) =>
                                setMedForm((current) => ({ ...current, name: event.target.value }))
                            }
                        />
                        <FormFieldError message={fieldErrors.name?.[0]} />
                        <TextField
                            label="Dosage"
                            value={medForm.dosage}
                            onChange={(event) =>
                                setMedForm((current) => ({
                                    ...current,
                                    dosage: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Frequency"
                            value={medForm.frequency}
                            onChange={(event) =>
                                setMedForm((current) => ({
                                    ...current,
                                    frequency: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="Start date"
                            type="date"
                            value={medForm.start_date}
                            onChange={(event) =>
                                setMedForm((current) => ({
                                    ...current,
                                    start_date: event.target.value,
                                }))
                            }
                        />
                        <TextField
                            label="End date"
                            type="date"
                            value={medForm.end_date}
                            onChange={(event) =>
                                setMedForm((current) => ({
                                    ...current,
                                    end_date: event.target.value,
                                }))
                            }
                        />
                    </>
                )}
            </FormModal>
        </div>
    );
}

function RecordList({
    emptyTitle,
    rows,
    onEdit,
    onDelete,
    busy,
}: {
    emptyTitle: string;
    rows: { id: string; title: string; meta: string }[];
    onEdit: (id: string) => void;
    onDelete: (id: string) => void;
    busy: boolean;
}) {
    if (rows.length === 0) {
        return <EmptyState title={emptyTitle} description="Add the first record for this section." />;
    }

    return (
        <ul className="divide-y divide-zinc-200 overflow-hidden rounded-lg border border-zinc-200 bg-white">
            {rows.map((row) => (
                <li key={row.id} className="flex items-start justify-between gap-3 px-4 py-3">
                    <div>
                        <p className="font-medium text-zinc-900">{row.title}</p>
                        {row.meta ? <p className="text-sm text-zinc-500">{row.meta}</p> : null}
                    </div>
                    <div className="flex gap-2">
                        <Button type="button" variant="secondary" onClick={() => onEdit(row.id)}>
                            Edit
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            busy={busy}
                            onClick={() => onDelete(row.id)}
                        >
                            Delete
                        </Button>
                    </div>
                </li>
            ))}
        </ul>
    );
}
