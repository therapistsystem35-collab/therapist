import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
    Alert,
    Badge,
    Button,
    EmptyState,
    FormFieldError,
    FormModal,
    Loading,
    PageHeader,
    SelectField,
    TextField,
} from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { CASE_BODY_AREAS, fetchCaseOverview, fetchPatient } from '../../lib/physio/casesApi';
import { CaseAgentBriefPanel } from '../../components/physio/CaseAgentBriefPanel';
import { PainMapModal } from '../../components/physio/PainMapModal';
import { SurveyFillModal } from '../../components/physio/SurveyFillModal';
import {
    assignCaseTemplate,
    closeCase,
    createCaseSession,
    deleteCase,
    deleteCaseDocument,
    fetchAssignableTemplates,
    fetchCaseDocuments,
    fetchCaseSessions,
    fetchCaseTemplates,
    PROGRESSION_OPTIONS,
    removeCaseTemplate,
    reopenCase,
    updateCase,
    uploadCaseDocument,
    type SessionWritePayload,
} from '../../lib/physio/caseWorkspaceApi';

export function CaseOverviewPage() {
    const { patientId = '', caseId = '' } = useParams();
    const navigate = useNavigate();
    const queryClient = useQueryClient();

    const [editOpen, setEditOpen] = useState(false);
    const [createSessionOpen, setCreateSessionOpen] = useState(false);
    const [closeOpen, setCloseOpen] = useState(false);
    const [assignOpen, setAssignOpen] = useState(false);
    const [painMapOpen, setPainMapOpen] = useState(false);
    const [fillEntryId, setFillEntryId] = useState<string | null>(null);
    const [endDate, setEndDate] = useState(() => new Date().toISOString().slice(0, 10));
    const [templateId, setTemplateId] = useState('');
    const [docCategory, setDocCategory] = useState('');
    const [editForm, setEditForm] = useState({
        title: '',
        body_area: '',
        severity: '',
        injury_type: '',
        cause: '',
        injury_date: '',
        diagnose: '',
        notes: '',
    });
    const [sessionForm, setSessionForm] = useState<SessionWritePayload>({
        session_date: new Date().toISOString().slice(0, 10),
        duration_minutes: 45,
        pain_level_before: null,
        pain_level_after: null,
        progression_evaluation: 'Not assessed',
        notes: '',
        feedback: '',
    });

    const patientQuery = useQuery({
        queryKey: ['physio', 'patient', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPatient(patientId),
    });

    const caseQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId],
        enabled: patientId !== '' && caseId !== '',
        queryFn: () => fetchCaseOverview(patientId, caseId),
    });

    const sessionsQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'sessions'],
        enabled: patientId !== '' && caseId !== '',
        queryFn: () => fetchCaseSessions(patientId, caseId),
    });

    const docsQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'documents'],
        enabled: patientId !== '' && caseId !== '',
        queryFn: () => fetchCaseDocuments(patientId, caseId),
    });

    const templatesQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'templates'],
        enabled: patientId !== '' && caseId !== '',
        queryFn: () => fetchCaseTemplates(patientId, caseId),
    });

    const assignableQuery = useQuery({
        queryKey: ['physio', 'templates', 'assignable', 'case'],
        enabled: assignOpen,
        queryFn: () => fetchAssignableTemplates('case'),
    });

    const injury = caseQuery.data;
    const patient = patientQuery.data;
    const closed = injury?.status === 'closed';

    const errorMessage = useMemo(() => {
        const err =
            patientQuery.error ??
            caseQuery.error ??
            sessionsQuery.error ??
            docsQuery.error ??
            templatesQuery.error;
        if (!err) {
            return undefined;
        }

        return err instanceof ApiError ? err.message : 'Failed to load case workspace';
    }, [
        patientQuery.error,
        caseQuery.error,
        sessionsQuery.error,
        docsQuery.error,
        templatesQuery.error,
    ]);

    const invalidateCase = async () => {
        await queryClient.invalidateQueries({ queryKey: ['physio', 'cases', patientId, caseId] });
        await queryClient.invalidateQueries({ queryKey: ['physio', 'cases', patientId] });
    };

    const updateMutation = useMutation({
        mutationFn: () =>
            updateCase(patientId, caseId, {
                title: editForm.title,
                body_area: editForm.body_area || null,
                severity: editForm.severity || null,
                injury_type: editForm.injury_type || null,
                cause: editForm.cause || null,
                injury_date: editForm.injury_date || null,
                diagnose: editForm.diagnose || null,
                notes: editForm.notes || null,
            }),
        onSuccess: async () => {
            await invalidateCase();
            setEditOpen(false);
        },
    });

    const closeMutation = useMutation({
        mutationFn: () => closeCase(patientId, caseId, endDate),
        onSuccess: async () => {
            await invalidateCase();
            setCloseOpen(false);
        },
    });

    const reopenMutation = useMutation({
        mutationFn: () => reopenCase(patientId, caseId),
        onSuccess: () => invalidateCase(),
    });

    const deleteMutation = useMutation({
        mutationFn: () => deleteCase(patientId, caseId),
        onSuccess: async () => {
            await queryClient.invalidateQueries({ queryKey: ['physio', 'cases', patientId] });
            navigate(`/physio/patients/${patientId}/cases`);
        },
    });

    const createSessionMutation = useMutation({
        mutationFn: () => createCaseSession(patientId, caseId, sessionForm),
        onSuccess: async (session) => {
            await queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'sessions'],
            });
            setCreateSessionOpen(false);
            navigate(`/physio/patients/${patientId}/cases/${caseId}/sessions/${session.id}`);
        },
    });

    const assignMutation = useMutation({
        mutationFn: () => assignCaseTemplate(patientId, caseId, templateId),
        onSuccess: async () => {
            await queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'templates'],
            });
            setAssignOpen(false);
            setTemplateId('');
        },
    });

    const removeTemplateMutation = useMutation({
        mutationFn: (entryId: string) => removeCaseTemplate(patientId, caseId, entryId),
        onSuccess: () =>
            queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'templates'],
            }),
    });

    const uploadMutation = useMutation({
        mutationFn: (file: File) =>
            uploadCaseDocument(patientId, caseId, file, docCategory.trim() || undefined),
        onSuccess: () =>
            queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'documents'],
            }),
    });

    const deleteDocMutation = useMutation({
        mutationFn: (documentId: string) => deleteCaseDocument(patientId, caseId, documentId),
        onSuccess: () =>
            queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'documents'],
            }),
    });

    const openEdit = () => {
        if (!injury) {
            return;
        }
        setEditForm({
            title: injury.title,
            body_area: injury.body_area ?? '',
            severity: injury.severity ?? '',
            injury_type: injury.injury_type ?? '',
            cause: injury.cause ?? '',
            injury_date: injury.injury_date ?? '',
            diagnose: injury.diagnose ?? '',
            notes: injury.notes ?? '',
        });
        setEditOpen(true);
    };

    return (
        <div className="space-y-4">
            <PageHeader
                title={injury?.title ?? 'Case'}
                description={
                    patient
                        ? `Case workspace for ${patient.name}`
                        : 'Case detail, sessions, documents, and templates.'
                }
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link
                            to={`/physio/patients/${patientId}/cases`}
                            className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
                        >
                            All cases
                        </Link>
                        <Button type="button" variant="secondary" onClick={() => setPainMapOpen(true)}>
                            Pain map
                        </Button>
                        {!closed ? (
                            <>
                                <Button type="button" variant="secondary" onClick={openEdit}>
                                    Edit case
                                </Button>
                                <Button type="button" variant="secondary" onClick={() => setCloseOpen(true)}>
                                    Close case
                                </Button>
                            </>
                        ) : (
                            <Button
                                type="button"
                                variant="secondary"
                                busy={reopenMutation.isPending}
                                onClick={() => reopenMutation.mutate()}
                            >
                                Reopen case
                            </Button>
                        )}
                        <Button
                            type="button"
                            variant="secondary"
                            busy={deleteMutation.isPending}
                            onClick={() => {
                                if (window.confirm('Delete this case permanently?')) {
                                    deleteMutation.mutate();
                                }
                            }}
                        >
                            Delete
                        </Button>
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load case">
                    {errorMessage}
                </Alert>
            ) : null}

            {caseQuery.isLoading ? <Loading label="Loading case…" /> : null}

            {patientId && caseId ? (
                <CaseAgentBriefPanel patientId={patientId} caseId={caseId} />
            ) : null}

            {injury ? (
                <div className="space-y-4 rounded-lg border border-zinc-200 bg-white p-4">
                    <div className="flex flex-wrap gap-2">
                        <Badge tone={injury.status === 'active' ? 'success' : 'neutral'}>
                            {injury.status}
                        </Badge>
                        {injury.severity ? <Badge tone="warning">{injury.severity}</Badge> : null}
                        {injury.body_area ? <Badge tone="neutral">{injury.body_area}</Badge> : null}
                    </div>

                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="font-medium text-zinc-800">Injury date</dt>
                            <dd className="text-zinc-600">{injury.injury_date ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="font-medium text-zinc-800">Type</dt>
                            <dd className="text-zinc-600">{injury.injury_type ?? '—'}</dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="font-medium text-zinc-800">Diagnosis</dt>
                            <dd className="whitespace-pre-wrap text-zinc-600">
                                {injury.diagnose ?? '—'}
                            </dd>
                        </div>
                    </dl>
                </div>
            ) : null}

            <section className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-base font-semibold text-zinc-900">Sessions</h2>
                    {!closed ? (
                        <Button type="button" onClick={() => setCreateSessionOpen(true)}>
                            Add session
                        </Button>
                    ) : null}
                </div>

                {sessionsQuery.isLoading ? <Loading label="Loading sessions…" /> : null}

                {!sessionsQuery.isLoading && (sessionsQuery.data?.length ?? 0) === 0 ? (
                    <EmptyState
                        title="No sessions yet"
                        description="Log the first treatment session for this case."
                        action={
                            !closed ? (
                                <Button type="button" onClick={() => setCreateSessionOpen(true)}>
                                    Add session
                                </Button>
                            ) : undefined
                        }
                    />
                ) : null}

                <ul className="divide-y divide-zinc-100">
                    {(sessionsQuery.data ?? []).map((session) => (
                        <li key={session.id} className="flex items-center justify-between gap-3 py-2.5">
                            <div>
                                <p className="text-sm font-medium text-zinc-900">
                                    {session.session_date}
                                    {session.case_ordinal != null
                                        ? ` · Session ${session.case_ordinal}`
                                        : ''}
                                </p>
                                <p className="text-xs text-zinc-500">
                                    {session.duration_minutes
                                        ? `${session.duration_minutes} min`
                                        : 'Duration —'}
                                    {session.progression_evaluation
                                        ? ` · ${session.progression_evaluation}`
                                        : ''}
                                </p>
                            </div>
                            <Link
                                to={`/physio/patients/${patientId}/cases/${caseId}/sessions/${session.id}`}
                                className="text-sm font-medium text-sky-700 hover:underline"
                            >
                                Open
                            </Link>
                        </li>
                    ))}
                </ul>
            </section>

            <section className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-base font-semibold text-zinc-900">Case templates</h2>
                    {!closed ? (
                        <Button type="button" variant="secondary" onClick={() => setAssignOpen(true)}>
                            Assign template
                        </Button>
                    ) : null}
                </div>
                {(templatesQuery.data ?? []).length === 0 ? (
                    <p className="text-sm text-zinc-500">No templates assigned.</p>
                ) : (
                    <ul className="divide-y divide-zinc-100">
                        {(templatesQuery.data ?? []).map((entry) => (
                            <li
                                key={entry.id}
                                className="flex items-center justify-between gap-3 py-2 text-sm"
                            >
                                <div>
                                    <p className="font-medium text-zinc-900">{entry.name}</p>
                                    <p className="text-xs text-zinc-500">{entry.status}</p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        onClick={() => setFillEntryId(entry.id)}
                                    >
                                        {closed ? 'View' : 'Fill'}
                                    </Button>
                                    {!closed ? (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            busy={removeTemplateMutation.isPending}
                                            onClick={() => removeTemplateMutation.mutate(entry.id)}
                                        >
                                            Remove
                                        </Button>
                                    ) : null}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
                <h2 className="text-base font-semibold text-zinc-900">Documents</h2>
                {!closed ? (
                    <div className="flex flex-wrap items-end gap-2">
                        <TextField
                            label="Category"
                            value={docCategory}
                            onChange={(event) => setDocCategory(event.target.value)}
                        />
                        <input
                            type="file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp"
                            disabled={uploadMutation.isPending}
                            onChange={(event) => {
                                const file = event.target.files?.[0];
                                if (file) {
                                    uploadMutation.mutate(file);
                                    event.target.value = '';
                                }
                            }}
                        />
                    </div>
                ) : null}
                {(docsQuery.data ?? []).length === 0 ? (
                    <p className="text-sm text-zinc-500">No documents uploaded.</p>
                ) : (
                    <ul className="divide-y divide-zinc-100">
                        {(docsQuery.data ?? []).map((doc) => (
                            <li
                                key={doc.id}
                                className="flex items-center justify-between gap-3 py-2 text-sm"
                            >
                                <div>
                                    <p className="font-medium text-zinc-900">{doc.file_name}</p>
                                    <p className="text-xs text-zinc-500">{doc.category ?? 'Uncategorized'}</p>
                                </div>
                                {!closed ? (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        busy={deleteDocMutation.isPending}
                                        onClick={() => deleteDocMutation.mutate(doc.id)}
                                    >
                                        Delete
                                    </Button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <FormModal
                open={editOpen}
                title="Edit case"
                onClose={() => setEditOpen(false)}
                busy={updateMutation.isPending}
                submitLabel="Save changes"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    updateMutation.mutate();
                }}
            >
                <TextField
                    label="Title"
                    value={editForm.title}
                    onChange={(e) => setEditForm((f) => ({ ...f, title: e.target.value }))}
                    required
                />
                <FormFieldError message={updateMutation.error instanceof ApiError ? updateMutation.error.firstError('title') : undefined} />
                <SelectField
                    label="Body area"
                    value={editForm.body_area}
                    onChange={(e) => setEditForm((f) => ({ ...f, body_area: e.target.value }))}
                    options={CASE_BODY_AREAS.map((area) => ({ value: area, label: area }))}
                />
                <SelectField
                    label="Severity"
                    value={editForm.severity}
                    onChange={(e) => setEditForm((f) => ({ ...f, severity: e.target.value }))}
                    options={[
                        { value: '', label: '—' },
                        { value: 'mild', label: 'Mild' },
                        { value: 'moderate', label: 'Moderate' },
                        { value: 'severe', label: 'Severe' },
                    ]}
                />
                <TextField
                    label="Injury date"
                    type="date"
                    value={editForm.injury_date}
                    onChange={(e) => setEditForm((f) => ({ ...f, injury_date: e.target.value }))}
                />
                <TextField
                    label="Diagnosis"
                    value={editForm.diagnose}
                    onChange={(e) => setEditForm((f) => ({ ...f, diagnose: e.target.value }))}
                />
                <TextField
                    label="Notes"
                    value={editForm.notes}
                    onChange={(e) => setEditForm((f) => ({ ...f, notes: e.target.value }))}
                />
            </FormModal>

            <FormModal
                open={createSessionOpen}
                title="Add session"
                onClose={() => setCreateSessionOpen(false)}
                busy={createSessionMutation.isPending}
                submitLabel="Create session"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    createSessionMutation.mutate();
                }}
            >
                <TextField
                    label="Session date"
                    type="date"
                    value={sessionForm.session_date}
                    onChange={(e) =>
                        setSessionForm((f) => ({ ...f, session_date: e.target.value }))
                    }
                    required
                />
                <TextField
                    label="Duration (minutes)"
                    type="number"
                    value={sessionForm.duration_minutes?.toString() ?? ''}
                    onChange={(e) =>
                        setSessionForm((f) => ({
                            ...f,
                            duration_minutes: e.target.value ? Number(e.target.value) : null,
                        }))
                    }
                />
                <SelectField
                    label="Progression"
                    value={sessionForm.progression_evaluation ?? ''}
                    onChange={(e) =>
                        setSessionForm((f) => ({
                            ...f,
                            progression_evaluation: e.target.value || null,
                        }))
                    }
                    options={PROGRESSION_OPTIONS.map((value) => ({ value, label: value }))}
                />
                <FormFieldError
                    message={
                        createSessionMutation.error instanceof ApiError
                            ? createSessionMutation.error.message
                            : undefined
                    }
                />
            </FormModal>

            <FormModal
                open={closeOpen}
                title="Close case"
                onClose={() => setCloseOpen(false)}
                busy={closeMutation.isPending}
                submitLabel="Close case"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    closeMutation.mutate();
                }}
            >
                <TextField
                    label="End date"
                    type="date"
                    value={endDate}
                    onChange={(e) => setEndDate(e.target.value)}
                    required
                />
            </FormModal>

            <FormModal
                open={assignOpen}
                title="Assign template"
                description="Assign a published case template, then open Fill to complete it with SurveyJS."
                onClose={() => setAssignOpen(false)}
                busy={assignMutation.isPending}
                submitLabel="Assign"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    assignMutation.mutate();
                }}
            >
                <SelectField
                    label="Template"
                    value={templateId}
                    onChange={(e) => setTemplateId(e.target.value)}
                    options={[
                        { value: '', label: 'Select…' },
                        ...(assignableQuery.data ?? []).map((tpl) => ({
                            value: tpl.id,
                            label: tpl.name,
                        })),
                    ]}
                />
                <FormFieldError
                    message={
                        assignMutation.error instanceof ApiError
                            ? assignMutation.error.firstError('template_id') ??
                              assignMutation.error.message
                            : undefined
                    }
                />
            </FormModal>

            <PainMapModal
                open={painMapOpen}
                patientId={patientId}
                caseId={caseId}
                onClose={() => setPainMapOpen(false)}
            />

            <SurveyFillModal
                open={fillEntryId !== null}
                entryId={fillEntryId}
                onClose={() => setFillEntryId(null)}
                invalidateKeys={[['physio', 'cases', patientId, caseId, 'templates']]}
            />
        </div>
    );
}
