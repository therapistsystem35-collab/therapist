import { useId, useRef, useState, type ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { CASE_LEAD_TEXT, CASE_READING_TEXT } from './caseReading';
import { splitParagraphs } from './caseText';
import { useClampExcess } from './useClampExcess';

/*
 * Long clinical text: a clamp at eight lines (8 x 1.6em) with a fade and "Show more" / "Show less", and the plain-paragraph
 * text built on it. The clamp applies only when at least three lines would be hidden; shorter text shows whole, no toggle.
 * A `lead` text (Diagnosis, the referring doctor's diagnosis) is never clamped.
 */

/** A quiet text action (Show more, View, Hide): brand ink, a 44px target. */
export function CaseTextButton({
  expanded,
  controls,
  label,
  onClick,
  children,
}: {
  expanded?: boolean;
  controls?: string;
  label?: string;
  onClick: () => void;
  children: ReactNode;
}) {
  return (
    <button
      type="button"
      aria-expanded={expanded}
      aria-controls={controls}
      aria-label={label}
      onClick={onClick}
      className="inline-flex min-h-11 min-w-11 cursor-pointer items-center border-0 bg-transparent p-0 text-[13px] font-semibold text-primary-ink hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
    >
      {children}
    </button>
  );
}

/**
 * Clamps its children to eight lines (the wrapper carries the 15px / 1.6 reading type, so em and the measured line height
 * are the text's own). The fade and the toggle appear only when at least three lines would be hidden. `watch` re-measures on change.
 */
export function CaseClamp({ watch, children }: { watch: string; children: ReactNode }) {
  const { t } = useT();
  const ref = useRef<HTMLDivElement>(null);
  const [open, setOpen] = useState(false);
  const id = useId();
  const clamped = useClampExcess(ref, watch);
  const collapsed = clamped && !open;
  // 12.8em = 8 lines x 1.6em.
  const cut = collapsed ? ' max-h-[12.8em] overflow-hidden [mask-image:linear-gradient(to_bottom,black_calc(100%-3em),transparent)]' : '';

  return (
    <div className="flex min-w-0 flex-col items-start gap-1">
      <div ref={ref} id={id} data-case-clamp="" {...(collapsed ? { 'data-clamped': '' } : {})} className={`w-full min-w-0 ${CASE_READING_TEXT}${cut}`}>
        {children}
      </div>
      {clamped ? (
        <CaseTextButton expanded={open} controls={id} onClick={() => setOpen((value) => !value)}>
          {open ? t('kit.show_less') : t('kit.show_more')}
        </CaseTextButton>
      ) : null}
    </div>
  );
}

/** Plain text as paragraphs (a blank line is the 12px paragraph gap, single line breaks stay), clamped at eight lines; `lead` is 16px and never clamped. */
export function CaseLongText({ text, lead = false }: { text: string; lead?: boolean }) {
  const paragraphs = (
    <div className="flex flex-col gap-3">
      {splitParagraphs(text).map((paragraph, index) => (
        <p key={index} dir="auto" className="m-0 whitespace-pre-wrap [overflow-wrap:anywhere]">
          {paragraph}
        </p>
      ))}
    </div>
  );

  if (lead) {
    return (
      <div data-case-lead="" className={`min-w-0 ${CASE_LEAD_TEXT}`}>
        {paragraphs}
      </div>
    );
  }

  return <CaseClamp watch={text}>{paragraphs}</CaseClamp>;
}
