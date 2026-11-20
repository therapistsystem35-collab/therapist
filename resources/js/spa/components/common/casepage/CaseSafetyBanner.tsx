import type { ReactNode } from 'react';
import { CaseAlertBlock } from './CaseNoteText';
import { isAlertBlock, type NoteBlock, type NoteBlockTitles } from './caseText';

/*
 * The Overview's safety banner: the precautions, contraindications and red flags blocks of the notes, full width, with
 * the block tints. Never clamped, never collapsible, 16px inner padding at every width. `action` (the quiet Edit button)
 * sits at the end of the first block's title row. Renders nothing when the notes hold no such block.
 */
export function CaseSafetyBanner({ blocks, titles, label, action }: { blocks: NoteBlock[]; titles: NoteBlockTitles; label: string; action?: ReactNode }) {
  const alerts = blocks.filter(isAlertBlock);
  if (alerts.length === 0) {
    return null;
  }

  return (
    <section aria-label={label} data-slot="case-safety-banner" className="flex min-w-0 flex-col gap-3">
      {alerts.map((block, index) => (
        <CaseAlertBlock key={index} block={block} titles={titles} action={index === 0 ? action : undefined} />
      ))}
    </section>
  );
}
