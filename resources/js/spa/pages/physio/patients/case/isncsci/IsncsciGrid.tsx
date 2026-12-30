import type { KeyboardEvent } from 'react';
import { IsncsciNoCell, IsncsciScoreCell, IsncsciScoreRow, IsncsciScoreTable } from '@/components/common/casepage/IsncsciParts';
import { t } from '@/lib/i18n/t';
import { MOTOR_LEVELS, MOTOR_MUSCLES, SENSORY_LEVELS, levelLabel, splitMarker, type Kind, type MotorLevel, type Scores, type Side } from './isncsciModel';

const text = (key: string, replace?: Record<string, string | number>): string => t(`physio.case_isncsci.${key}`, replace);

export const cellKey = (side: Side, kind: Kind, level: string): string => `${side}|${kind}|${level}`;

const KIND_SHORT: Record<Kind, string> = { motor: 'motor_short', light_touch: 'lt_short', pin_prick: 'pp_short' };
const COLUMNS: Kind[] = ['motor', 'light_touch', 'pin_prick'];

export const sideLabel = (side: Side): string => text(side === 'right' ? 'patient_right' : 'patient_left');
export const kindLabel = (kind: Kind): string => text(kind);

export function cellDescription(side: Side, kind: Kind, level: string, value: string): string {
  return text('cell_label', { side: sideLabel(side), kind: kindLabel(kind), level: levelLabel(level), value: value === '' ? text('not_entered') : value });
}

/**
 * One side's score grid: a row per sensory level (C2 to S4-5), with a motor cell on the ten key muscle rows. Focus
 * picks a cell; the editor reads the keys typed on it.
 */
export function IsncsciGrid({
  side,
  scores,
  active,
  readOnly,
  onFocusCell,
  onCellKey,
}: {
  side: Side;
  scores: Scores;
  active: string | null;
  readOnly: boolean;
  onFocusCell: (side: Side, kind: Kind, level: string) => void;
  onCellKey: (event: KeyboardEvent<HTMLButtonElement>, side: Side, kind: Kind, level: string) => void;
}) {
  const cell = (kind: Kind, level: string) => {
    const value = scores[side][kind][level] ?? '';
    const key = cellKey(side, kind, level);
    return (
      <IsncsciScoreCell
        cellId={key}
        value={value}
        label={cellDescription(side, kind, level, value)}
        active={active === key}
        marked={splitMarker(value).marker !== ''}
        readOnly={readOnly}
        onFocus={() => onFocusCell(side, kind, level)}
        onKeyDown={(event) => onCellKey(event, side, kind, level)}
      />
    );
  };

  return (
    <IsncsciScoreTable title={sideLabel(side)} columns={COLUMNS.map((kind) => ({ key: kind, short: text(KIND_SHORT[kind]), long: kindLabel(kind) }))}>
      {SENSORY_LEVELS.map((level) => {
        const motor = (MOTOR_LEVELS as readonly string[]).includes(level);
        return (
          <IsncsciScoreRow key={level} level={levelLabel(level)} muscle={motor ? text(MOTOR_MUSCLES[level as MotorLevel]) : undefined}>
            {motor ? cell('motor', level) : <IsncsciNoCell />}
            {cell('light_touch', level)}
            {cell('pin_prick', level)}
          </IsncsciScoreRow>
        );
      })}
    </IsncsciScoreTable>
  );
}
