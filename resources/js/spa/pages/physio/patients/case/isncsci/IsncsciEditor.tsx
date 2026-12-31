import { useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { IsncsciBoard, IsncsciKey, IsncsciKeypad, IsncsciKeypadControl, IsncsciKeypadDivider, IsncsciKeypadTitle } from '@/components/common/casepage/IsncsciParts';
import { Field } from '@/components/common/Field';
import { ArrowLeftIcon, Icon } from '@/components/common/icons';
import { SegmentedChoice } from '@/components/common/SegmentedChoice';
import { Select } from '@/components/common/Select';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { formatServerDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { t } from '@/lib/i18n/t';
import { useSaveIsncsciExam, type CaseIsncsci, type IsncsciExamPayload, type IsncsciExamRecord } from '../../../../../lib/api/physio/caseIsncsci';
import { useCaseUnsaved } from '../caseUnsaved';
import { today } from '../caseForms';
import { IsncsciBodyMap } from './IsncsciBodyMap';
import { IsncsciGrid, cellKey, kindLabel } from './IsncsciGrid';
import { IsncsciCalculationView } from './IsncsciResults';
import {
  BINARY,
  ISNCSCI_VERSION,
  MOTOR_LEVELS,
  calculate,
  canMark,
  fillDown,
  formFromExam,
  formSignature,
  gradesOf,
  levelLabel,
  levelsOf,
  newForm,
  setScore,
  splitMarker,
  withBase,
  withMarker,
  type Binary,
  type ExamForm,
  type Kind,
  type Marker,
  type MotorLevel,
  type Side,
} from './isncsciModel';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_isncsci.${key}`, replace);

/** The cells in physical order, left to right on a wide screen: the patient's right grid, then the left one. */
const COLUMNS: [Side, Kind][] = [
  ['right', 'motor'], ['right', 'light_touch'], ['right', 'pin_prick'],
  ['left', 'motor'], ['left', 'light_touch'], ['left', 'pin_prick'],
];

type Cell = { side: Side; kind: Kind; level: string };

const MARKERS: { value: Marker; key: string }[] = [
  { value: '', key: 'marker_none' },
  { value: '*', key: 'marker_not_normal' },
  { value: '**', key: 'marker_normal' },
];

/**
 * Records or edits one ISNCSCI exam. Scores go in by typing on a cell (0-5, N for NT, * for a marker, Backspace to
 * clear; arrows and Tab move, a typed score steps down) or with the floating keypad under the board. Nothing is
 * prefilled. The exam date and examiner are the server's (set when the exam is created) and only shown here.
 * The classification is recalculated on every change, and only shown once every score is entered.
 */
export function IsncsciEditor({
  patientId,
  caseId,
  exam,
  examinerName,
  readOnly,
  onSaved,
  onBack,
}: {
  patientId: string;
  caseId: string;
  exam: IsncsciExamRecord | null;
  examinerName: string;
  readOnly: boolean;
  onSaved: (list: CaseIsncsci) => void;
  onBack: () => void;
}) {
  const { locale } = useLocale();
  const initial = useMemo(() => (exam === null ? newForm() : formFromExam(exam)), [exam]);
  const [form, setForm] = useState<ExamForm>(initial);
  const [active, setActive] = useState<Cell | null>(null);
  const board = useRef<HTMLDivElement>(null);
  const save = useSaveIsncsciExam(patientId, caseId);
  const errors = save.fieldErrors;

  const initialSignature = useMemo(() => formSignature(initial), [initial]);
  const dirty = !readOnly && formSignature(form) !== initialSignature;
  useCaseUnsaved('isncsci-exam', dirty);

  const calculation = useMemo(() => calculate(form), [form]);
  const value = (cell: Cell | null): string => (cell === null ? '' : form.scores[cell.side][cell.kind][cell.level] ?? '');

  const focusCell = (cell: Cell) => {
    const button = board.current?.querySelector<HTMLButtonElement>(`[data-cell="${cellKey(cell.side, cell.kind, cell.level)}"]`);
    button?.focus();
    button?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  };

  const below = (cell: Cell): Cell | null => {
    const levels = levelsOf(cell.kind);
    const next = levels[levels.indexOf(cell.level) + 1];
    return next === undefined ? null : { ...cell, level: next };
  };

  const move = (cell: Cell, rows: number, columns: number) => {
    if (rows !== 0) {
      const levels = levelsOf(cell.kind);
      const next = levels[levels.indexOf(cell.level) + rows];
      if (next !== undefined) focusCell({ ...cell, level: next });
      return;
    }
    let index = COLUMNS.findIndex(([side, kind]) => side === cell.side && kind === cell.kind) + columns;
    while (index >= 0 && index < COLUMNS.length) {
      const [side, kind] = COLUMNS[index] as [Side, Kind];
      if (levelsOf(kind).includes(cell.level)) {
        focusCell({ side, kind, level: cell.level });
        return;
      }
      index += columns;
    }
  };

  const put = (cell: Cell, next: string) => setForm((current) => ({ ...current, scores: setScore(current.scores, cell.side, cell.kind, cell.level, next) }));

  /** Enters a score (keeping a marker that still fits), then steps down the column. */
  const enter = (cell: Cell, base: string) => {
    put(cell, withBase(cell.kind, value(cell), base));
    const next = below(cell);
    if (next) focusCell(next);
  };

  const cycleMarker = (cell: Cell) => {
    const current = value(cell);
    if (!canMark(cell.kind, current)) return;
    const order: Marker[] = ['', '*', '**'];
    const next = order[(order.indexOf(splitMarker(current).marker) + 1) % order.length] ?? '';
    put(cell, withMarker(cell.kind, current, next));
  };

  const onCellKey = (event: KeyboardEvent<HTMLButtonElement>, side: Side, kind: Kind, level: string) => {
    const cell = { side, kind, level };
    const arrows: Record<string, [number, number]> = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };
    const step = arrows[event.key];
    if (step) {
      event.preventDefault();
      move(cell, step[0], step[1]);
      return;
    }
    if (readOnly || event.ctrlKey || event.metaKey || event.altKey) return;
    if (gradesOf(kind).includes(event.key)) {
      event.preventDefault();
      enter(cell, event.key);
    } else if (event.key === 'n' || event.key === 'N') {
      event.preventDefault();
      enter(cell, 'NT');
    } else if (event.key === '*') {
      event.preventDefault();
      cycleMarker(cell);
    } else if (event.key === 'Backspace' || event.key === 'Delete') {
      event.preventDefault();
      put(cell, '');
    }
  };

  const pickFromMap = (side: Side, level: string) => focusCell({ side, kind: 'light_touch', level });

  const payload = (status: 'draft' | 'completed'): IsncsciExamPayload => ({
    status,
    comments: form.comments,
    scores: form.scores,
    voluntary_anal_contraction: form.voluntaryAnalContraction || null,
    deep_anal_pressure: form.deepAnalPressure || null,
    right_lowest_non_key_muscle: form.rightLowestNonKeyMuscle || null,
    left_lowest_non_key_muscle: form.leftLowestNonKeyMuscle || null,
    results: status === 'completed' && calculation.state === 'done' ? calculation.results : null,
    calculator_version: status === 'completed' ? ISNCSCI_VERSION : null,
  });

  const submit = (status: 'draft' | 'completed') => {
    save.mutate(
      { id: exam?.id ?? null, payload: payload(status) },
      { onSuccess: onSaved },
    );
  };

  const binary = (key: 'voluntaryAnalContraction' | 'deepAnalPressure', label: string) => (
    <Field id={`isncsci-${key}`} label={label} error={errors[key === 'voluntaryAnalContraction' ? 'voluntary_anal_contraction' : 'deep_anal_pressure']}>
      <SegmentedChoice
        label={label}
        value={form[key] === '' ? null : form[key]}
        allowDeselect={!readOnly}
        onChange={(next) => {
          if (readOnly) return;
          setForm((current) => ({ ...current, [key]: (next ?? '') as '' | Binary }));
        }}
        options={BINARY.map((option) => ({ value: option, label: text(option === 'NT' ? 'nt' : option.toLowerCase()) }))}
      />
    </Field>
  );

  const lowest = (key: 'rightLowestNonKeyMuscle' | 'leftLowestNonKeyMuscle', label: string) => (
    <Field id={`isncsci-${key}`} label={label}>
      <Select
        disabled={readOnly}
        value={form[key]}
        onChange={(event) => setForm((current) => ({ ...current, [key]: event.target.value as '' | MotorLevel }))}
      >
        <option value="">{text('none')}</option>
        {MOTOR_LEVELS.map((level) => <option key={level} value={level}>{level}</option>)}
      </Select>
    </Field>
  );

  const activeValue = value(active);

  const activeKey = active ? cellKey(active.side, active.kind, active.level) : null;
  const grid = (side: Side) => (
    <IsncsciGrid side={side} scores={form.scores} active={activeKey} readOnly={readOnly} onFocusCell={(cellSide, kind, level) => setActive({ side: cellSide, kind, level })} onCellKey={onCellKey} />
  );

  const keypad = readOnly ? null : (
    <IsncsciKeypad label={text('keypad_label')}>
      {active === null ? (
        <Text as="span" size="sm" tone="muted">{text('no_cell')}</Text>
      ) : (
        <>
          <IsncsciKeypadTitle>
            {text('bar_cell', { side: text(active.side), kind: kindLabel(active.kind), level: levelLabel(active.level) })}
          </IsncsciKeypadTitle>
          <IsncsciKeypadDivider />
          {[...gradesOf(active.kind), 'NT'].map((grade) => (
            <IsncsciKey key={grade} pressed={splitMarker(activeValue).base === grade} onClick={() => enter(active, grade)}>
              {grade}
            </IsncsciKey>
          ))}
          <IsncsciKeypadDivider />
          <Button variant="ghost" size="md" touch onClick={() => { put(active, ''); focusCell(active); }}>{text('clear')}</Button>
          <Button variant="tinted" size="md" touch title={text('fill_down_hint')} disabled={activeValue === ''} onClick={() => { setForm((current) => ({ ...current, scores: fillDown(current.scores, active.side, active.kind, active.level) })); focusCell(active); }}>
            {text('fill_down')}
          </Button>
          <IsncsciKeypadControl>
            <Select
              aria-label={text('marker')}
              title={text('marker')}
              disabled={!canMark(active.kind, activeValue)}
              value={splitMarker(activeValue).marker}
              onChange={(event) => put(active, withMarker(active.kind, activeValue, event.target.value as Marker))}
            >
              {MARKERS.map((option) => <option key={option.key} value={option.value}>{text(option.key)}</option>)}
            </Select>
          </IsncsciKeypadControl>
        </>
      )}
    </IsncsciKeypad>
  );

  const examDate = formatServerDay(exam?.exam_date ?? today(), locale);

  return (
    <div className="grid gap-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Button variant="ghost" size="sm" icon={<Icon icon={ArrowLeftIcon} />} onClick={onBack}>{text('back_to_exams')}</Button>
        {readOnly ? <Text size="sm" tone="muted">{text('read_only')}</Text> : null}
      </div>

      <Card
        spacing="relaxed"
        divided={false}
        title={exam === null ? text('new_exam_title') : text('exam_of', { date: examDate })}
        subtitle={text('exam_meta', { date: examDate, examiner: exam?.examiner_name ?? examinerName })}
      >
        <div className="grid gap-4">
          {readOnly ? null : <Text size="caption" tone="muted">{text('keyboard_hint')}</Text>}
          {errors.scores ? <Text size="sm" tone="danger" role="alert">{errors.scores}</Text> : null}
          {/* Anatomical order whatever the reading direction: the patient's right on the viewer's left. */}
          <IsncsciBoard
            boardRef={board}
            start={grid('right')}
            middle={<IsncsciBodyMap scores={form.scores} onPick={pickFromMap} />}
            end={grid('left')}
            bar={keypad}
          />
        </div>
      </Card>

      <Card spacing="relaxed" divided={false} title={text('anal_function')}>
        <div className="grid gap-4">
          <div className="grid gap-4 md:grid-cols-2">
            {binary('voluntaryAnalContraction', text('vac'))}
            {binary('deepAnalPressure', text('dap'))}
          </div>
          <Text size="sm" weight="semibold">{text('lowest_non_key')}</Text>
          <div className="grid gap-4 md:grid-cols-2">
            {lowest('rightLowestNonKeyMuscle', text('patient_right'))}
            {lowest('leftLowestNonKeyMuscle', text('patient_left'))}
          </div>
        </div>
      </Card>

      <Card spacing="relaxed" divided={false} title={text('results')}>
        <div className="grid gap-2">
          <IsncsciCalculationView calculation={calculation} />
          <Text size="caption" tone="muted">{text('aid')}</Text>
          {exam?.calculator_version ? <Text size="caption" tone="muted">{text('calculated_with', { version: exam.calculator_version })}</Text> : null}
        </div>
      </Card>

      <Card spacing="relaxed" divided={false}>
        <div className="grid gap-4">
          <Field id="isncsci-comments" label={text('comments')} error={errors.comments}>
            <Textarea rows={3} maxLength={5000} readOnly={readOnly} value={form.comments} onChange={(event) => setForm((current) => ({ ...current, comments: event.target.value }))} />
          </Field>
          {readOnly ? null : (
            <div className="flex flex-wrap items-center justify-end gap-2">
              {errors.status ? <Text size="sm" tone="danger" role="alert">{errors.status}</Text> : null}
              {calculation.state === 'done' ? null : <Text size="sm" tone="muted">{text('complete_hint')}</Text>}
              <Button writes variant="outlined" busy={save.isPending && save.variables?.payload.status === 'draft'} busyLabel={text('saving')} disabled={save.isPending} onClick={() => submit('draft')}>
                {text('save_draft')}
              </Button>
              <Button writes variant="primary" busy={save.isPending && save.variables?.payload.status === 'completed'} busyLabel={text('saving')} disabled={save.isPending || calculation.state !== 'done'} onClick={() => submit('completed')}>
                {text('complete_exam')}
              </Button>
            </div>
          )}
        </div>
      </Card>
    </div>
  );
}
