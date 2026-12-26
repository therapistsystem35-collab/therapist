import { caseAction } from '@/components/common/casepage/CaseControls';
import { useState } from 'react';
import { Button } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { CaseEmptyLine } from '@/components/common/casepage/CaseRead';
import { DownloadIcon, EyeIcon, Icon, PencilIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Input } from '@/components/common/Input';
import { Label } from '@/components/common/Label';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Pagination } from '@/components/common/Pagination';
import { RowActions } from '@/components/common/RowActions';
import {
  RecordTable,
  RecordTableActions,
  RecordTableButton,
  RecordTableCell,
  RecordTableField,
  RecordTableFolded,
  RecordTableFoldedLine,
  RecordTableRow,
  type RecordTableColumn,
} from '@/components/common/RecordTable';
import { CellBadge, CellMeta, CellName, CellSubline, ExercisesFooter, InlineField, InlineFields, RowsPerPage } from '@/components/common/session/SessionTable';
import { SessionSection } from '@/components/common/session/SessionSection';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { Text } from '@/components/common/Text';
import {
  doseOf,
  EXERCISE_SIDES,
  useRemoveSessionExercise,
  useUpdateSessionExercise,
  type ExerciseDoseFields,
  type ExerciseProgramScope,
  type SessionExerciseRow,
  type SessionPanelData,
} from '@/lib/api/physio/caseSession';
import { useQueuePanelExport } from '@/lib/api/queuePanelExport';
import { useCaseUnsaved } from '../caseUnsaved';
import { AddExerciseModal } from './AddExerciseModal';
import { useCreateExerciseModal } from './CreateExerciseModal';
import { ExerciseDetailsModal } from './ExerciseDetailsModal';
import { ExercisePicker } from './ExercisePicker';
import { HomeworkBadge } from './HomeworkBadge';
import { frequencyParts, panelChoice, panelText, SIDE_KEYS } from './sessionFormat';

const PER_PAGE = [10, 25, 50] as const;
/** Str::limit($notes, 30) of the table's Notes column. */
const NOTES_LIMIT = 30;
const COLUMNS = 8;
/*
 * The name takes the free width. A narrow table (the split view's detail pane, an open sidebar) folds columns into the
 * name cell instead of squeezing it: Weight and Notes under 64rem, Duration too under 42rem.
 */
const FOLD_WEIGHT_NOTES = '@5xl';
const FOLD_DURATION = '@2xl';

type Editing = { id: string; exerciseId: string; exerciseName: string; dose: ExerciseDoseFields; start: string };

const stamp = (exerciseId: string, dose: ExerciseDoseFields) => JSON.stringify([exerciseId, dose]);
/** The Download PDF menu, in order: what each choice prints. */
const PROGRAM_SCOPES: { scope: ExerciseProgramScope; key: string; includes: (row: SessionExerciseRow) => boolean }[] = [
  { scope: 'homework', key: 'program_homework', includes: (row) => row.is_homework },
  { scope: 'clinic', key: 'program_clinic', includes: (row) => !row.is_homework },
  { scope: 'all', key: 'program_all', includes: () => true },
];
const limited = (text: string) => (text.length > NOTES_LIMIT ? `${text.slice(0, NOTES_LIMIT).trimEnd()}...` : text);

/**
 * EXERCISES: the logged exercises with their dose (inline edit, remove), each marked Homework or In clinic; only homework
 * reaches the patient portal. The title row has "Add exercise", then the quiet "Create exercise" and "Download PDF", a
 * menu of homework only, in clinic only or all. The pager and the rows-per-page select appear only past one page of 10.
 */
