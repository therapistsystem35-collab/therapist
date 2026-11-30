/**
 * The "Transfer portal login?" confirmation (was profile.css, CSS → Tailwind track, phase C2). It is portalled to the
 * body, so the page's dark rules never reached it: its own dark colours are the --pt-prof-modal-* variables of
 * patient-tokens.css. The pt-prof-* names that stay on the markup are the screenshot harness's hooks and carry no rule.
 */

export const modalOverlayClass =
  'pt-prof-overlay fixed inset-0 z-[9999] flex items-center justify-center py-8 px-4 overflow-hidden overscroll-none bg-(color:--pt-prof-overlay) [backdrop-filter:blur(4px)] upto-767:items-stretch upto-767:p-3';

/** Under reduced motion the entrance and any transition are dropped, as production's `.pt-prof-modal` rule did. */
export const modalClass =
  'pt-prof-modal flex flex-col w-full max-w-[28rem] min-h-0 max-h-[calc(100dvh_-_4rem)] m-0 overflow-hidden rounded-[1.25rem] border border-(color:--pt-prof-modal-border) bg-(color:--pt-prof-modal-bg) text-(color:--pt-prof-modal-text) shadow-[0_24px_60px_rgba(15,23,42,0.15)] dark:shadow-[0_24px_60px_rgba(2,6,23,0.45)] animate-[pt-prof-modal-in_0.2s_ease] motion-reduce:animate-none! motion-reduce:transition-none! motion-reduce:scroll-auto! upto-767:max-w-full upto-767:max-h-[calc(100dvh_-_1.5rem)] upto-767:rounded-[1rem]';

export const modalHeaderClass =
  'pt-prof-modal__header flex items-center justify-between pt-5 px-6 pb-4 border-b border-(color:--pt-prof-modal-bar-border) bg-(color:--pt-prof-modal-bar-bg) upto-767:px-4';

export const modalTitleClass = 'm-0 min-w-0 max-w-full text-[1.05rem] font-bold text-(color:--pt-prof-modal-ink) [overflow-wrap:anywhere] [word-break:break-word]';

export const modalCloseClass =
  'pt-prof-modal__close flex items-center justify-center shrink-0 size-[2.2rem] border-0 rounded-[0.6rem] bg-transparent text-(color:--pt-prof-modal-close) cursor-pointer [transition:background-color_0.15s_ease] [&:hover:not(:disabled)]:bg-(color:--pt-prof-modal-close-hover) disabled:opacity-[0.45] disabled:cursor-not-allowed';

export const modalBodyClass = 'pt-prof-confirm-body pt-[1.1rem] px-6 pb-1 overflow-y-auto upto-767:px-4';

export const modalTextClass =
  'pt-prof-confirm-text m-0 mb-3 min-w-0 max-w-full text-[0.9rem] leading-[1.55] text-(color:--pt-prof-modal-copy) [overflow-wrap:anywhere] [word-break:break-word]';

export const modalNameClass = 'pt-prof-confirm-name text-(color:--pt-prof-modal-ink) [overflow-wrap:anywhere] [word-break:break-word]';

/** The button row: stacked, Cancel last, on phones. */
export const modalFooterClass =
  'pt-prof-footer flex items-center justify-end gap-3 mt-4 py-5 px-6 border-t border-(color:--pt-prof-modal-bar-border) bg-(color:--pt-prof-modal-bar-bg) upto-767:flex-col-reverse upto-767:items-stretch upto-767:px-4';

export const modalBusyClass = 'pt-prof-busy inline-flex items-center justify-center gap-2 whitespace-nowrap';

/** The busy ring: a white arc over a pale ring. The page's own copy (Save changes) goes pale all round in dark. */
const spinnerClass =
  'pt-prof-spinner size-[0.95rem] shrink-0 rounded-[999px] border-2 border-[rgba(255,255,255,0.35)] border-t-white animate-[pt-prof-spin_0.75s_linear_infinite]';

export const modalSpinnerClass = spinnerClass;

export const pageSpinnerClass = `${spinnerClass} dark:border-[rgba(255,255,255,0.24)]`;
