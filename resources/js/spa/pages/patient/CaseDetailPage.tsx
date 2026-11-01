import { useLayoutEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useParams } from 'react-router-dom';
import { CalendarDaysIcon, HeartIcon } from '@heroicons/react/24/outline';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { ChartConfiguration } from 'chart.js';
import axios from 'axios';
import { PageFrame } from '../../components/ui/PageFrame';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { Breadcrumb } from '../../components/ui/Breadcrumb';
import { EmptyState } from '../../components/ui/EmptyState';
import { FormModal } from '../../components/modal/FormModal';
import { ChartJs } from '../../components/charts/ChartJs';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { cn } from '../../lib/cn';

/**
 * Patient case detail — resources/views/filament/patient/pages/case-detail.blade.php.
 * CSS: Patient/Pages/case-detail.css + dark-overrides.css. form-modal.css is already on the patient panel.
 */

type PainPoint = {
  label: string;
  ordinal: number;
  before: number | null;
  after: number | null;
  progression: string | null;
};

type PainPayload = {
  hasChart: boolean;
  points: PainPoint[];
  totalSessions: number;
  sessionsWithPainData: number;
};

type SessionRow = {
  encryptedId: string;
  ordinal: number;
  date: string;
  durationMinutes: number | null;
  exercises: string[];
  paid: boolean;
  painDot: 'neutral' | 'red' | 'amber' | 'green';
  viewPath: string;
};

type CaseDetail = {
  case: { title: string; pageTitle: string; status: 'active' | 'closed'; subtitle: string };
  therapist: { name: string; encryptedPatientId: string };
  totalSessions: number;
  shownSessions: number;
  capped: boolean;
  latestSession: string;
  sessions: SessionRow[];
  pain: PainPayload;
};

type ExerciseDocument = { id: string; name: string; isImage: boolean };

type ExerciseRow = {
  name: string;
  sets: number | null;
  reps: number | null;
  durationSeconds: number | null;
  weight: string | null;
  equipment: string | null;
  notes: string | null;
  videoUrl: string | null;
  documents: ExerciseDocument[];
};

type ExercisesPayload = {
  date: string;
  notes: string | null;
  feedback: string | null;
  treatment: string | null;
  exercises: ExerciseRow[];
};

type ChartTheme = {
  before: string;
  after: string;
  beforeSoft: string;
  afterSoft: string;
  grid: string;
  tick: string;
  tickSoft: string;
  textMuted: string;
  tooltipBg: string;
  tooltipText: string;
  tooltipBorder: string;
};

const CHART_FALLBACK: ChartTheme = {
  before: '#d4846a',
  after: '#4cae93',
  beforeSoft: 'rgba(212,132,106,0.10)',
  afterSoft: 'rgba(76,174,147,0.10)',
  grid: 'rgba(0,0,0,0.05)',
  tick: '#64748b',
  tickSoft: '#94a3b8',
  textMuted: '#6b7280',
  tooltipBg: '#ffffff',
  tooltipText: '#0f172a',
  tooltipBorder: '#e5e7eb',
};

function readChartTheme(root: Element): ChartTheme {
  const styles = getComputedStyle(root);
  const value = (prop: string, fallback: string) => {
    const read = styles.getPropertyValue(prop).trim();
    return read !== '' ? read : fallback;
  };
  return {
    before: value('--cd-chart-before-color', CHART_FALLBACK.before),
    after: value('--cd-chart-after-color', CHART_FALLBACK.after),
    beforeSoft: value('--cd-chart-before-soft', CHART_FALLBACK.beforeSoft),
    afterSoft: value('--cd-chart-after-soft', CHART_FALLBACK.afterSoft),
    grid: value('--cd-chart-grid', CHART_FALLBACK.grid),
    tick: value('--cd-chart-tick', CHART_FALLBACK.tick),
    tickSoft: value('--cd-chart-tick-soft', CHART_FALLBACK.tickSoft),
    textMuted: value('--cd-chart-text-muted', CHART_FALLBACK.textMuted),
    tooltipBg: value('--cd-chart-tooltip-bg', CHART_FALLBACK.tooltipBg),
    tooltipText: value('--cd-chart-tooltip-text', CHART_FALLBACK.tooltipText),
    tooltipBorder: value('--cd-chart-tooltip-border', CHART_FALLBACK.tooltipBorder),
  };
}

