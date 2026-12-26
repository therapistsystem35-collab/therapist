import type { ReactNode } from 'react';

export function Eyebrow({ children, tone = 'blue' }: { children: ReactNode; tone?: 'blue' | 'ink' }) {
  return tone === 'ink' ? (
    <p className="mb-5 text-small font-semibold uppercase leading-normal tracking-[0.08em] text-foreground">{children}</p>
  ) : (
    <p className="mb-4 text-label font-extrabold uppercase leading-[1.3] tracking-[0.17em] text-primary">{children}</p>
  );
}

/** Centered section heading: eyebrow, h2, optional lead (`.tl-about-section-heading`). */
export function SectionHeading({ id, eyebrow, heading, lead }: { id: string; eyebrow: ReactNode; heading: ReactNode; lead?: ReactNode }) {
  return (
    <div className="mx-auto mb-[clamp(1.5rem,3vw,2rem)] max-w-200 text-center">
      <Eyebrow>{eyebrow}</Eyebrow>
      <h2 id={id} className="mx-auto max-w-197.5 text-balance text-[clamp(1.625rem,3.5vw,2.25rem)] font-semibold leading-[1.2] tracking-tight text-primary">
        {heading}
      </h2>
      {lead ? <p className="mx-auto mt-5 max-w-160 text-pretty text-body-lg leading-[1.7] text-muted-foreground">{lead}</p> : null}
    </div>
  );
}

export interface FaqEntry {
  question: string;
  answer: string;
}

/** `.tl-faq`: native disclosure rows with a plus/minus marker. */
export function Faq({ items }: { items: FaqEntry[] }) {
  return (
    <div className="mx-auto mt-6 flex max-w-205 flex-col gap-3.5">
      {items.map((item) => (
        <details key={item.question} className="group overflow-hidden rounded-[18px] border border-foreground/10 bg-background shadow-elevated-soft">
          <summary className="flex cursor-pointer list-none items-center justify-between gap-4 px-6 py-5 text-[1.02rem] font-bold text-foreground [&::-webkit-details-marker]:hidden">
            <span>{item.question}</span>
            <span
              aria-hidden="true"
              className="relative size-4.5 shrink-0 before:absolute before:inset-x-0 before:top-1/2 before:h-0.5 before:-translate-y-1/2 before:rounded-full before:bg-primary before:content-[''] after:absolute after:inset-x-0 after:top-1/2 after:h-0.5 after:-translate-y-1/2 after:rotate-90 after:rounded-full after:bg-primary after:transition-transform after:duration-200 after:content-[''] group-open:after:rotate-0"
            />
          </summary>
          <div className="px-6 pb-5">
            <p className="m-0 leading-[1.7] text-muted-foreground">{item.answer}</p>
          </div>
        </details>
      ))}
    </div>
  );
}