export function SessionExercisesSection({ patientId, caseId, session, closed }: { patientId: string; caseId: string; session: SessionPanelData; closed: boolean }) {
  const [perPage, setPerPage] = useState<number>(PER_PAGE[0]);
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<Editing | null>(null);
  const [removing, setRemoving] = useState<string | null>(null);
  const [viewing, setViewing] = useState<SessionExerciseRow | null>(null);
  const [addOpen, setAddOpen] = useState(false);
  const [programConfirm, setProgramConfirm] = useState<ExerciseProgramScope | null>(null);
  const update = useUpdateSessionExercise(patientId, caseId, session.id);
  const remove = useRemoveSessionExercise(patientId, caseId, session.id);
  const programExport = useQueuePanelExport('/physio-dashboard/exports/exercise-program');
  const create = useCreateExerciseModal();
  useCaseUnsaved('session-dose-edit', editing !== null && stamp(editing.exerciseId, editing.dose) !== editing.start);

  const rows = session.exercises;
  const total = rows.length;
  const paged = total > PER_PAGE[0];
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
  const scopeRows = (scope: ExerciseProgramScope) => rows.filter(PROGRAM_SCOPES.find((option) => option.scope === scope)!.includes);
  const withoutDose = (scope: ExerciseProgramScope) => scopeRows(scope).filter((row) => !row.has_dose).length;
  const exportProgram = (scope: ExerciseProgramScope, onSettled?: () => void) =>
    programExport.mutate({ patient_id: patientId, case_id: caseId, session_id: session.id, scope }, { onSettled });
  const download = (scope: ExerciseProgramScope) => {
    if (withoutDose(scope) > 0) {
      setProgramConfirm(scope);
      return;
    }
    exportProgram(scope);
  };

  const columns: RecordTableColumn[] = [
    { key: 'index', header: panelText('col_number'), width: 'number' },
    { key: 'exercise', header: panelText('col_exercise') },
    { key: 'sets', header: panelText('col_sets'), width: 'count' },
    { key: 'reps', header: panelText('col_reps'), width: 'count' },
    { key: 'weight', header: panelText('col_weight'), width: 'count', hideBelow: FOLD_WEIGHT_NOTES },
    { key: 'duration', header: panelText('col_duration'), width: 'short', hideBelow: FOLD_DURATION },
    { key: 'notes', header: panelText('col_notes'), width: 'date', hideBelow: FOLD_WEIGHT_NOTES },
    { key: 'actions', header: panelText('col_actions'), width: 'row-actions' },
  ];
  const errors = update.fieldErrors;

  const numberField = (key: 'sets' | 'reps' | 'weight' | 'duration_seconds', label: string, placeholder: string, min: number, max: number, step?: string) => (
    <RecordTableField error={errors[key]}>
      <Input
        type="number"
        min={min}
        max={max}
        step={step}
        aria-label={label}
        placeholder={placeholder}
        value={editing?.dose[key] ?? ''}
        invalid={Boolean(errors[key])}
        onChange={(event) => setDose({ [key]: event.target.value })}
      />
    </RecordTableField>
  );
  const numberCell = (key: 'sets' | 'reps', label: string, max: number) => (
    <RecordTableCell label={label}>{numberField(key, label, label, 1, max)}</RecordTableCell>
  );
  const weightField = () => numberField('weight', panelText('col_weight'), panelText('unit_kg'), 0, 1000, '0.5');
  const durationField = () => numberField('duration_seconds', panelText('col_duration'), panelText('unit_sec'), 1, 86400);
  const notesField = () => (
    <RecordTableField error={errors.notes}>
      <Input aria-label={panelText('col_notes')} maxLength={1000} placeholder={panelText('ph_row_notes')} value={editing?.dose.notes ?? ''} onChange={(event) => setDose({ notes: event.target.value })} />
    </RecordTableField>
  );

  return (
    <SessionSection
      title={panelText('exercises')}
      action={closed && total === 0 ? undefined : (
        <>
          {closed ? null : <Button writes variant="tinted" size="record" faceClassName={caseAction} icon={<Icon icon={PlusIcon} />} onClick={() => setAddOpen(true)}>{panelText('add_exercise')}</Button>}
          {total > 0 ? (
            <DropdownMenu
              align="end"
              appearance="physio"
              restoreFocus
              label={panelText('program_scope_label')}
              trigger={(
                <Button variant="ghost" size="record" faceClassName={caseAction} icon={<Icon icon={DownloadIcon} />} busy={programExport.isPending} busyLabel={panelText('preparing')}>
                  {panelText('download_pdf')}
                </Button>
              )}
            >
              {PROGRAM_SCOPES.map(({ scope, key }) => {
                const count = scopeRows(scope).length;
                return <DropdownMenuItem key={scope} disabled={count === 0} onSelect={() => download(scope)}>{panelText(key, { count })}</DropdownMenuItem>;
              })}
            </DropdownMenu>
          ) : null}
        </>
      )}
    >
      {total > 0 ? (
        <>
          <RecordTable columns={columns} label={panelText('exercises')}>
            {pageRows.map((row, index) => {
              const number = String(offset + index + 1);
              if (editing?.id === row.id) {
                return [
                  <RecordTableRow key={`${row.id}-edit`} state="edit">
                    <RecordTableCell label={panelText('col_number')} tone="muted" nowrap>{number}</RecordTableCell>
                    <RecordTableCell label={panelText('col_exercise')}>
                      <RecordTableField error={errors.exercise_id}>
                        <ExercisePicker
                          id={`session-dose-edit-${row.id}`}
                          filters={false}
                          value={editing.exerciseId === '' ? row.id : editing.exerciseId}
                          valueLabel={editing.exerciseName}
                          invalid={Boolean(errors.exercise_id)}
                          onChange={(exercise) => setEditing({ ...editing, exerciseId: exercise.id, exerciseName: exercise.name })}
                        />
                      </RecordTableField>
                    </RecordTableCell>
                    {numberCell('sets', panelText('col_sets'), 20)}
                    {numberCell('reps', panelText('col_reps'), 500)}
                    <RecordTableCell label={panelText('col_weight')} hideBelow={FOLD_WEIGHT_NOTES}>{weightField()}</RecordTableCell>
                    <RecordTableCell label={panelText('col_duration')} hideBelow={FOLD_DURATION}>{durationField()}</RecordTableCell>
                    <RecordTableCell label={panelText('col_notes')} hideBelow={FOLD_WEIGHT_NOTES}>{notesField()}</RecordTableCell>
                    <RecordTableCell label={panelText('col_actions')}>
                      <RecordTableActions>
                        <RecordTableButton writes tone="primary" busy={update.isPending} busyLabel={panelText('saving')} onClick={save}>{panelText('save')}</RecordTableButton>
                        <RecordTableButton tone="ghost" disabled={update.isPending} onClick={() => setEditing(null)}>{panelText('cancel')}</RecordTableButton>
                      </RecordTableActions>
                    </RecordTableCell>
                  </RecordTableRow>,
                  <RecordTableRow key={`${row.id}-frequency`} state="edit">
                    <RecordTableCell label={panelText('how_often')} span={COLUMNS - 1}>
                      <InlineFields>
                        <InlineField label={panelText('field_times_per_day')}>
                          <RecordTableField error={errors.times_per_day}>
                            <Input type="number" min={1} max={10} aria-label={panelText('field_times_per_day')} placeholder={panelText('ph_times_a_day')} value={editing.dose.times_per_day} onChange={(event) => setDose({ times_per_day: event.target.value })} />
                          </RecordTableField>
                        </InlineField>
                        <InlineField label={panelText('field_days_per_week')}>
                          <RecordTableField error={errors.days_per_week}>
                            <Input type="number" min={1} max={7} aria-label={panelText('field_days_per_week')} placeholder={panelText('ph_days_a_week')} value={editing.dose.days_per_week} onChange={(event) => setDose({ days_per_week: event.target.value })} />
                          </RecordTableField>
                        </InlineField>
                        <InlineField label={panelText('field_homework')}>
                          <Switch ariaLabel={panelText('field_homework')} checked={editing.dose.is_homework} onChange={(checked) => setDose({ is_homework: checked })} />
                        </InlineField>
                        <InlineField label={panelText('field_side')}>
                          <RecordTableField error={errors.side}>
                            <Select aria-label={panelText('field_side')} value={editing.dose.side} onChange={(event) => setDose({ side: event.target.value })}>
                              <option value="">{panelText('side_not_set_row')}</option>
                              {EXERCISE_SIDES.map((side) => <option key={side} value={side}>{panelText(SIDE_KEYS[side])}</option>)}
                            </Select>
                          </RecordTableField>
                        </InlineField>
                        <RecordTableFolded below={FOLD_DURATION} label={panelText('col_duration')} field>{durationField()}</RecordTableFolded>
                        <RecordTableFolded below={FOLD_WEIGHT_NOTES} label={panelText('col_weight')} field>{weightField()}</RecordTableFolded>
                        <RecordTableFolded below={FOLD_WEIGHT_NOTES} label={panelText('col_notes')} field>{notesField()}</RecordTableFolded>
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
                        <RecordTableButton writes tone="danger" busy={remove.isPending} busyLabel={panelText('removing')} onClick={() => remove.mutate(row.id, { onSuccess: () => setRemoving(null) })}>{panelText('remove')}</RecordTableButton>
                        <RecordTableButton tone="ghost" disabled={remove.isPending} onClick={() => setRemoving(null)}>{panelText('cancel')}</RecordTableButton>
                      </RecordTableActions>
                    </RecordTableCell>
                  </RecordTableRow>
                );
              }
              const frequency = frequencyParts(row);
              const weight = row.weight != null ? panelText('weight_kg', { count: row.weight }) : '';
              const duration = row.duration_seconds != null ? panelText('duration_sec', { count: row.duration_seconds }) : '';
              const notes = row.notes?.trim() ? limited(row.notes) : '';

              return (
                <RecordTableRow key={row.id}>
                  <RecordTableCell label={panelText('col_number')} tone="muted" nowrap>{number}</RecordTableCell>
                  <RecordTableCell label={panelText('col_exercise')}>
                    <CellName>{row.name}</CellName>
                    {row.body_area ? <CellMeta>{row.body_area}</CellMeta> : null}
                    <CellBadge><HomeworkBadge homework={row.is_homework} /></CellBadge>
                    {frequency.length > 0 ? <CellSubline>{frequency.join(' · ')}</CellSubline> : null}
                    {weight !== '' || duration !== '' || notes !== '' ? (
                      <RecordTableFoldedLine>
                        {duration !== '' ? <RecordTableFolded below={FOLD_DURATION} label={panelText('col_duration')}>{duration}</RecordTableFolded> : null}
                        {weight !== '' ? <RecordTableFolded below={FOLD_WEIGHT_NOTES} label={panelText('col_weight')}>{weight}</RecordTableFolded> : null}
                        {notes !== '' ? <RecordTableFolded below={FOLD_WEIGHT_NOTES} label={panelText('col_notes')}>{notes}</RecordTableFolded> : null}
                      </RecordTableFoldedLine>
                    ) : null}
                  </RecordTableCell>
                  <RecordTableCell label={panelText('col_sets')}>{row.sets ?? ''}</RecordTableCell>
                  <RecordTableCell label={panelText('col_reps')}>{row.reps ?? ''}</RecordTableCell>
                  <RecordTableCell label={panelText('col_weight')} hideBelow={FOLD_WEIGHT_NOTES} hideEmptyOnPhone>{weight}</RecordTableCell>
                  <RecordTableCell label={panelText('col_duration')} hideBelow={FOLD_DURATION} hideEmptyOnPhone>{duration}</RecordTableCell>
                  <RecordTableCell label={panelText('col_notes')} hideBelow={FOLD_WEIGHT_NOTES} hideEmptyOnPhone>{notes}</RecordTableCell>
                  <RecordTableCell label={panelText('col_actions')}>
                    <RowActions
                      variant="outlined"
                      label={row.name}
                      nameSeparator=" "
                      primary={{ label: panelText('view'), icon: <Icon icon={EyeIcon} />, tone: 'view', title: panelText('view'), onSelect: () => setViewing(row) }}
                      secondary={closed ? undefined : { writes: true, label: panelText('edit'), icon: <Icon icon={PencilIcon} />, tone: 'view', title: panelText('edit'), onSelect: () => startEdit(row) }}
                      more={closed ? [] : [{ writes: true, label: panelText('remove'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', title: panelText('remove'), onSelect: () => { setEditing(null); setRemoving(row.id); } }]}
                    />
                  </RecordTableCell>
                </RecordTableRow>
              );
            })}
          </RecordTable>
          {paged ? (
            <ExercisesFooter>
              <Pagination variant="numbered" page={current} lastPage={lastPage} total={total} perPage={perPage} onPage={setPage} label={panelText('exercises_label')} />
              <RowsPerPage>
                <Label htmlFor="session-rows-per-page">{panelText('rows')}</Label>
                <Select id="session-rows-per-page" value={String(perPage)} onChange={(event) => { setPerPage(Number(event.target.value)); setPage(1); }}>
                  {PER_PAGE.map((option) => <option key={option} value={option}>{option}</option>)}
                </Select>
              </RowsPerPage>
            </ExercisesFooter>
          ) : null}
        </>
      ) : (
        <CaseEmptyLine>{panelText('empty_exercises')}</CaseEmptyLine>
      )}

      {!closed ? <AddExerciseModal patientId={patientId} caseId={caseId} sessionId={session.id} open={addOpen} onClose={() => setAddOpen(false)} onCreate={() => { setAddOpen(false); create.open(); }} /> : null}
      {create.modal}
      <ExerciseDetailsModal row={viewing} onClose={() => setViewing(null)} />
      <ConfirmModal
        title={panelText('program_title')}
        dialogId="program-confirm"
        open={programConfirm !== null}
        locked={programExport.isPending}
        busy={programExport.isPending}
        onClose={() => setProgramConfirm(null)}
        onConfirm={() => {
          if (programConfirm !== null) {
            exportProgram(programConfirm, () => setProgramConfirm(null));
          }
        }}
        confirmLabel={panelText('download_anyway')}
        busyLabel={panelText('preparing')}
      >
        <Text>{panelChoice('program_body', programConfirm === null ? 0 : withoutDose(programConfirm))}</Text>
      </ConfirmModal>
    </SessionSection>
  );
}