function painChartConfig(points: PainPoint[], theme: ChartTheme): ChartConfiguration<'line'> {
  return {
    type: 'line',
    data: {
      labels: points.map((point) => (point.ordinal ? `#${point.ordinal}` : point.label)),
      datasets: [
        {
          label: 'Pain before',
          data: points.map((point) => (point.before === null ? null : Number(point.before))),
          borderColor: theme.before,
          backgroundColor: theme.beforeSoft,
          pointBackgroundColor: theme.before,
          pointBorderColor: theme.before,
          pointHoverBackgroundColor: theme.before,
          pointHoverBorderColor: theme.before,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 12,
          tension: 0.3,
          spanGaps: false,
          borderWidth: 2,
        },
        {
          label: 'Pain after',
          data: points.map((point) => (point.after === null ? null : Number(point.after))),
          borderColor: theme.after,
          backgroundColor: theme.afterSoft,
          pointBackgroundColor: theme.after,
          pointBorderColor: theme.after,
          pointHoverBackgroundColor: theme.after,
          pointHoverBorderColor: theme.after,
          pointRadius: 2.5,
          pointHoverRadius: 5,
          pointHitRadius: 12,
          tension: 0.3,
          spanGaps: false,
          borderWidth: 2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      scales: {
        y: {
          beginAtZero: true,
          max: 10,
          ticks: { stepSize: 1, padding: 8, color: theme.tickSoft, font: { size: 11, weight: 500 } },
          grid: { color: theme.grid, lineWidth: 1, drawTicks: false },
          border: { display: false },
        },
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8, color: theme.tick, font: { size: 11, weight: 600 }, padding: 6 },
        },
      },
      plugins: {
        legend: {
          display: true,
          position: 'bottom',
          align: 'start',
          labels: {
            boxWidth: 8,
            boxHeight: 8,
            padding: 18,
            usePointStyle: true,
            pointStyle: 'circle',
            color: theme.textMuted,
            font: { size: 12, weight: 500 },
          },
        },
        tooltip: {
          enabled: true,
          position: 'nearest',
          caretPadding: 8,
          padding: { top: 10, right: 12, bottom: 10, left: 12 },
          cornerRadius: 8,
          displayColors: true,
          usePointStyle: true,
          boxWidth: 8,
          boxHeight: 8,
          boxPadding: 4,
          backgroundColor: theme.tooltipBg,
          titleColor: theme.tooltipText,
          bodyColor: theme.textMuted,
          borderColor: theme.tooltipBorder,
          borderWidth: 1,
          titleFont: { size: 12, weight: 600 },
          bodyFont: { size: 12, weight: 500 },
          callbacks: {
            title(items) {
              const item = items[0];
              if (!item) {
                return '';
              }
              const point = points[item.dataIndex];
              return point ? point.label || item.label : item.label || '';
            },
            afterBody(items) {
              const item = items[0];
              if (!item) {
                return;
              }
              const point = points[item.dataIndex];
              if (point?.progression) {
                return `Progression: ${point.progression}`;
              }
            },
          },
        },
      },
    },
  };
}

function plural(count: number, word: string): string {
  return count === 1 ? word : `${word}s`;
}

function DownloadIcon({ size }: { size: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
    </svg>
  );
}

async function queueExport(url: string): Promise<void> {
  try {
    const { data } = await api.post<{ title: string; message: string }>(url);
    toast({ title: data.title, body: data.message, status: 'success' });
  } catch (error) {
    if (axios.isAxiosError(error) && error.response?.status === 409) {
      const body = error.response.data as { title?: string; message?: string };
      toast({ title: body.title ?? 'Export already in progress', body: body.message, status: 'warning' });
      return;
    }
    throw error;
  }
}

