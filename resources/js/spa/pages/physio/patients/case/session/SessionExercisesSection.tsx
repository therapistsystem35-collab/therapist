import { useState } from 'react';
import { EmptyState } from '@/components/common/EmptyState';
import { DownloadIcon, Icon, ListIcon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Pagination } from '@/components/common/Pagination';
import {
  RecordTable,
  RecordTableActions,
  RecordTableButton,
  RecordTableCell,
  RecordTableField,
  RecordTableRow,
  type RecordTableColumn,
} from '@/components/common/RecordTable';
import { RowActions } from '@/components/common/RowActions';
import { CellMeta, CellSubline, ExercisesCount, ExercisesEmpty, ExercisesPager, ExercisesToolbar, InlineFields, RowsPerPage } from '@/components/common/session/SessionTable';
import { SessionSection } from '@/components/common/session/SessionSection';
import { Select } from '@/components/common/Select';
import { SoftButton } from '@/components/common/SoftButton';
import { Text } from '@/components/common/Text';
import {
  doseOf,
  EXERCISE_SIDES,
  useRemoveSessionExercise,
  useUpdateSessionExercise,
  type ExerciseDoseFields,
  type SessionExerciseRow,
  type SessionPanelData,
} from '@/lib/api/physio/caseSession';
import { useQueuePanelExport } from '@/lib/api/queuePanelExport';
import { useCaseUnsaved } from '../caseUnsaved';
import { AddExerciseModal } from './AddExerciseModal';
import { useCreateExerciseModal } from './CreateExerciseModal';
import { ExercisePicker } from './ExercisePicker';
import { frequencyParts, panelChoice, panelText, SIDE_KEYS } from './sessionFormat';

const PER_PAGE = [10, 25, 50] as const;
/** Str::limit($notes, 30) of the table's Notes column. */
const NOTES_LIMIT = 30;
const COLUMNS = 8;

type Editing = { id: string; exerciseId: string; exerciseName: string; dose: ExerciseDoseFields; start: string };

const stamp = (exerciseId: string, dose: ExerciseDoseFields) => JSON.stringify([exerciseId, dose]);
const limited = (text: string) => (text.length > NOTES_LIMIT ? `${text.slice(0, NOTES_LIMIT).trimEnd()}...` : text);

