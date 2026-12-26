import { ButtonAnchor, ButtonLink } from '@/components/common/Button';
import { CaseFactTile, CaseHighlightField, CaseTileGrid } from '@/components/common/casepage/CaseRead';
import { Icon, PlayIcon } from '@/components/common/icons';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalSection } from '@/components/common/SectionLabel';
import { SessionMutedText } from '@/components/common/session/SessionSection';
import type { SessionExerciseRow } from '@/lib/api/physio/caseSession';
import { useExercise } from '@/lib/api/shared/exercises';
import { t } from '@/lib/i18n/t';
import { HomeworkBadge } from './HomeworkBadge';
import { frequencyParts, panelText, SIDE_KEYS } from './sessionFormat';

const DIALOG_ID = 'session-exercise-details';

const libraryUrl = (id: string): string => `/physio-dashboard/exercises/details?exercise=${encodeURIComponent(id)}`;

const present = (text: string | null | undefined): text is string => text !== null && text !== undefined && text.trim() !== '';

type Fact = { label: string; value: string };

const facts = (items: (Fact | null)[]): Fact[] => items.filter((item): item is Fact => item !== null);

/** The numbers of the logged row, as stat tiles with their unit in the value. */
const doseStats = (row: SessionExerciseRow): Fact[] =>
  facts([
    row.sets !== null ? { label: panelText('col_sets'), value: String(row.sets) } : null,
    row.reps !== null ? { label: panelText('col_reps'), value: String(row.reps) } : null,
    row.weight !== null ? { label: panelText('col_weight'), value: panelText('weight_kg', { count: row.weight }) } : null,
    row.duration_seconds !== null ? { label: panelText('col_duration'), value: panelText('duration_sec', { count: row.duration_seconds }) } : null,
  ]);

/** How often, the side and the equipment, when they were set. */
function scheduleFacts(row: SessionExerciseRow): Fact[] {
  const often = frequencyParts({ ...row, side: null });

  return facts([
    often.length > 0 ? { label: panelText('how_often'), value: often.join(', ') } : null,
    row.side !== null ? { label: panelText('field_side'), value: panelText(SIDE_KEYS[row.side]) } : null,
    present(row.equipment) ? { label: panelText('field_equipment'), value: row.equipment } : null,
  ]);
}

function LibraryDetails({ exerciseId }: { exerciseId: string | null }) {
  const library = useExercise('physio', exerciseId ?? '');
  const data = library.data;

  if (exerciseId === null || library.isError) {
    return <SessionMutedText>{panelText('library_unavailable')}</SessionMutedText>;
  }
  if (data === undefined) {
    return <SessionMutedText>{panelText('library_loading')}</SessionMutedText>;
  }

  const details = facts([
    present(data.target_muscle_label) ? { label: t('physio.exercise_details.target_muscle'), value: data.target_muscle_label } : null,
    present(data.difficulty_label) ? { label: t('physio.exercise_details.difficulty'), value: data.difficulty_label } : null,
    present(data.equipment_needed) ? { label: t('physio.exercise_details.equipment'), value: data.equipment_needed } : null,
  ]);
  const steps = data.instruction_steps.filter(present);

  return (
    <div className="flex min-w-0 flex-col gap-4">
      <div className="flex min-w-0 flex-col gap-1">
        <h4 className="m-0 text-label font-medium text-muted-foreground">{t('physio.exercise_details.description')}</h4>
        <p className="m-0 text-sm leading-normal whitespace-pre-wrap [overflow-wrap:anywhere]">{present(data.desc) ? data.desc : t('physio.exercise_details.no_description_provided')}</p>
      </div>
      {steps.length > 0 ? (
        <div className="flex min-w-0 flex-col gap-2">
          <h4 className="m-0 text-label font-medium text-muted-foreground">{t('physio.exercise_details.exercise_flow')}</h4>
          <ol className="m-0 flex list-none flex-col gap-2 p-0 text-sm leading-normal [overflow-wrap:anywhere]">
            {steps.map((step, index) => (
              <li key={`${index}-${step}`} className="flex items-start gap-2.5">
                <span aria-hidden="true" className="mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-primary-soft text-[11px] font-semibold text-primary-ink">{index + 1}</span>
                <span className="min-w-0">{step}</span>
              </li>
            ))}
          </ol>
        </div>
      ) : null}
      {details.length > 0 ? (
        <CaseTileGrid columns={3}>
          {details.map((fact) => <CaseFactTile key={fact.label} label={fact.label}>{fact.value}</CaseFactTile>)}
        </CaseTileGrid>
      ) : null}
      {present(data.video_url) ? (
        <div>
          <ButtonAnchor href={data.video_url} variant="tinted" size="record" icon={<Icon icon={PlayIcon} />} target="_blank" rel="noopener noreferrer">{t('physio.exercise_details.watch_exercise_video')}</ButtonAnchor>
        </div>
      ) : null}
    </div>
  );
}

/**
 * View details of a logged exercise, read only: the dose written on the session (every value that was set, the notes in
 * full) and, loaded only while the dialog is open, what the library says about the exercise. "Open in library" shows
 * when the library exercise is known.
 */
export function ExerciseDetailsModal({ row, onClose }: { row: SessionExerciseRow | null; onClose: () => void }) {
  const stats = row === null ? [] : doseStats(row);
  const schedule = row === null ? [] : scheduleFacts(row);
  const notes = row !== null && present(row.notes) ? row.notes : null;
  const exerciseId = row?.exercise_id ?? null;

  return (
    <FormModal
      title={row?.name ?? ''}
      subtitle={row !== null && present(row.body_area) ? row.body_area : undefined}
      dialogId={DIALOG_ID}
      size="form"
      frame="physio"
      mobileFullScreen
      open={row !== null}
      onClose={onClose}
      cancelLabel={panelText('close')}
      footerCancel
      footer={exerciseId !== null ? <ButtonLink to={libraryUrl(exerciseId)} variant="outlined">{panelText('open_in_library')}</ButtonLink> : null}
    >
      {row !== null ? (
        <div className="pb-5">
          <ModalSection label={panelText('prescription')} labelId={`${DIALOG_ID}-prescription`}>
            <div className="mb-3"><HomeworkBadge homework={row.is_homework} /></div>
            {stats.length === 0 && schedule.length === 0 && notes === null ? (
              <SessionMutedText>{panelText('no_dose_set')}</SessionMutedText>
            ) : (
              <div className="flex min-w-0 flex-col gap-3">
                {stats.length > 0 ? (
                  <CaseTileGrid columns={4}>
                    {stats.map((fact) => <CaseFactTile key={fact.label} label={fact.label} stat>{fact.value}</CaseFactTile>)}
                  </CaseTileGrid>
                ) : null}
                {schedule.length > 0 ? (
                  <CaseTileGrid>
                    {schedule.map((fact) => <CaseFactTile key={fact.label} label={fact.label}>{fact.value}</CaseFactTile>)}
                  </CaseTileGrid>
                ) : null}
                {notes !== null ? <CaseHighlightField label={panelText('field_notes')}>{notes}</CaseHighlightField> : null}
              </div>
            )}
          </ModalSection>
          <ModalSection label={panelText('about_exercise')} labelId={`${DIALOG_ID}-about`}>
            <LibraryDetails exerciseId={exerciseId} />
          </ModalSection>
        </div>
      ) : null}
    </FormModal>
  );
}
