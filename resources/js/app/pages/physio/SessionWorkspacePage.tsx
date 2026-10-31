import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
    Alert,
    Button,
    EmptyState,
    FormFieldError,
    FormModal,
    Loading,
    PageHeader,
    SelectField,
    TextField,
} from '../../components/ui';
import { SurveyFillModal } from '../../components/physio/SurveyFillModal';
import { ApiError } from '../../lib/api/errors';
import { fetchCaseOverview, fetchPatient } from '../../lib/physio/casesApi';
import {
    addSessionExercise,
    assignSessionTemplate,
    deleteSession,
    fetchAssignableTemplates,
    fetchExercisePicker,
    fetchSessionDetail,
    fetchSessionExercises,
    fetchSessionTemplates,
    PROGRESSION_OPTIONS,
    recordSessionPayment,
    removeSessionExercise,
    removeSessionTemplate,
    updateSession,
    type SessionWritePayload,
} from '../../lib/physio/caseWorkspaceApi';

export function SessionWorkspacePage() {
    const { patientId = '', caseId = '', sessionId = '' } = useParams();
    const navigate = useNavigate();
    const queryClient = useQueryClient();

    const [form, setForm] = useState<SessionWritePayload>({
        session_date: '',
        duration_minutes: null,
        pain_level_before: null,
        pain_level_after: null,
        progression_evaluation: null,
        notes: '',
        feedback: '',
        treatment: '',
    });
    const [paymentAmount, setPaymentAmount] = useState('');
    const [assignOpen, setAssignOpen] = useState(false);
    const [fillEntryId, setFillEntryId] = useState<string | null>(null);
    const [exerciseOpen, setExerciseOpen] = useState(false);
    const [templateId, setTemplateId] = useState('');
    const [exerciseSearch, setExerciseSearch] = useState('');
    const [selectedExerciseId, setSelectedExerciseId] = useState('');
    const [sets, setSets] = useState('3');
    const [reps, setReps] = useState('10');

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

    const sessionQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId],
        enabled: patientId !== '' && caseId !== '' && sessionId !== '',
        queryFn: () => fetchSessionDetail(patientId, caseId, sessionId),
    });

    const templatesQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'templates'],
        enabled: sessionId !== '',
        queryFn: () => fetchSessionTemplates(patientId, caseId, sessionId),
    });

    const exercisesQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'exercises'],
        enabled: sessionId !== '',
        queryFn: () => fetchSessionExercises(patientId, caseId, sessionId),
    });

    const assignableQuery = useQuery({
        queryKey: ['physio', 'templates', 'assignable', 'session'],
        enabled: assignOpen,
        queryFn: () => fetchAssignableTemplates('session'),
    });

    const pickerQuery = useQuery({
        queryKey: ['physio', 'exercises', 'picker', exerciseSearch],
        enabled: exerciseOpen,
        queryFn: () => fetchExercisePicker(exerciseSearch),
    });

    const session = sessionQuery.data;
    const closed = caseQuery.data?.status === 'closed';

    useEffect(() => {
        if (!session) {
            return;
        }
        setForm({
            session_date: session.session_date,
            duration_minutes: session.duration_minutes,
            pain_level_before: session.pain_level_before,
            pain_level_after: session.pain_level_after,
            progression_evaluation: session.progression_evaluation,
            notes: session.notes ?? '',
            feedback: session.feedback ?? '',
            treatment: session.treatment ?? '',
        });
    }, [session]);

    const errorMessage = useMemo(() => {
        const err =
            patientQuery.error ??
            caseQuery.error ??
            sessionQuery.error ??
            templatesQuery.error ??
            exercisesQuery.error;
        if (!err) {
            return undefined;
        }
        return err instanceof ApiError ? err.message : 'Failed to load session';
    }, [
        patientQuery.error,
        caseQuery.error,
        sessionQuery.error,
        templatesQuery.error,
        exercisesQuery.error,
    ]);

    const invalidateSession = async () => {
        await queryClient.invalidateQueries({
            queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId],
        });
        await queryClient.invalidateQueries({
            queryKey: ['physio', 'cases', patientId, caseId, 'sessions'],
        });
    };

    const saveMutation = useMutation({
        mutationFn: () => updateSession(patientId, caseId, sessionId, form),
        onSuccess: () => invalidateSession(),
    });

    const paymentMutation = useMutation({
        mutationFn: () =>
            recordSessionPayment(patientId, caseId, sessionId, Number(paymentAmount)),
        onSuccess: async () => {
            setPaymentAmount('');
            await invalidateSession();
        },
    });

    const deleteMutation = useMutation({
        mutationFn: () => deleteSession(patientId, caseId, sessionId),
        onSuccess: async () => {
            await queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'sessions'],
            });
            navigate(`/physio/patients/${patientId}/cases/${caseId}`);
        },
    });

    const assignMutation = useMutation({
        mutationFn: () => assignSessionTemplate(patientId, caseId, sessionId, templateId),
        onSuccess: async () => {
            await queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'templates'],
            });
            setAssignOpen(false);
            setTemplateId('');
        },
    });

    const removeTemplateMutation = useMutation({
        mutationFn: (entryId: string) =>
            removeSessionTemplate(patientId, caseId, sessionId, entryId),
        onSuccess: () =>
            queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'templates'],
            }),
    });

    const addExerciseMutation = useMutation({
        mutationFn: () =>
            addSessionExercise(patientId, caseId, sessionId, {
                exercise_id: selectedExerciseId,
                sets: sets ? Number(sets) : null,
                reps: reps ? Number(reps) : null,
            }),
        onSuccess: async () => {
            await queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'exercises'],
            });
            setExerciseOpen(false);
            setSelectedExerciseId('');
        },
    });

    const removeExerciseMutation = useMutation({
        mutationFn: (assignmentId: string) =>
            removeSessionExercise(patientId, caseId, sessionId, assignmentId),
        onSuccess: () =>
            queryClient.invalidateQueries({
                queryKey: ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'exercises'],
            }),
    });

    return (
        <div className="space-y-4">
            <PageHeader
                title={session ? `Session · ${session.session_date}` : 'Session'}
                description={
                    caseQuery.data
                        ? `${caseQuery.data.title}${patientQuery.data ? ` · ${patientQuery.data.name}` : ''}`
                        : 'Notes, payment, templates, and exercises.'
                }
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link
                            to={`/physio/patients/${patientId}/cases/${caseId}`}
                            className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
                        >
                            Back to case
                        </Link>
                        {!closed ? (
                            <Button
                                type="button"
                                variant="secondary"
                                busy={deleteMutation.isPending}
                                onClick={() => {
                                    if (window.confirm('Delete this session?')) {
                                        deleteMutation.mutate();
                                    }
                                }}
                            >
                                Delete session
                            </Button>
                        ) : null}
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load session">
                    {errorMessage}
                </Alert>
            ) : null}

            {sessionQuery.isLoading ? <Loading label="Loading session…" /> : null}

            {session ? (
                <>
                    <section className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
                        <h2 className="text-base font-semibold text-zinc-900">Notes & treatment</h2>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <TextField
                                label="Session date"
                                type="date"
                                value={form.session_date}
                                disabled={closed}
                                onChange={(e) =>
                                    setForm((f) => ({ ...f, session_date: e.target.value }))
                                }
                            />
                            <TextField
                                label="Duration (minutes)"
                                type="number"
                                value={form.duration_minutes?.toString() ?? ''}
                                disabled={closed}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        duration_minutes: e.target.value
                                            ? Number(e.target.value)
                                            : null,
                                    }))
                                }
                            />
                            <TextField
                                label="Pain before"
                                type="number"
                                min={0}
                                max={10}
                                value={form.pain_level_before?.toString() ?? ''}
                                disabled={closed}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        pain_level_before: e.target.value
                                            ? Number(e.target.value)
                                            : null,
                                    }))
                                }
                            />
                            <TextField
                                label="Pain after"
                                type="number"
                                min={0}
                                max={10}
                                value={form.pain_level_after?.toString() ?? ''}
                                disabled={closed}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        pain_level_after: e.target.value
                                            ? Number(e.target.value)
                                            : null,
                                    }))
                                }
                            />
                            <SelectField
                                label="Progression"
                                value={form.progression_evaluation ?? ''}
                                disabled={closed}
                                onChange={(e) =>
                                    setForm((f) => ({
                                        ...f,
                                        progression_evaluation: e.target.value || null,
                                    }))
                                }
                                options={PROGRESSION_OPTIONS.map((value) => ({
                                    value,
                                    label: value,
                                }))}
                            />
                        </div>
                        <TextField
                            label="Clinical notes"
                            value={form.notes ?? ''}
                            disabled={closed}
                            onChange={(e) => setForm((f) => ({ ...f, notes: e.target.value }))}
                        />
                        <TextField
                            label="Patient feedback"
                            value={form.feedback ?? ''}
                            disabled={closed}
                            onChange={(e) => setForm((f) => ({ ...f, feedback: e.target.value }))}
                        />
                        <TextField
                            label="Treatment"
                            value={form.treatment ?? ''}
                            disabled={closed}
                            onChange={(e) => setForm((f) => ({ ...f, treatment: e.target.value }))}
                        />
                        {!closed ? (
                            <div className="flex justify-end">
                                <Button
                                    type="button"
                                    busy={saveMutation.isPending}
                                    busyLabel="Saving…"
                                    onClick={() => saveMutation.mutate()}
                                >
                                    Save changes
                                </Button>
                            </div>
                        ) : null}
                        {saveMutation.isSuccess ? (
                            <Alert tone="success" title="Saved">
                                Session notes updated.
                            </Alert>
                        ) : null}
                        <FormFieldError
                            message={
                                saveMutation.error instanceof ApiError
                                    ? saveMutation.error.message
                                    : undefined
                            }
                        />
                    </section>

                    <section className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
                        <h2 className="text-base font-semibold text-zinc-900">Payment</h2>
                        <p className="text-sm text-zinc-600">
                            Recorded: {session.payment.count} payment
                            {session.payment.count === 1 ? '' : 's'} · total{' '}
                            {session.payment.total.toFixed(2)}
                        </p>
                        {!closed ? (
                            <div className="flex flex-wrap items-end gap-2">
                                <TextField
                                    label="Amount"
                                    type="number"
                                    min={0.01}
                                    step="0.01"
                                    value={paymentAmount}
                                    onChange={(e) => setPaymentAmount(e.target.value)}
                                />
                                <Button
                                    type="button"
                                    busy={paymentMutation.isPending}
                                    onClick={() => paymentMutation.mutate()}
                                    disabled={!paymentAmount}
                                >
                                    Record payment
                                </Button>
                            </div>
                        ) : null}
                        <FormFieldError
                            message={
                                paymentMutation.error instanceof ApiError
                                    ? paymentMutation.error.message
                                    : undefined
                            }
                        />
                    </section>

                    <section className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold text-zinc-900">
                                Session templates
                            </h2>
                            {!closed ? (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={() => setAssignOpen(true)}
                                >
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
                                                    onClick={() =>
                                                        removeTemplateMutation.mutate(entry.id)
                                                    }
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
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold text-zinc-900">Exercises</h2>
                            {!closed ? (
                                <Button type="button" onClick={() => setExerciseOpen(true)}>
                                    Add exercise
                                </Button>
                            ) : null}
                        </div>
                        {(exercisesQuery.data ?? []).length === 0 ? (
                            <EmptyState
                                title="No exercises logged"
                                description="Add exercises from your library for this session."
                            />
                        ) : (
                            <ul className="divide-y divide-zinc-100">
                                {(exercisesQuery.data ?? []).map((row) => (
                                    <li
                                        key={row.id}
                                        className="flex items-center justify-between gap-3 py-2 text-sm"
                                    >
                                        <div>
                                            <p className="font-medium text-zinc-900">{row.name}</p>
                                            <p className="text-xs text-zinc-500">
                                                {row.sets ?? '—'}×{row.reps ?? '—'}
                                                {row.weight != null ? ` · ${row.weight}` : ''}
                                            </p>
                                        </div>
                                        {!closed ? (
                                            <Button
                                                type="button"
                                                variant="secondary"
                                                busy={removeExerciseMutation.isPending}
                                                onClick={() => removeExerciseMutation.mutate(row.id)}
                                            >
                                                Remove
                                            </Button>
                                        ) : null}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </>
            ) : null}

            <FormModal
                open={assignOpen}
                title="Assign session template"
                description="Fill UI lands in Batch G."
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
            </FormModal>

            <FormModal
                open={exerciseOpen}
                title="Add exercise"
                onClose={() => setExerciseOpen(false)}
                busy={addExerciseMutation.isPending}
                submitLabel="Add exercise"
                onSubmit={(event: FormEvent) => {
                    event.preventDefault();
                    addExerciseMutation.mutate();
                }}
            >
                <TextField
                    label="Search"
                    value={exerciseSearch}
                    onChange={(e) => setExerciseSearch(e.target.value)}
                />
                <SelectField
                    label="Exercise"
                    value={selectedExerciseId}
                    onChange={(e) => setSelectedExerciseId(e.target.value)}
                    options={[
                        { value: '', label: 'Select…' },
                        ...(pickerQuery.data ?? []).map((ex) => ({
                            value: ex.id,
                            label: ex.body_area ? `${ex.name} (${ex.body_area})` : ex.name,
                        })),
                    ]}
                />
                <div className="grid grid-cols-2 gap-2">
                    <TextField
                        label="Sets"
                        type="number"
                        value={sets}
                        onChange={(e) => setSets(e.target.value)}
                    />
                    <TextField
                        label="Reps"
                        type="number"
                        value={reps}
                        onChange={(e) => setReps(e.target.value)}
                    />
                </div>
                <FormFieldError
                    message={
                        addExerciseMutation.error instanceof ApiError
                            ? addExerciseMutation.error.firstError('exercise_id') ??
                              addExerciseMutation.error.message
                            : undefined
                    }
                />
            </FormModal>

            <SurveyFillModal
                open={fillEntryId !== null}
                entryId={fillEntryId}
                onClose={() => setFillEntryId(null)}
                invalidateKeys={[
                    ['physio', 'cases', patientId, caseId, 'sessions', sessionId, 'templates'],
                ]}
            />
        </div>
    );
}
