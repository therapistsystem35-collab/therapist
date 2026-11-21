import { Fragment, type ReactNode } from 'react';
import { Icon, FlagIcon, ListChecksIcon, ShieldAlertIcon, TargetIcon, type IconComponent } from '@/components/common/icons';
import { CaseClamp } from './CaseLongText';
import { CASE_FIELD_LABEL, CASE_READING_TEXT } from './caseReading';
import {
  hoistAlerts,
  isAlertBlock,
  normaliseLabel,
  parseNotes,
  type AlertNoteBlock,
  type LabelledNoteBlock,
  type NoteBlock,
  type NoteBlockTitles,
  type NoteLabelSets,
  type NoteLine,
} from './caseText';

/*
 * The notes text with its labelled blocks drawn. Precautions and red flags are a tinted box with a 3px start border, an
 * icon and a title (`CaseAlertBlock`, never clamped); goals and the plan are plain labelled blocks (icon and label on one
 * line, the body below, no tint); any other "Short label:" is semibold. Goals are never clamped; the rest clamps per
 * block. Blocks given as text come back alerts first; blocks given as `blocks` render as handed over. The stored text is
 * only displayed differently.
 */

const ALERT_TONE: Record<AlertNoteBlock['kind'], { box: string; title: string; icon: IconComponent }> = {
  precautions: { box: 'border-s-warning bg-soft-warning', title: 'text-warning-soft-foreground', icon: ShieldAlertIcon },
  red_flags: { box: 'border-s-physio-danger bg-soft-danger', title: 'text-soft-danger-foreground', icon: FlagIcon },
};
const LABEL_ICON = { goals: TargetIcon, plan: ListChecksIcon } as const;

/** The alert's title: precautions aliases show the label as typed ("Contraindications"); the rest use the title key. */
function alertTitle(block: AlertNoteBlock, titles: NoteBlockTitles): string {
  return block.kind === 'precautions' && normaliseLabel(block.label) !== normaliseLabel(titles.precautions) ? block.label : titles[block.kind];
}

function Lines({ lines }: { lines: NoteLine[] }) {
  return (
    <p dir="auto" className="m-0 whitespace-pre-wrap [overflow-wrap:anywhere]">
      {lines.map((line, index) => (
        <Fragment key={index}>
          {index > 0 ? '\n' : null}
          {line.head ? <strong className="font-semibold">{line.head}</strong> : null}
          {line.text}
        </Fragment>
      ))}
    </p>
  );
}

/** A tinted precautions or red flags block; `action` sits at the end of the title row. */
export function CaseAlertBlock({ block, titles, action }: { block: AlertNoteBlock; titles: NoteBlockTitles; action?: ReactNode }) {
  const tone = ALERT_TONE[block.kind];

  return (
    <div data-note-block={block.kind} data-note-alert="" className={`min-w-0 rounded-lg border-s-[3px] p-4 text-foreground ${CASE_READING_TEXT} ${tone.box}`}>
      <div className="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <p data-note-title="" className={`m-0 flex min-w-0 items-center gap-2 font-semibold ${tone.title}`}>
          <Icon icon={tone.icon} />
          {alertTitle(block, titles)}
        </p>
        {action}
      </div>
      <div className="mt-1 max-w-[70ch]">
        <Lines lines={block.lines} />
      </div>
    </div>
  );
}

type NotePiece = { type: 'run'; blocks: Extract<NoteBlock, { type: 'paragraph' }>[] } | { type: 'block'; block: LabelledNoteBlock };

/** Consecutive paragraph blocks become one run (12px apart); every labelled block stands alone. */
function toPieces(blocks: NoteBlock[]): NotePiece[] {
  const pieces: NotePiece[] = [];
  for (const block of blocks) {
    const last = pieces[pieces.length - 1];
    if (block.type !== 'paragraph') {
      pieces.push({ type: 'block', block });
    } else if (last?.type === 'run') {
      last.blocks.push(block);
    } else {
      pieces.push({ type: 'run', blocks: [block] });
    }
  }

  return pieces;
}

const linesText = (blocks: NoteBlock[]): string => blocks.map((block) => block.lines.map((line) => `${line.head ?? ''}${line.text}`).join('\n')).join('\n');

type CaseNoteTextProps = { titles: NoteBlockTitles; clamp?: boolean } & (
  | { text: string; labels: NoteLabelSets; blocks?: never }
  | { blocks: NoteBlock[]; text?: never; labels?: never }
);

export function CaseNoteText(props: CaseNoteTextProps) {
  const { titles, clamp = true } = props;
  const blocks = props.blocks ?? ((parsed) => [...parsed.alerts, ...parsed.rest])(hoistAlerts(parseNotes(props.text, props.labels)));
  const maybeClamp = (watch: string, node: ReactNode): ReactNode => (clamp ? <CaseClamp watch={watch}>{node}</CaseClamp> : node);

  return (
    <div className={`flex min-w-0 max-w-[70ch] flex-col gap-5 text-foreground ${CASE_READING_TEXT}`}>
      {toPieces(blocks).map((piece, index) => {
        if (piece.type === 'run') {
          const run = (
            <div className="flex flex-col gap-3">
              {piece.blocks.map((block, i) => (
                <Lines key={i} lines={block.lines} />
              ))}
            </div>
          );

          return <Fragment key={index}>{maybeClamp(linesText(piece.blocks), run)}</Fragment>;
        }
        const { block } = piece;
        if (isAlertBlock(block)) {
          return <CaseAlertBlock key={index} block={block} titles={titles} />;
        }
        const kind = block.kind === 'goals' ? 'goals' : 'plan';
        const body = <Lines lines={block.lines} />;

        return (
          <div key={index} data-note-block={block.kind} className="flex min-w-0 flex-col gap-1.5">
            <p data-note-title="" className={`m-0 flex min-w-0 items-center gap-1.5 ${CASE_FIELD_LABEL}`}>
              <Icon icon={LABEL_ICON[kind]} />
              <span className="min-w-0">{kind === 'plan' ? block.label : titles.goals}</span>
            </p>
            {kind === 'goals' ? body : maybeClamp(linesText([block]), body)}
          </div>
        );
      })}
    </div>
  );
}