/** EXERCISES: the logged exercises with their dose (inline edit, remove), the PDF of the program, and the add and create buttons. */
export function SessionExercisesSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const [perPage, setPerPage] = useState<number>(PER_PAGE[0]);
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<Editing | null>(null);
  const [removing, setRemoving] = useState<string | null>(null);
  const [addOpen, setAddOpen] = useState(false);
  const [programConfirm, setProgramConfirm] = useState(false);
  const update = useUpdateSessionExercise(patientId, caseId, session.id);
  const remove = useRemoveSessionExercise(patientId, caseId, session.id);
  const programExport = useQueuePanelExport('/physio-dashboard/exports/exercise-program');
  const create = useCreateExerciseModal(!closed);
  useCaseUnsaved('session-dose-edit', editing !== null && stamp(editing.exerciseId, editing.dose) !== editing.start);

  const rows = session.exercises;
  const total = rows.length;
  const lastPage = Math.max(1, Math.ceil(total / perPage));
  const current = Math.min(page, lastPage);
  const offset = (current - 1) * perPage;
  const pageRows = rows.slice(offset, offset + perPage);

  const startEdit = (row: SessionExerciseRow) => {
    update.reset();
    setRemoving(null);
    const dose = doseOf(row);
    setEditing({ id: row.id, exerciseId: '', exerciseName: row.name, dose, start: stamp('', dose) });
  };
  const setDose = (patch: Partial<ExerciseDoseFields>) => setEditing((state) => (state === null ? state : { ...state, dose: { ...state.dose, ...patch } }));
  const save = () => {
    if (editing !== null) {
      update.mutate({ rowId: editing.id, exerciseId: editing.exerciseId, dose: editing.dose }, { onSuccess: () => setEditing(null) });
    }
  };
  const download = () => {
    if (session.exercises_without_dose > 0) {
      setProgramConfirm(true);
      return;
    }
    programExport.mutate({ patient_id: patientId, case_id: caseId, session_id: session.id });
  };

  const columns: RecordTableColumn[] = [
    { key: 'index', header: panelText('col_number'), width: 'index' },
    { key: 'exercise', header: panelText('col_exercise') },
    { key: 'sets', header: panelText('col_sets') },
    { key: 'reps', header: panelText('col_reps') },
    { key: 'weight', header: panelText('col_weight'), hideBelow: 'xl' },
    { key: 'duration', header: panelText('col_duration') },
    { key: 'notes', header: panelText('col_notes'), hideBelow: 'xl' },
    { key: 'actions', header: panelText('col_actions') },
  ];
  const errors = update.fieldErrors;

  const numberCell = (key: 'sets' | 'reps' | 'weight' | 'duration_seconds', label: string, placeholder: string, min: number, max: number, hideBelow?: 'xl', step?: string) => (
    <RecordTableCell label={label} hideBelow={hideBelow}>
      <RecordTableField error={errors[`exerciseForm_${key}`]}>
        <Input
          type="number"
          min={min}
          max={max}
          step={step}
          aria-label={label}
          placeholder={placeholder}
          value={editing?.dose[key] ?? ''}
          invalid={Boolean(errors[`exerciseForm_${key}`])}
          onChange={(event) => setDose({ [key]: event.target.value })}
        />
      </RecordTableField>
    </RecordTableCell>
  );

  return (
    <SessionSection
      tone="exercises"
      title={panelText('exercises')}
      subtitle={panelText('exercises_subtitle')}
      collapsedSubtitle={panelText('tap_to_expand')}
      toggleLabel={panelText('toggle_exercises')}
      padded={false}
      actions={(
        <>
          {total > 0 ? (
            <SoftButton tone="info" icon={<Icon icon={DownloadIcon} />} busy={programExport.isPending} busyLabel={panelText('preparing')} onClick={download}>
              {panelText('download_pdf')}
            </SoftButton>
          ) : null}
          {!closed ? (
            <>
              <SoftButton tone="info" icon={<Icon icon={PlusIcon} />} disabled={!create.ready} onClick={create.open}>{panelText('create_exercise')}</SoftButton>
              <SoftButton tone="primary" icon={<Icon icon={PlusIcon} />} onClick={() => setAddOpen(true)}>{panelText('add_exercise')}</SoftButton>
            </>
          ) : null}
        </>
      )}
    >
      {total > 0 ? (
        <>
          <ExercisesToolbar>
            <ExercisesCount>{panelChoice('exercise_count', total)}</ExercisesCount>
            <RowsPerPage>
              <Label htmlFor="session-rows-per-page">{panelText('rows')}</Label>
              <Select id="session-rows-per-page" value={String(perPage)} onChange={(event) => { setPerPage(Number(event.target.value)); setPage(1); }}>
                {PER_PAGE.map((option) => <option key={option} value={option}>{option}</option>)}
              </Select>
            </RowsPerPage>
          </ExercisesToolbar>
          <RecordTable columns={columns} label={panelText('exercises')}>
            {pageRows.map((row, index) => {
              const number = String(offset + index + 1);
              if (editing?.id === row.id) {
                return [
                  <RecordTableRow key={`${row.id}-edit`} state="edit">
                    <RecordTableCell label={panelText('col_number')} tone="muted">{number}</RecordTableCell>
                    <RecordTableCell label={panelText('col_exercise')}>
                      <RecordTableField error={errors.exerciseForm_exercise_id}>
                        <ExercisePicker
                          id={`session-dose-edit-${row.id}`}
                          filters={false}
                          value={editing.exerciseId === '' ? row.id : editing.exerciseId}
                          valueLabel={editing.exerciseName}
                          invalid={Boolean(errors.exerciseForm_exercise_id)}
                          onChange={(exercise) => setEditing({ ...editing, exerciseId: exercise.id, exerciseName: exercise.name })}
                        />
                      </RecordTableField>
                    </RecordTableCell>
                    {numberCell('sets', panelText('col_sets'), panelText('col_sets'), 1, 20)}
                    {numberCell('reps', panelText('col_reps'), panelText('col_reps'), 1, 500)}
                    {numberCell('weight', panelText('col_weight'), panelText('unit_kg'), 0, 1000, 'xl', '0.5')}
                    {numberCell('duration_seconds', panelText('col_duration'), panelText('unit_sec'), 1, 86400)}
                    <RecordTableCell label={panelText('col_notes')} hideBelow="xl">
                      <RecordTableField error={errors.exerciseForm_notes}>
                        <Input aria-label={panelText('col_notes')} maxLength={1000} placeholder={panelText('ph_row_notes')} value={editing.dose.notes} onChange={(event) => setDose({ notes: event.target.value })} />
                      </RecordTableField>
                    </RecordTableCell>
                    <RecordTableCell label={panelText('col_actions')}>
                      <RecordTableActions>
                        <RecordTableButton tone="primary" busy={update.isPending} busyLabel={panelText('saving')} onClick={save}>{panelText('save')}</RecordTableButton>
                        <RecordTableButton tone="ghost" disabled={update.isPending} onClick={() => setEditing(null)}>{panelText('cancel')}</RecordTableButton>
                      </RecordTableActions>
                    </RecordTableCell>
                  </RecordTableRow>,
                  <RecordTableRow key={`${row.id}-frequency`} state="edit">
                    <RecordTableCell label={panelText('how_often')} span={COLUMNS - 1}>
                      <InlineFields>
                        <RecordTableField error={errors.exerciseForm_times_per_day}>
                          <Input type="number" min={1} max={10} aria-label={panelText('field_times_per_day')} placeholder={panelText('ph_times_a_day')} value={editing.dose.times_per_day} onChange={(event) => setDose({ times_per_day: event.target.value })} />
                        </RecordTableField>
                        <RecordTableField error={errors.exerciseForm_days_per_week}>
                          <Input type="number" min={1} max={7} aria-label={panelText('field_days_per_week')} placeholder={panelText('ph_days_a_week')} value={editing.dose.days_per_week} onChange={(event) => setDose({ days_per_week: event.target.value })} />
                        </RecordTableField>
                        <RecordTableField error={errors.exerciseForm_side}>
                          <Select aria-label={panelText('field_side')} value={editing.dose.side} onChange={(event) => setDose({ side: event.target.value })}>
                            <option value="">{panelText('side_not_set_row')}</option>
                            {EXERCISE_SIDES.map((side) => <option key={side} value={side}>{panelText(SIDE_KEYS[side])}</option>)}
                          </Select>
                        </RecordTableField>
                      </InlineFields>
                    </RecordTableCell>
                  </RecordTableRow>,
                ];
              }
              if (removing === row.id) {
                return (
                  <RecordTableRow key={row.id} state="delete">
                    <RecordTableCell label="" span={COLUMNS - 1} tone="danger">{panelText('remove_question', { name: row.name })}</RecordTableCell>
                    <RecordTableCell label={panelText('col_actions')}>
                      <RecordTableActions>
                        <RecordTableButton tone="danger" busy={remove.isPending} busyLabel={panelText('removing')} onClick={() => remove.mutate(row.id, { onSuccess: () => setRemoving(null) })}>{panelText('remove')}</RecordTableButton>
                        <RecordTableButton tone="ghost" disabled={remove.isPending} onClick={() => setRemoving(null)}>{panelText('cancel')}</RecordTableButton>
                      </RecordTableActions>
                    </RecordTableCell>
                  </RecordTableRow>
                );
              }
              const frequency = frequencyParts(row);

              return (
                <RecordTableRow key={row.id}>
                  <RecordTableCell label={panelText('col_number')} tone="muted">{number}</RecordTableCell>
                  <RecordTableCell label={panelText('col_exercise')}>
                    {row.name}
                    {row.body_area ? <CellMeta>{row.body_area}</CellMeta> : null}
                  </RecordTableCell>
                  <RecordTableCell label={panelText('col_sets')}>{row.sets ?? '—'}</RecordTableCell>
                  <RecordTableCell label={panelText('col_reps')}>{row.reps ?? '—'}</RecordTableCell>
                  <RecordTableCell label={panelText('col_weight')} hideBelow="xl">{row.weight ? panelText('weight_kg', { count: row.weight }) : '—'}</RecordTableCell>
                  <RecordTableCell label={panelText('col_duration')}>
                    {row.duration_seconds ? panelText('duration_sec', { count: row.duration_seconds }) : '—'}
                    {frequency.length > 0 ? <CellSubline>{frequency.join(' · ')}</CellSubline> : null}
                  </RecordTableCell>
                  <RecordTableCell label={panelText('col_notes')} hideBelow="xl">{row.notes ? limited(row.notes) : '—'}</RecordTableCell>
                  <RecordTableCell label={panelText('col_actions')}>
                    {closed ? null : (
                      <RowActions
                        variant="outlined"
                        label={row.name}
                        nameSeparator=" "
                        primary={{ label: panelText('edit'), icon: <Icon icon={PencilIcon} />, tone: 'view', title: panelText('edit'), onSelect: () => startEdit(row) }}
                        secondary={{ label: panelText('remove'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', title: panelText('remove'), onSelect: () => { setEditing(null); setRemoving(row.id); } }}
                      />
                    )}
                  </RecordTableCell>
                </RecordTableRow>
              );
            })}
          </RecordTable>
          <ExercisesPager>
            <Pagination variant="numbered" align="center" page={current} lastPage={lastPage} total={total} perPage={perPage} onPage={setPage} label={panelText('exercises_label')} />
          </ExercisesPager>
        </>
      ) : (
        <ExercisesEmpty>
          <EmptyState appearance="physio" size="compact" icon={ListIcon} title={panelText('empty_exercises')} description={panelText('empty_exercises_hint')} />
        </ExercisesEmpty>
      )}

      {!closed ? <AddExerciseModal patientId={patientId} caseId={caseId} sessionId={session.id} open={addOpen} onClose={() => setAddOpen(false)} /> : null}
      {create.modal}
      <ConfirmModal
        title={panelText('program_title')}
        dialogId="program-confirm"
        open={programConfirm}
        locked={programExport.isPending}
        busy={programExport.isPending}
        onClose={() => setProgramConfirm(false)}
        onConfirm={() => programExport.mutate({ patient_id: patientId, case_id: caseId, session_id: session.id }, { onSettled: () => setProgramConfirm(false) })}
        confirmLabel={panelText('download_anyway')}
        busyLabel={panelText('preparing')}
      >
        <Text>{panelChoice('program_body', session.exercises_without_dose)}</Text>
      </ConfirmModal>
    </SessionSection>
  );
}
