import type { ReactElement } from 'react';
import { ErrorState } from '@/components/common/ErrorState';
import { FormModal } from '@/components/common/modal/FormModal';
import { SoftButton } from '@/components/common/SoftButton';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import type { SessionExercise, SessionExercises } from '../../../lib/api/patient/cases';
import {
  caseAttachmentIconClass,
  caseAttachmentLinkClass,
  caseChipClass,
  caseChipIconClass,
  caseChipUnitClass,
  caseChipValueBoxClass,
  caseChipValueClass,
  caseExerciseAttachmentsClass,
  caseExerciseAttachmentsLabelClass,
  caseExerciseAttachmentsListClass,
  caseExerciseCardClass,
  caseExerciseEquipmentClass,
  caseExerciseMetaClass,
  caseExerciseNotesClass,
  caseExerciseTitleClass,
  caseModalBodyClass,
  caseModalDateClass,
  caseModalEmptyClass,
  caseModalEmptyDescriptionClass,
  caseModalEmptyIconWrapClass,
  caseModalEmptyTitleClass,
  caseModalInfoBlockClass,
  caseModalInfoFieldClass,
  caseModalInfoLabelClass,
  caseModalInfoTextClass,
} from '@/components/patient/caseModalClasses';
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
 * are public/css/filament/Patient/Pages/case-detail.css (caseModalClasses.ts); the dialog frame (`#patient-session-exercises`) goes through FormModal's contentClassName / bodyClassName / footerClassName; only the portal-wide dialog overlay blur stays in styles/patient/case-detail.css.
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

/* The dialog frame of the Filament tm-modal (was styles/patient/case-detail.css, #patient-session-exercises). Below 768px the dialog is a full-height sheet (viewport minus 0.75rem, 0.5rem sides at <=480). */
const MODAL_CONTENT =
  'upto-767:inset-3 upto-767:h-auto upto-767:max-h-none upto-767:w-auto upto-767:max-w-none upto-767:sm:max-w-none upto-767:translate-x-0 upto-767:translate-y-0 upto-767:rounded-[1rem] upto-767:[&>:is(:first-child,:last-child)]:px-4 upto-480:inset-x-2';
const MODAL_BODY = 'flex flex-col overflow-hidden pb-0 upto-767:flex-auto';
const MODAL_FOOTER =
  'py-4 [&_button]:min-h-[48px] upto-767:flex-col-reverse upto-767:items-stretch upto-767:[&_button]:w-full upto-767:[&_button]:min-w-0 upto-767:[&_button]:justify-center';

function EmptyState({ title, description, icon }: { title: string; description: string; icon: 'calendar' | 'heart' }) {
  return (
    <div className={caseModalEmptyClass} role="status" data-pt="empty-state">
      <div className={caseModalEmptyIconWrapClass} aria-hidden="true">
        {icon === 'heart' ? <HeartOutlineIcon /> : <CalendarDaysOutlineIcon />}
      </div>
      <h3 className={caseModalEmptyTitleClass}>{title}</h3>
      <p className={caseModalEmptyDescriptionClass}>{description}</p>
    </div>
  );
}

function Chip({ label, icon, value, unit }: { label: string; icon: ReactElement; value: string; unit: string }) {
  return (
    <div className={caseChipClass}>
      <dt className="sr-only">{label}</dt>
      <dd className={caseChipValueBoxClass}>
        <span className={caseChipIconClass} aria-hidden="true">{icon}</span>
        <span className={caseChipValueClass}>{value}</span>
        <span className={caseChipUnitClass}>{unit}</span>
      </dd>
    </div>
  );
}

