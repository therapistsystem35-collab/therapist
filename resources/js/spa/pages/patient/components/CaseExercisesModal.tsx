import type { ReactElement } from 'react';
import { ErrorState } from '@/components/common/ErrorState';
import { FormModal } from '@/components/common/modal/FormModal';
import { SoftButton } from '@/components/common/SoftButton';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { SessionExercise, SessionExercises } from '../../../lib/api/patient/cases';
import { padServerDay } from './serverDay';
import {
  CalendarDaysOutlineIcon,
  DocumentIcon,
  EquipmentIcon,
  HeartOutlineIcon,
  PhotoIcon,
  PlayCircleIcon,
  RepsIcon,
  SetsIcon,
  TimerIcon,
  WeightIcon,
} from './CaseIcons';

/**
 * The "Session exercises" modal of the Filament Patient case page (x-form-modal, `cd-exercises-modal`):
 * the physio frame is the tm-modal (20px radius, subtle header and footer); the body, chips and attachments
 * are public/css/filament/Patient/Pages/case-detail.css (styles/patient/case-detail.css).
 */
type Props = {
  open: boolean;
  onClose: () => void;
  exercises: SessionExercises | undefined;
  failed: boolean;
  retrying: boolean;
  onRetry: () => void;
  onOpenDocument: (documentId: string, download: boolean) => void;
};

function EmptyState({ title, description, icon }: { title: string; description: string; icon: 'calendar' | 'heart' }) {
  return (
    <div className="cd-empty-state cd-empty-state--compact" role="status" data-pt="empty-state">
      <div className="cd-empty-state__icon-wrap" aria-hidden="true">
        {icon === 'heart' ? <HeartOutlineIcon /> : <CalendarDaysOutlineIcon />}
      </div>
      <h3 className="cd-empty-state__title">{title}</h3>
      <p className="cd-empty-state__description">{description}</p>
    </div>
  );
}

function Chip({ label, icon, value, unit }: { label: string; icon: ReactElement; value: string; unit: string }) {
  return (
    <div className="cd-stat-chip">
      <dt className="cd-visually-hidden">{label}</dt>
      <dd>
        <span className="cd-stat-chip__icon" aria-hidden="true">{icon}</span>
        <span className="cd-stat-chip__value">{value}</span>
        <span className="cd-stat-chip__unit">{unit}</span>
      </dd>
    </div>
  );
}

