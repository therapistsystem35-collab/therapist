import { cva } from 'class-variance-authority';

/**
 * Parts several patient pages share (was therapist-detail.css's portal-wide rules; CSS → Tailwind track, batch 4).
 * Colours are patient-tokens.css variables; their dark values switch with the theme there.
 */

/** Back link: phones only (the desktop trail is the shell's breadcrumb). Production forces it white in dark. */
export const patientBackLinkClass =
  'inline-flex items-center min-h-[44px] w-fit text-pt-primary no-underline text-[0.875rem] font-semibold md:hidden dark:text-white';

/** The summary of a closed contact list (therapist cards and the therapist page): a 44px tap target. */
export const patientContactSummaryClass = 'min-h-[44px] py-[0.65rem] cursor-pointer text-[0.875rem] font-semibold';

/** Status pill (header badges and the therapist page's case status). */
export const patientStatusBadge = cva(
  'inline-flex items-center py-1 px-[0.625rem] rounded-[999px] text-[0.75rem] font-semibold tracking-[0.02em] leading-[1.2] border',
  {
    variants: {
      tone: {
        success: 'bg-pt-badge-success-bg text-pt-badge-success-text border-pt-badge-success-border',
        muted: 'bg-pt-badge-muted-bg text-pt-badge-muted-text border-pt-badge-muted-border',
        closed: 'bg-pt-badge-closed-bg text-pt-badge-closed-text border-pt-badge-closed-border',
      },
    },
  },
);
