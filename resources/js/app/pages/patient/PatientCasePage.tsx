import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import {
    Alert,
    Badge,
    Button,
    EmptyState,
    FormModal,
    Loading,
    PageHeader,
} from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    fetchPortalCase,
    fetchPortalSessionExercises,
    type PortalSessionListItem,
} from '../../lib/patient/portalApi';

export function PatientCasePage() {
    const { caseId = '' } = useParams();
    const [exercisesSessionId, setExercisesSessionId] = useState<string | null>(null);

    const caseQuery = useQuery({
        queryKey: ['patient', 'cases', caseId],
        enabled: caseId !== '',
        queryFn: () => fetchPortalCase(caseId),
    });

    const exercisesQuery = useQuery({
        queryKey: ['patient', 'cases', caseId, 'sessions', exercisesSessionId, 'exercises'],
        enabled: caseId !== '' && exercisesSessionId !== null,
        queryFn: () => fetchPortalSessionExercises(caseId, exercisesSessionId as string),
    });

    const data = caseQuery.data;
    const errorMessage =
        caseQuery.error instanceof ApiError
            ? caseQuery.error.message
            : caseQuery.error
              ? 'Failed to load case'
              : undefined;

    return (
        <div className="space-y-4">
            <PageHeader
                title={data?.title ?? 'Case'}
                description={
                    data
                        ? `${data.therapist.name}${data.body_area ? ` · ${data.body_area}` : ''}`
                        : 'Case detail'
                }
                actions={
                    <div className="flex flex-wrap gap-2">
                        {data ? (
                            <Link
                                to={`/patient/therapists/${data.patient_id}`}
                                className="inline-flex items-center justify-center rounded-tl-md bg-tl-surface px-3.5 py-2 text-sm font-medium text-tl-text ring-1 ring-tl-border hover:bg-tl-surface-alt"
                            >
                                Therapist
                            </Link>
                        ) : null}
                        <Link
                            to="/patient"
                            className="inline-flex items-center justify-center rounded-tl-md bg-tl-surface px-3.5 py-2 text-sm font-medium text-tl-text ring-1 ring-tl-border hover:bg-tl-surface-alt"
                        >
                            Home
                        </Link>
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load case">
                    {errorMessage}
                </Alert>
            ) : null}

            {caseQuery.isLoading ? <Loading label="Loading case…" /> : null}

            {data ? (
                <>
                    <div className="flex flex-wrap gap-2">
                        <Badge tone={data.status === 'active' ? 'success' : 'neutral'}>
                            {data.status}
                        </Badge>
                        {data.severity ? <Badge tone="warning">{data.severity}</Badge> : null}
                    </div>

                    <dl className="grid gap-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="font-medium text-tl-text">Injury date</dt>
                            <dd className="text-tl-muted">{data.injury_date ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="font-medium text-tl-text">End date</dt>
                            <dd className="text-tl-muted">{data.end_date ?? '—'}</dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="font-medium text-tl-text">Diagnosis</dt>
                            <dd className="whitespace-pre-wrap text-tl-muted">
                                {data.diagnose ?? '—'}
                            </dd>
                        </div>
                    </dl>

                    {data.pain_progression.hasChart ? (
                        <section className="space-y-2 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                            <h2 className="text-base font-semibold text-tl-text">Pain progress</h2>
                            <p className="text-sm text-tl-muted">
                                {data.pain_progression.sessionsWithPainData} of{' '}
                                {data.pain_progression.totalSessions} sessions include pain scores.
                            </p>
                            <ul className="space-y-1 text-sm">
                                {data.pain_progression.points.map((point) => (
                                    <li key={`${point.ordinal}-${point.label}`} className="text-tl-muted">
                                        <span className="font-medium text-tl-text">{point.label}</span>
                                        {`: before ${point.before ?? '—'} → after ${point.after ?? '—'}`}
                                        {point.progression ? ` (${point.progression})` : ''}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ) : null}

                    <section className="space-y-2">
                        <h2 className="text-base font-semibold text-tl-text">
                            Sessions <span className="text-tl-muted">({data.session_count})</span>
                        </h2>
                        {data.sessions.length === 0 ? (
                            <EmptyState
                                title="No sessions yet"
                                description="Sessions appear here after your therapist records them."
                            />
                        ) : (
                            <ul className="divide-y divide-tl-border overflow-hidden rounded-tl-lg border border-tl-border bg-tl-surface">
                                {data.sessions.map((session) => (
                                    <SessionRow
                                        key={session.id}
                                        session={session}
                                        onOpenExercises={() => setExercisesSessionId(session.id)}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                </>
            ) : null}

            <FormModal
                open={exercisesSessionId !== null}
                title="Session exercises"
                description={
                    exercisesQuery.data?.session_date
                        ? `Session on ${exercisesQuery.data.session_date}`
                        : 'Assigned exercises for this session.'
                }
                onClose={() => setExercisesSessionId(null)}
                onSubmit={(event) => {
                    event.preventDefault();
                    setExercisesSessionId(null);
                }}
                hideSubmit
                size="lg"
            >
                {exercisesQuery.isLoading ? <Loading label="Loading exercises…" /> : null}
                {exercisesQuery.error ? (
                    <Alert tone="danger" title="Could not load exercises">
                        {exercisesQuery.error instanceof ApiError
                            ? exercisesQuery.error.message
                            : 'Request failed'}
                    </Alert>
                ) : null}
                {(exercisesQuery.data?.exercises ?? []).length === 0 && !exercisesQuery.isLoading ? (
                    <EmptyState
                        title="No exercises"
                        description="This session has no assigned exercises."
                    />
                ) : null}
                <ul className="space-y-3">
                    {(exercisesQuery.data?.exercises ?? []).map((exercise) => (
                        <li
                            key={exercise.id}
                            className="rounded-tl-md border border-tl-border bg-tl-bg p-3 text-sm"
                        >
                            <p className="font-medium text-tl-text">{exercise.name}</p>
                            <p className="text-tl-muted">
                                {[
                                    exercise.sets != null ? `${exercise.sets} sets` : null,
                                    exercise.reps != null ? `${exercise.reps} reps` : null,
                                    exercise.side,
                                ]
                                    .filter(Boolean)
                                    .join(' · ') || '—'}
                            </p>
                            {exercise.documents.length > 0 ? (
                                <ul className="mt-2 space-y-1">
                                    {exercise.documents.map((doc) => (
                                        <li key={doc.id}>
                                            <a
                                                href={doc.url}
                                                className="text-tl-accent hover:underline"
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                {doc.file_name}
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            ) : null}
                        </li>
                    ))}
                </ul>
            </FormModal>
        </div>
    );
}

function SessionRow({
    session,
    onOpenExercises,
}: {
    session: PortalSessionListItem;
    onOpenExercises: () => void;
}) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
            <div>
                <p className="font-medium text-tl-text">
                    {session.session_date ?? 'Session'}
                    {session.case_ordinal != null ? ` · #${session.case_ordinal}` : ''}
                </p>
                <p className="text-tl-muted">
                    {[
                        session.duration_minutes != null
                            ? `${session.duration_minutes} min`
                            : null,
                        session.pain_level_before != null || session.pain_level_after != null
                            ? `Pain ${session.pain_level_before ?? '—'}→${session.pain_level_after ?? '—'}`
                            : null,
                        session.progression_evaluation,
                    ]
                        .filter(Boolean)
                        .join(' · ') || 'No extra details'}
                </p>
            </div>
            {session.exercise_count > 0 ? (
                <Button type="button" variant="secondary" onClick={onOpenExercises}>
                    Exercises ({session.exercise_count})
                </Button>
            ) : (
                <span className="text-tl-muted">No exercises</span>
            )}
        </li>
    );
}
