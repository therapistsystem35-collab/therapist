import type { ReactNode } from 'react';

/** The `.tl-btn` link variants of the marketing pages (public/css/site/home.css). */
export type CtaVariant = 'primary' | 'secondary' | 'hero-primary' | 'hero-outline' | 'green' | 'ghost-light' | 'outline';

const CTA_BASE =
  'inline-flex min-h-[50px] min-w-[154px] items-center justify-center rounded-xl border px-[22px] text-[0.95rem] font-bold leading-none no-underline transition duration-200 hover:-translate-y-px active:translate-y-0 max-[480px]:w-full max-[480px]:min-w-0 motion-reduce:transition-none';

const CTA_VARIANTS: Record<CtaVariant, string> = {
  primary: 'border-transparent bg-primary text-site-on-solid shadow-lg shadow-primary/30 hover:bg-primary/90 hover:shadow-primary/35 active:shadow-primary/20',
  secondary: 'border-site-accent bg-site-accent text-site-on-solid shadow-lg shadow-site-accent/25 hover:bg-site-accent/90 active:shadow-site-accent/20',
  'hero-primary': 'border-site-accent-bright bg-site-accent-bright text-site-navy shadow-lg shadow-site-navy/30 hover:bg-site-accent-bright/90',
  'hero-outline': 'border-[1.5px] border-primary/40 bg-transparent text-primary shadow-none hover:border-primary hover:bg-primary/8',
  green: 'border-site-accent bg-site-accent text-site-on-solid shadow-lg shadow-site-accent/30 hover:brightness-90',
  'ghost-light': 'border-[1.5px] border-site-accent/40 bg-background/70 text-foreground shadow-sm hover:border-site-accent hover:bg-background',
  outline: 'border-primary/40 bg-transparent text-primary shadow-none hover:border-primary hover:bg-primary/8',
};

export function CtaLink({ href, variant = 'primary', label, arrow = false, children }: { href: string; variant?: CtaVariant; label?: string; arrow?: boolean; children: ReactNode }) {
  return (
    <a href={href} aria-label={label} className={`group ${CTA_BASE} ${CTA_VARIANTS[variant]}`}>
      {children}
      {arrow ? <span aria-hidden="true" className="ms-1.5 inline-block transition-transform duration-300 group-hover:translate-x-[3px]">{'\u2192'}</span> : null}
    </a>
  );
}

/** A row of CTAs: wraps, one column under 480px. */
export function CtaRow({ children, align = 'start', spaced = true }: { children: ReactNode; align?: 'start' | 'end'; spaced?: boolean }) {
  return (
    <div className={`flex flex-wrap gap-3 max-[480px]:grid max-[480px]:grid-cols-1 ${spaced ? 'mt-[30px]' : ''} ${align === 'end' ? 'justify-end max-[1080px]:justify-start' : ''}`}>
      {children}
    </div>
  );
}

export function Eyebrow({ children, tone = 'blue' }: { children: ReactNode; tone?: 'blue' | 'ink' }) {
  return tone === 'ink' ? (
    <p className="mb-5 text-[0.8125rem] font-semibold uppercase leading-normal tracking-[0.08em] text-foreground">{children}</p>
  ) : (
    <p className="mb-4 text-label font-extrabold uppercase leading-[1.3] tracking-[0.17em] text-primary">{children}</p>
  );
}

/** Centered section heading: eyebrow, h2, optional lead (`.tl-about-section-heading`). */
export function SectionHeading({ id, eyebrow, heading, lead }: { id: string; eyebrow: ReactNode; heading: ReactNode; lead?: ReactNode }) {
  return (
    <div className="mx-auto mb-[clamp(1.5rem,3vw,2rem)] max-w-[800px] text-center">
      <Eyebrow>{eyebrow}</Eyebrow>
      <h2 id={id} className="mx-auto max-w-[790px] text-balance text-[clamp(1.625rem,3.5vw,2.25rem)] font-semibold leading-[1.2] tracking-[-0.025em] text-primary">
        {heading}
      </h2>
      {lead ? <p className="mx-auto mt-5 max-w-[640px] text-pretty text-[1.0625rem] leading-[1.7] text-muted-foreground">{lead}</p> : null}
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
    <div className="mx-auto mt-6 flex max-w-[820px] flex-col gap-3.5">
      {items.map((item) => (
        <details key={item.question} className="group overflow-hidden rounded-[18px] border border-foreground/10 bg-background shadow-elevated-soft">
          <summary className="flex cursor-pointer list-none items-center justify-between gap-4 px-6 py-5 text-[1.02rem] font-bold text-foreground [&::-webkit-details-marker]:hidden">
            <span>{item.question}</span>
            <span
              aria-hidden="true"
              className="relative size-[18px] shrink-0 before:absolute before:inset-x-0 before:top-1/2 before:h-0.5 before:-translate-y-1/2 before:rounded-full before:bg-primary before:content-[''] after:absolute after:inset-x-0 after:top-1/2 after:h-0.5 after:-translate-y-1/2 after:rotate-90 after:rounded-full after:bg-primary after:transition-transform after:duration-200 after:content-[''] group-open:after:rotate-0"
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
