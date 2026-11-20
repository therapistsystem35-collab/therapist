import { ButtonLink } from '@/components/common/Button';
import { DescriptionList, type DescriptionItem } from '@/components/common/DescriptionList';
import { FormModal } from '@/components/common/modal/FormModal';
import { ModalSection } from '@/components/common/SectionLabel';
import { SessionMutedText } from '@/components/common/session/SessionSection';
import type { SessionExerciseRow } from '@/lib/api/physio/caseSession';
import { useExercise } from '@/lib/api/shared/exercises';
import { t } from '@/lib/i18n/t';
import { frequencyParts, panelText, SIDE_KEYS } from './sessionFormat';

const DIALOG_ID = 'session-exercise-details';

const libraryUrl = (id: string): string => `/physio-dashboard/exercises/details?exercise=${encodeURIComponent(id)}`;

const present = (text: string | null | undefined): text is string => text !== null && text !== undefined && text.trim() !== '';

/** The dose of the logged row: only the values that were set. */
function prescriptionItems(row: SessionExerciseRow): DescriptionItem[] {
  const often = frequencyParts({ ...row, side: null });

  return [
    row.sets !== null ? { label: panelText('field_sets'), value: String(row.sets) } : null,
    row.reps !== null ? { label: panelText('field_reps'), value: String(row.reps) } : null,
    row.weight !== null ? { label: panelText('field_weight'), value: String(row.weight) } : null,
    row.duration_seconds !== null ? { label: panelText('field_duration'), value: String(row.duration_seconds) } : null,
    often.length > 0 ? { label: panelText('how_often'), value: often.join(', ') } : null,
    row.side !== null ? { label: panelText('field_side'), value: panelText(SIDE_KEYS[row.side]) } : null,
    present(row.equipment) ? { label: panelText('field_equipment'), value: row.equipment } : null,
  ].filter((item): item is DescriptionItem => item !== null);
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

  const facts: DescriptionItem[] = [
    present(data.target_muscle_label) ? { label: t('physio.exercise_details.target_muscle'), value: data.target_muscle_label } : null,
    present(data.difficulty_label) ? { label: t('physio.exercise_details.difficulty'), value: data.difficulty_label } : null,
    present(data.equipment_needed) ? { label: t('physio.exercise_details.equipment'), value: data.equipment_needed } : null,
  ].filter((item): item is DescriptionItem => item !== null);
  const steps = data.instruction_steps.filter(present);

  return (
    <div className="flex min-w-0 flex-col gap-4">
      <div className="flex min-w-0 flex-col gap-1">
        <h4 className="m-0 text-label font-medium text-muted-foreground">{t('physio.exercise_details.description')}</h4>
        <p className="m-0 text-sm leading-normal whitespace-pre-wrap [overflow-wrap:anywhere]">{present(data.desc) ? data.desc : t('physio.exercise_details.no_description_provided')}</p>
      </div>
      {steps.length > 0 ? (
        <div className="flex min-w-0 flex-col gap-1">
          <h4 className="m-0 text-label font-medium text-muted-foreground">{t('physio.exercise_details.exercise_flow')}</h4>
          <ol className="m-0 list-decimal space-y-1 ps-5 text-sm leading-normal [overflow-wrap:anywhere]">
            {steps.map((step, index) => <li key={`${index}-${step}`}>{step}</li>)}
          </ol>
        </div>
      ) : null}
      {facts.length > 0 ? <DescriptionList columns={2} items={facts} /> : null}
      {present(data.video_url) ? (
        <p className="m-0 text-sm">
          <a href={data.video_url} target="_blank" rel="noopener noreferrer" className="font-medium text-primary underline-offset-2 hover:underline">{t('physio.exercise_details.watch_exercise_video')}</a>
        </p>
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
  const items = row === null ? [] : prescriptionItems(row);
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
            {items.length === 0 && notes === null ? (
              <SessionMutedText>{panelText('no_dose_set')}</SessionMutedText>
            ) : (
              <div className="flex min-w-0 flex-col gap-4">
                {items.length > 0 ? <DescriptionList columns={2} items={items} /> : null}
                {notes !== null ? (
                  <div className="flex min-w-0 flex-col gap-1">
                    <h4 className="m-0 text-label font-medium text-muted-foreground">{panelText('field_notes')}</h4>
                    <p className="m-0 text-sm leading-normal whitespace-pre-wrap [overflow-wrap:anywhere]">{notes}</p>
                  </div>
                ) : null}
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