function ExerciseCard({ exercise, onOpenDocument }: { exercise: SessionExercise; onOpenDocument: Props['onOpenDocument'] }) {
  const hasChips = exercise.sets !== null || exercise.reps !== null || exercise.durationSeconds !== null || exercise.weight !== null;
  const hasAttachments = exercise.videoUrl !== null || exercise.documents.length > 0;

  return (
    <article className="cd-exercise-card" data-pt="exercise-row">
      <h3 className="cd-exercise-card__title" dir="auto">{exercise.name ?? t('patient.case_detail_page.exercise')}</h3>

      {hasChips ? (
        <dl className="cd-exercise-meta">
          {exercise.sets !== null ? <Chip label={t('patient.case_detail_page.sets')} icon={<SetsIcon />} value={String(exercise.sets)} unit={t('patient.case_detail_page.unit_sets')} /> : null}
          {exercise.reps !== null ? <Chip label={t('patient.case_detail_page.repetitions')} icon={<RepsIcon />} value={String(exercise.reps)} unit={t('patient.case_detail_page.unit_reps')} /> : null}
          {exercise.durationSeconds !== null ? <Chip label={t('patient.case_detail_page.duration')} icon={<TimerIcon />} value={String(exercise.durationSeconds)} unit={t('patient.case_detail_page.unit_sec')} /> : null}
          {exercise.weight !== null ? <Chip label={t('patient.case_detail_page.weight')} icon={<WeightIcon />} value={exercise.weight} unit={t('patient.case_detail_page.unit_kg')} /> : null}
        </dl>
      ) : null}

      {exercise.equipment ? (
        <p className="cd-exercise-equipment">
          <EquipmentIcon />
          <span dir="auto">{exercise.equipment}</span>
        </p>
      ) : null}

      {exercise.notes ? <p className="cd-exercise-notes" dir="auto">{exercise.notes}</p> : null}

      {hasAttachments ? (
        <div className="cd-exercise-attachments">
          <p className="cd-exercise-attachments__label">{t('patient.case_detail_page.attachments')}</p>
          <ul className="cd-exercise-attachments__list">
            {exercise.videoUrl ? (
              <li>
                <a className="cd-attachment-link cd-attachment-link--video" href={exercise.videoUrl} target="_blank" rel="noopener noreferrer">
                  <PlayCircleIcon className="cd-attachment-link__icon" />
                  {t('patient.case_detail_page.watch_video')}
                </a>
              </li>
            ) : null}
            {exercise.documents.map((document) => (
              <li key={document.id}>
                <button
                  type="button"
                  className={`cd-attachment-link ${document.isImage ? 'cd-attachment-link--image' : 'cd-attachment-link--file'}`}
                  onClick={() => onOpenDocument(document.id, !document.isImage)}
                >
                  {document.isImage ? <PhotoIcon className="cd-attachment-link__icon" /> : <DocumentIcon className="cd-attachment-link__icon" />}
                  <span dir="auto">{document.name ?? t(document.isImage ? 'patient.case_detail_page.image' : 'patient.case_detail_page.document')}</span>
                </button>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </article>
  );
}

export function CaseExercisesModal({ open, onClose, exercises, failed, retrying, onRetry, onOpenDocument }: Props) {
  const { locale } = useLocale();

  return (
    <FormModal
      title={t('patient.case_detail_page.session_exercises')}
      subtitle={t('patient.case_detail_page.sets_reps_and_attachments_for_this_session')}
      dialogId="patient-session-exercises"
      frame="physio"
      size="form"
      open={open}
      onClose={onClose}
      footer={<SoftButton tone="neutral" size="modal" onClick={onClose}>{t('patient.case_detail_page.close')}</SoftButton>}
    >
      <div className="cd-exercises-modal-body" data-pt="modal">
        {failed && exercises === undefined ? (
          <ErrorState size="compact" onRetry={onRetry} retrying={retrying} />
        ) : exercises === undefined ? (
          <EmptyState title={t('patient.case_detail_page.select_a_session')} description={t('patient.case_detail_page.choose_exercises_on_a_session_row_to_load')} icon="calendar" />
        ) : (
          <div className="cd-session-exercises-panel">
            <p className="cd-session-exercises-date">
              {exercises.date ? formatServerDay(locale === 'ar' ? exercises.date : padServerDay(exercises.date), locale, exercises.dateIso) : t('patient.case_detail_page.session_2')}
            </p>

            {exercises.notes || exercises.feedback || exercises.treatment ? (
              <div className="cd-session-info-block">
                {exercises.notes ? (
                  <div className="cd-session-info-field">
                    <p className="cd-session-info-label">{t('patient.case_detail_page.session_notes')}</p>
                    <p className="cd-session-info-text" dir="auto">{exercises.notes}</p>
                  </div>
                ) : null}
                {exercises.feedback ? (
                  <div className="cd-session-info-field">
                    <p className="cd-session-info-label">{t('patient.case_detail_page.feedback')}</p>
                    <p className="cd-session-info-text" dir="auto">{exercises.feedback}</p>
                  </div>
                ) : null}
                {exercises.treatment ? (
                  <div className="cd-session-info-field">
                    <p className="cd-session-info-label">{t('patient.case_detail_page.treatment')}</p>
                    <p className="cd-session-info-text" dir="auto">{exercises.treatment}</p>
                  </div>
                ) : null}
              </div>
            ) : null}

            {exercises.exercises.length === 0 ? (
              <EmptyState title={t('patient.case_detail_page.no_exercises_yet')} description={t('patient.case_detail_page.no_exercises_recorded_for_this_session')} icon="heart" />
            ) : (
              exercises.exercises.map((exercise, index) => <ExerciseCard key={`${exercise.name ?? ''}-${index}`} exercise={exercise} onOpenDocument={onOpenDocument} />)
            )}
          </div>
        )}
      </div>
    </FormModal>
  );
}
