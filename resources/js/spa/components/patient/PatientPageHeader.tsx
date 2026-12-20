import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/** Production x-ui.admin-page-header with the patient sizes: a 28px title (24px on phones) over a muted subtitle. */
const titleClass = 'm-0 text-[28px] font-bold tracking-[-0.03em] leading-[1.3] text-pt-text wrap-anywhere upto-767:text-[1.5rem]';

const subtitleClass = 'mt-[0.35rem] mx-0 mb-0 text-[1rem] leading-[1.5] text-pt-text-secondary max-w-[70ch]';

type PatientPageHeaderProps = {
  title: ReactNode;
  subtitle: ReactNode;
  /** Badges after the title. */
  meta?: ReactNode;
  /** Buttons on the end (below the title on phones). */
  actions?: ReactNode;
  /** data-pt hooks the page tests read. */
  titlePt?: string;
  subtitlePt?: string;
  /** dir="auto" for text people typed (a case title, a therapist's name). */
  autoDir?: boolean;
  /** A page's own colours (production's dark rules differ per page). */
  titleClassName?: string;
  subtitleClassName?: string;
};

/** The title block at the top of a patient page. */
export function PatientPageHeader({ title, subtitle, meta, actions, titlePt = 'page-title', subtitlePt = 'page-subtitle', autoDir = false, titleClassName, subtitleClassName }: PatientPageHeaderProps) {
  const dir = autoDir ? 'auto' : undefined;

  return (
    <header className="flex flex-col gap-[0.6rem] mb-1 md:flex-row md:items-start md:justify-between md:gap-4">
      <div className="flex items-start gap-4 min-w-0 flex-1">
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
            <h1 className={cn(titleClass, titleClassName)} data-pt={titlePt} dir={dir}>
              {title}
            </h1>
            {meta ? <div className="flex flex-wrap items-center gap-[0.35rem]">{meta}</div> : null}
          </div>
          <p className={cn(subtitleClass, subtitleClassName)} data-pt={subtitlePt} dir={dir}>
            {subtitle}
          </p>
        </div>
      </div>
      {actions ? <div className="flex flex-wrap items-start gap-[0.65rem] md:shrink-0 md:[padding-block-start:0.15rem]">{actions}</div> : null}
    </header>
  );
}