function ExerciseCard({ exercise, onOpenDocument }: { exercise: SessionExercise; onOpenDocument: Props['onOpenDocument'] }) {
  const hasChips = exercise.sets !== null || exercise.reps !== null || exercise.durationSeconds !== null || exercise.weight !== null;
  const hasAttachments = exercise.videoUrl !== null || exercise.documents.length > 0;

  return (
    <article className={caseExerciseCardClass} data-pt="exercise-row">
      <h3 className={caseExerciseTitleClass} dir="auto">{exercise.name ?? t('patient.case_detail_page.exercise')}</h3>

      {hasChips ? (
        <dl className={caseExerciseMetaClass}>
          {exercise.sets !== null ? <Chip label={t('patient.case_detail_page.sets')} icon={<SetsIcon />} value={String(exercise.sets)} unit={t('patient.case_detail_page.unit_sets')} /> : null}
          {exercise.reps !== null ? <Chip label={t('patient.case_detail_page.repetitions')} icon={<RepsIcon />} value={String(exercise.reps)} unit={t('patient.case_detail_page.unit_reps')} /> : null}
          {exercise.durationSeconds !== null ? <Chip label={t('patient.case_detail_page.duration')} icon={<TimerIcon />} value={String(exercise.durationSeconds)} unit={t('patient.case_detail_page.unit_sec')} /> : null}
          {exercise.weight !== null ? <Chip label={t('patient.case_detail_page.weight')} icon={<WeightIcon />} value={exercise.weight} unit={t('patient.case_detail_page.unit_kg')} /> : null}
        </dl>
      ) : null}

      {exercise.equipment ? (
        <p className={caseExerciseEquipmentClass}>
          <EquipmentIcon />
          <span dir="auto">{exercise.equipment}</span>
        </p>
      ) : null}

      {exercise.notes ? <p className={caseExerciseNotesClass} dir="auto">{exercise.notes}</p> : null}

      {hasAttachments ? (
        <div className={caseExerciseAttachmentsClass}>
          <p className={caseExerciseAttachmentsLabelClass}>{t('patient.case_detail_page.attachments')}</p>
          <ul className={caseExerciseAttachmentsListClass}>
            {exercise.videoUrl ? (
              <li>
                <a className={caseAttachmentLinkClass('video')} href={exercise.videoUrl} target="_blank" rel="noopener noreferrer">
                  <PlayCircleIcon className={caseAttachmentIconClass} />
                  {t('patient.case_detail_page.watch_video')}
                </a>
              </li>
            ) : null}
            {exercise.documents.map((document) => (
              <li key={document.id}>
                <button
                  type="button"
                  className={caseAttachmentLinkClass(document.isImage ? 'image' : 'file')}
                  onClick={() => onOpenDocument(document.id, !document.isImage)}
                >
                  {document.isImage ? <PhotoIcon className={caseAttachmentIconClass} /> : <DocumentIcon className={caseAttachmentIconClass} />}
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
      contentClassName={MODAL_CONTENT}
      bodyClassName={MODAL_BODY}
      footerClassName={MODAL_FOOTER}
      open={open}
      onClose={onClose}
      footer={<SoftButton tone="neutral" size="modal" onClick={onClose}>{t('patient.case_detail_page.close')}</SoftButton>}
    >
      <div className={caseModalBodyClass} data-pt="modal">
        {failed && exercises === undefined ? (
          <ErrorState size="compact" onRetry={onRetry} retrying={retrying} />
        ) : exercises === undefined ? (
          <EmptyState title={t('patient.case_detail_page.select_a_session')} description={t('patient.case_detail_page.choose_exercises_on_a_session_row_to_load')} icon="calendar" />
        ) : (
          <div className="block">
            <p className={caseModalDateClass}>
              {exercises.date ? formatServerDay(locale === 'ar' ? exercises.date : padServerDay(exercises.date), locale, exercises.dateIso) : t('patient.case_detail_page.session_2')}
            </p>

            {exercises.notes || exercises.feedback || exercises.treatment ? (
              <div className={caseModalInfoBlockClass}>
                {exercises.notes ? (
                  <div className={caseModalInfoFieldClass}>
                    <p className={caseModalInfoLabelClass}>{t('patient.case_detail_page.session_notes')}</p>
                    <p className={caseModalInfoTextClass} dir="auto">{exercises.notes}</p>
                  </div>
                ) : null}
                {exercises.feedback ? (
                  <div className={caseModalInfoFieldClass}>
                    <p className={caseModalInfoLabelClass}>{t('patient.case_detail_page.feedback')}</p>
                    <p className={caseModalInfoTextClass} dir="auto">{exercises.feedback}</p>
                  </div>
                ) : null}
                {exercises.treatment ? (
                  <div className={caseModalInfoFieldClass}>
                    <p className={caseModalInfoLabelClass}>{t('patient.case_detail_page.treatment')}</p>
                    <p className={caseModalInfoTextClass} dir="auto">{exercises.treatment}</p>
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