export function CaseDetailPage() {
  const { encryptedInjuryId = '' } = useParams();
  usePageStyles({
    page: ['css/filament/Patient/Pages/case-detail.css', 'css/filament/Patient/Pages/dark-overrides.css'],
  });

  const queryClient = useQueryClient();
  const detailQuery = useQuery({
    queryKey: queryKeys.patient.case(encryptedInjuryId),
    enabled: encryptedInjuryId !== '',
    queryFn: async () => (await api.get<{ data: CaseDetail }>(`/patient/cases/${encodeURIComponent(encryptedInjuryId)}`)).data.data,
  });
  const detail = detailQuery.data;
  const active = detail?.case.status === 'active';
  const therapistHref = detail ? `/patient-dashboard/therapist/${encodeURIComponent(detail.therapist.encryptedPatientId)}` : '/patient-dashboard';

  usePageMeta({
    title: detail?.case.pageTitle ?? 'Case',
    breadcrumbs: [
      { url: '/patient-dashboard', label: 'Home' },
      { url: detail ? therapistHref : null, label: detail?.therapist.name ?? 'Therapist' },
      { url: null, label: detail?.case.pageTitle ?? 'Case' },
    ],
  });

  const chartCardRef = useRef<HTMLDivElement>(null);
  const [theme, setTheme] = useState<ChartTheme>(CHART_FALLBACK);
  const points = detail?.pain.points ?? [];
  const chartConfig = useMemo(() => painChartConfig(points, theme), [points, theme]);
  const hasChart = detail?.pain.hasChart === true;
  useLayoutEffect(() => {
    if (chartCardRef.current) {
      setTheme(readChartTheme(chartCardRef.current));
    }
  }, [hasChart]);

  const [exercisesOpen, setExercisesOpen] = useState(false);
  const [viewingSession, setViewingSession] = useState<string | null>(null);
  const opening = useRef(false);
  const exercisesQuery = useQuery({
    queryKey: queryKeys.patient.caseExercises(encryptedInjuryId, viewingSession ?? ''),
    enabled: viewingSession !== null,
    queryFn: async () =>
      (
        await api.get<{ data: ExercisesPayload }>(
          `/patient/cases/${encodeURIComponent(encryptedInjuryId)}/sessions/${encodeURIComponent(viewingSession ?? '')}/exercises`,
        )
      ).data.data,
  });

  const openExercises = async (sessionId: string) => {
    if (opening.current) {
      return;
    }
    opening.current = true;
    try {
      await queryClient.fetchQuery({
        queryKey: queryKeys.patient.caseExercises(encryptedInjuryId, sessionId),
        queryFn: async () =>
          (
            await api.get<{ data: ExercisesPayload }>(
              `/patient/cases/${encodeURIComponent(encryptedInjuryId)}/sessions/${encodeURIComponent(sessionId)}/exercises`,
            )
          ).data.data,
      });
      setViewingSession(sessionId);
      setExercisesOpen(true);
    } finally {
      opening.current = false;
    }
  };

  const openDocument = async (documentId: string, download: boolean) => {
    const { data } = await api.post<{ data: { url: string } }>(
      `/patient/cases/${encodeURIComponent(encryptedInjuryId)}/documents/${encodeURIComponent(documentId)}/url`,
      { download },
    );
    if (data.data.url) {
      window.open(data.data.url, '_blank', 'noopener,noreferrer');
    }
  };

  const exercises = exercisesQuery.data;

  return (
    <PageFrame>
      <div className="cd-page">
        <PanelLink className="pt-back-link" to={therapistHref}>
          ← Back to treatment cases
        </PanelLink>
        <Breadcrumb
          className="pt-desktop-breadcrumb"
          truncate
          items={[
            { label: 'Home', url: '/patient-dashboard' },
            { label: detail?.therapist.name ?? 'Therapist', url: detail ? therapistHref : null },
            { label: detail?.case.pageTitle ?? 'Case' },
          ]}
        />

        {detail && (
          <>
            <AdminPageHeader
              title={detail.case.title}
              subtitle={detail.case.subtitle}
              meta={
                <span className={cn('admin-page-header__badge', active ? 'admin-page-header__badge--success' : 'admin-page-header__badge--muted')}>
                  {active ? 'Active' : 'Closed'}
                </span>
              }
            />

            <section className="pt-treatment-summary" aria-label="Treatment activity">
              <div>
                <span className="pt-treatment-summary__value">{detail.totalSessions}</span>
                <span className="pt-treatment-summary__label">{plural(detail.totalSessions, 'Session')} recorded</span>
              </div>
              <div>
                <span className="pt-treatment-summary__value pt-treatment-summary__value--date">{detail.latestSession}</span>
                <span className="pt-treatment-summary__label">Latest session</span>
              </div>
            </section>

            {detail.pain.sessionsWithPainData > 0 && (
              <section className="cd-progress-section" aria-label="Pain progression">
                <div className="cd-progress-stats">
                  <div className="cd-progress-stat">
                    <span className="cd-progress-stat__value">{detail.pain.sessionsWithPainData}</span>
                    <span className="cd-progress-stat__label">{plural(detail.pain.sessionsWithPainData, 'Session')} with pain data</span>
                  </div>
                  {!active && (
                    <button
                      type="button"
                      className="cd-case-download-btn"
                      title="Download full case report PDF"
                      onClick={() => void queueExport(`/patient/exports/case/${encodeURIComponent(encryptedInjuryId)}`)}
                    >
                      <DownloadIcon size={14} />
                      Download case report
                    </button>
                  )}
                </div>
                {detail.pain.hasChart && (
                  <div className="cd-pain-chart-card" ref={chartCardRef}>
                    <div className="cd-pain-chart-card__head">
                      <p className="cd-pain-chart-card__label">Pain progression</p>
                      <p className="cd-pain-chart-card__sub">Before and after pain levels across sessions</p>
                    </div>
                    <div className="cd-pain-chart-card__canvas-wrap">
                      <ChartJs
                        lazy
                        config={chartConfig}
                        role="img"
                        aria-label="Pain levels before and after across your treatment sessions"
                      />
                    </div>
                  </div>
                )}
              </section>
            )}

            {!active && detail.pain.sessionsWithPainData === 0 && (
              <div className="cd-case-download-row">
                <button
                  type="button"
                  className="cd-case-download-btn"
                  title="Download full case report PDF"
                  onClick={() => void queueExport(`/patient/exports/case/${encodeURIComponent(encryptedInjuryId)}`)}
                >
                  <DownloadIcon size={14} />
                  Download case report
                </button>
              </div>
            )}

            <section className="cd-sessions-section">
              <div className="pt-section-heading">
                <h2 className="cd-section-label">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
                    <path strokeLinecap="round" strokeLinejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                  </svg>
                  Session history
                </h2>
                <span className="pt-section-hint">{detail.capped ? `Newest ${detail.shownSessions} of ${detail.totalSessions}` : 'Newest first'}</span>
              </div>

              {detail.sessions.length === 0 ? (
                <EmptyState
                  title="No sessions yet"
                  description="Sessions for this case will appear here once your therapist logs them."
                  icon={CalendarDaysIcon}
                />
              ) : (
                <>
                  <div className="cd-table-wrap">
                    <table className="cd-table">
                      <thead>
                        <tr>
                          <th>Date</th>
                          <th>Duration</th>
                          <th>Exercises</th>
                          <th>Payment</th>
                          <th>Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        {detail.sessions.map((session) => (
                          <tr key={session.encryptedId}>
                            <td>
                              <span aria-hidden="true" className={`cd-session-dot cd-session-dot--${session.painDot}`} />
                              <span className="cd-session-number">Session {session.ordinal}</span>
                              {session.date}
                            </td>
                            <td>{session.durationMinutes !== null ? `${session.durationMinutes} min` : '—'}</td>
                            <td className="cd-cell-exercises">{session.exercises.length > 0 ? session.exercises.join(', ') : '—'}</td>
                            <td className="cd-cell-payment">
                              <PaymentBadge paid={session.paid} />
                            </td>
                            <td className="cd-cell-action">
                              <SessionActions session={session} onExercises={() => void openExercises(session.encryptedId)} />
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                  <div className="cd-session-cards" aria-label="Session history">
                    {detail.sessions.map((session, index) => (
                      <article key={session.encryptedId} className="cd-session-card">
                        <div className="cd-session-card__head">
                          <div>
                            <span className="cd-session-card__label">
                              <span aria-hidden="true" className={`cd-session-dot cd-session-dot--${session.painDot}`} />
                              Session {session.ordinal}
                              {index === 0 ? ' · Latest' : ''}
                            </span>
                            <p className="cd-session-card__title">{session.date}</p>
                          </div>
                          <PaymentBadge paid={session.paid} />
                        </div>
                        <dl className="cd-session-card__details">
                          <div className="cd-session-card__detail">
                            <dt>Duration</dt>
                            <dd>{session.durationMinutes !== null ? `${session.durationMinutes} min` : '—'}</dd>
                          </div>
                          <div className="cd-session-card__detail cd-session-card__detail--full">
                            <dt>Exercises</dt>
                            <dd>{session.exercises.length > 0 ? session.exercises.join(', ') : '—'}</dd>
                          </div>
                        </dl>
                        <SessionActions
                          session={session}
                          onExercises={() => void openExercises(session.encryptedId)}
                          className="cd-session-card__actions"
                        />
                      </article>
                    ))}
                  </div>
                </>
              )}
            </section>
          </>
        )}

        <FormModal
          title="Session exercises"
          subtitle="Sets, reps, and attachments for this session."
          dialogId="patient-session-exercises"
          modalClass="cd-exercises-modal"
          open={exercisesOpen}
          onClose={() => {
            setExercisesOpen(false);
            setViewingSession(null);
          }}
        >
          <div className="cd-exercises-modal-body">
            {exercises === undefined ? (
              <EmptyState title="Select a session" description="Choose Exercises on a session row to load details." icon={CalendarDaysIcon} size="compact" />
            ) : (
              <div className="cd-session-exercises-panel">
                <p className="cd-session-exercises-date">{exercises.date || 'Session'}</p>
                {(exercises.notes || exercises.feedback || exercises.treatment) && (
                  <div className="cd-session-info-block">
                    {exercises.notes && <InfoField label="Session notes" text={exercises.notes} />}
                    {exercises.feedback && <InfoField label="Feedback" text={exercises.feedback} />}
                    {exercises.treatment && <InfoField label="Treatment" text={exercises.treatment} />}
                  </div>
                )}
                {exercises.exercises.length === 0 ? (
                  <EmptyState title="No exercises yet" description="No exercises recorded for this session." icon={HeartIcon} size="compact" />
                ) : (
                  exercises.exercises.map((exercise, index) => (
                    <article key={`${exercise.name}-${index}`} className="cd-exercise-card">
                      <h3 className="cd-exercise-card__title">{exercise.name}</h3>
                      <dl className="cd-exercise-meta">
                        {exercise.sets !== null && <StatChip label="Sets" value={exercise.sets} unit="sets" icon={<SetsIcon />} />}
                        {exercise.reps !== null && <StatChip label="Repetitions" value={exercise.reps} unit="reps" icon={<RepsIcon />} />}
                        {exercise.durationSeconds !== null && (
                          <StatChip label="Duration" value={exercise.durationSeconds} unit="sec" icon={<DurationIcon />} />
                        )}
                        {exercise.weight !== null && <StatChip label="Weight" value={exercise.weight} unit="kg" icon={<WeightIcon />} />}
                      </dl>
                      {exercise.equipment && (
                        <p className="cd-exercise-equipment">
                          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" d="M4 8h16M6 8v8m12-8v8M4 16h16" />
                          </svg>
                          <span>{exercise.equipment}</span>
                        </p>
                      )}
                      {exercise.notes && <p className="cd-exercise-notes">{exercise.notes}</p>}
                      {(exercise.videoUrl || exercise.documents.length > 0) && (
                        <div className="cd-exercise-attachments">
                          <p className="cd-exercise-attachments__label">Attachments</p>
                          <ul className="cd-exercise-attachments__list">
                            {exercise.videoUrl && (
                              <li>
                                <a href={exercise.videoUrl} target="_blank" rel="noopener noreferrer" className="cd-attachment-link cd-attachment-link--video">
                                  <svg className="cd-attachment-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
                                    <circle cx="12" cy="12" r="9" />
                                    <path strokeLinecap="round" strokeLinejoin="round" d="m10 8 6 4-6 4V8Z" />
                                  </svg>
                                  Watch video
                                </a>
                              </li>
                            )}
                            {exercise.documents.map((document) => (
                              <li key={document.id}>
                                <button
                                  type="button"
                                  className={cn('cd-attachment-link', document.isImage ? 'cd-attachment-link--image' : 'cd-attachment-link--file')}
                                  onClick={() => void openDocument(document.id, !document.isImage)}
                                >
                                  {document.isImage ? <ImageIcon /> : <FileIcon />}
                                  {document.name}
                                </button>
                              </li>
                            ))}
                          </ul>
                        </div>
                      )}
                    </article>
                  ))
                )}
              </div>
            )}
          </div>
          <div className="tm-footer">
            <button
              type="button"
              className="tm-btn tm-btn--cancel"
              onClick={() => {
                setExercisesOpen(false);
                setViewingSession(null);
              }}
            >
              Close
            </button>
          </div>
        </FormModal>
      </div>
    </PageFrame>
  );
}

function PaymentBadge({ paid }: { paid: boolean }) {
  return (
    <span className={cn('cd-payment-badge', paid ? 'cd-payment-badge--paid' : 'cd-payment-badge--unpaid')}>
      <span className="cd-payment-badge__dot" aria-hidden="true" />
      {paid ? 'Paid' : 'Not paid'}
    </span>
  );
}

function SessionActions({
  session,
  onExercises,
  className = 'cd-action-group',
}: {
  session: SessionRow;
  onExercises: () => void;
  className?: string;
}) {
  return (
    <div className={className} aria-label="Session actions">
      <a href={session.viewPath} target="_blank" rel="noopener noreferrer" className="cd-download-icon-btn" title="View session report" aria-label="View session report">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
          <path strokeLinecap="round" strokeLinejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
          <path strokeLinecap="round" strokeLinejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
        </svg>
        <span>View report</span>
      </a>
      <button
        type="button"
        className="cd-download-icon-btn"
        title="Download session report"
        aria-label="Download session report"
        onClick={() => void queueExport(`/patient/exports/session/${encodeURIComponent(session.encryptedId)}`)}
      >
        <DownloadIcon size={16} />
        <span>Download PDF</span>
      </button>
      <button type="button" className="cd-download-icon-btn" title="View exercises" aria-label="View exercises" onClick={onExercises}>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
          <path strokeLinecap="round" strokeLinejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
        </svg>
        <span>Exercises</span>
      </button>
    </div>
  );
}

function InfoField({ label, text }: { label: string; text: string }) {
  return (
    <div className="cd-session-info-field">
      <p className="cd-session-info-label">{label}</p>
      <p className="cd-session-info-text">{text}</p>
    </div>
  );
}

function StatChip({ label, value, unit, icon }: { label: string; value: string | number; unit: string; icon: ReactNode }) {
  return (
    <div className="cd-stat-chip">
      <dt className="cd-visually-hidden">{label}</dt>
      <dd>
        <span className="cd-stat-chip__icon" aria-hidden="true">
          {icon}
        </span>
        <span className="cd-stat-chip__value">{value}</span>
        <span className="cd-stat-chip__unit">{unit}</span>
      </dd>
    </div>
  );
}

function SetsIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path strokeLinecap="round" strokeLinejoin="round" d="m5 7 7-3 7 3-7 3-7-3Z" />
      <path strokeLinecap="round" strokeLinejoin="round" d="m5 12 7 3 7-3M5 17l7 3 7-3" />
    </svg>
  );
}

function RepsIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path strokeLinecap="round" strokeLinejoin="round" d="M17 7H7a4 4 0 0 0-4 4" />
      <path strokeLinecap="round" strokeLinejoin="round" d="m14 4 3 3-3 3M7 17h10a4 4 0 0 0 4-4" />
      <path strokeLinecap="round" strokeLinejoin="round" d="m10 20-3-3 3-3" />
    </svg>
  );
}

function DurationIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
      <circle cx="12" cy="13" r="7" />
      <path strokeLinecap="round" strokeLinejoin="round" d="M12 10v3l2 2M9 3h6" />
    </svg>
  );
}

function WeightIcon() {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
      <path strokeLinecap="round" strokeLinejoin="round" d="M6 9v6M3.5 10.5v3M18 9v6m2.5-4.5v3M6 12h12" />
    </svg>
  );
}

function ImageIcon() {
  return (
    <svg className="cd-attachment-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <rect x="3" y="4" width="18" height="16" rx="2" />
      <circle cx="9" cy="10" r="2" />
      <path strokeLinecap="round" strokeLinejoin="round" d="m5 18 5-5 3 3 2-2 4 4" />
    </svg>
  );
}

function FileIcon() {
  return (
    <svg className="cd-attachment-link__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true">
      <path strokeLinecap="round" strokeLinejoin="round" d="M6 3h8l4 4v14H6V3Z" />
      <path strokeLinecap="round" strokeLinejoin="round" d="M14 3v5h5M9 13h6M9 17h6" />
    </svg>
  );
}
