/** Mobile back link. The desktop shell shows a breadcrumb instead. */
export const patientBackLinkClass = 'inline-flex items-center min-h-[44px] w-fit text-(--care-blue) no-underline text-[0.9375rem] font-bold md:hidden';

export const carePageClass =
  'pt-stack pt-care pb-4 [&_.pt-desktop-breadcrumb]:mb-0 [&_a.pt-action:hover]:brightness-95 [&_:focus-visible]:outline-2 [&_:focus-visible]:outline-offset-3 [&_:focus-visible]:outline-(--care-blue) [&_.pt-hero_:focus-visible]:outline-white';

export const careGridClass = 'grid grid-cols-[repeat(auto-fit,minmax(min(100%,21rem),1fr))] gap-4';

export const careCardClass = 'pt-care-card flex flex-col gap-[0.9rem] min-w-0';

export const careTitleClass = 'flex items-center gap-2 [&_svg]:size-[1.3rem]';

export const careHeroTitleClass = 'text-white! text-[clamp(1.32rem,5.7vw,1.65rem)]!';

export const careStatsClass = 'flex border-t border-white/30 pt-3 @max-[16rem]:grid @max-[16rem]:gap-3';

export const careStatClass =
  'grid content-start gap-1 flex-1 text-[0.86rem] leading-snug not-last:pe-2 not-first:border-s border-white/30 not-first:ps-4 @max-[16rem]:not-first:border-0 @max-[16rem]:not-first:ps-0';

export const careStatValueClass = 'text-[1.45rem] font-extrabold tabular-nums leading-tight';

export const careBadgeClass =
  'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[0.8rem] font-bold text-(--care-ink) bg-(--care-tint) before:size-1.5 before:flex-none before:rounded-full before:bg-current data-[state=active]:text-(--care-good) data-[state=active]:bg-(--care-mint) data-[state=paused]:text-pt-home-amber-text data-[state=paused]:bg-pt-home-amber-bg';

export const careSummaryClass =
  'flex items-center gap-2 list-none text-[0.95rem] hover:underline underline-offset-3 [&::-webkit-details-marker]:hidden [&_svg]:size-[18px] [&_svg:last-child]:ms-auto group-open:[&_svg:last-child]:rotate-180';

export const careEmptyClass =
  'flex flex-col items-center justify-center text-center w-full py-10 px-4 border border-(--care-line) rounded-(--care-radius) bg-(--care-panel)';
export const careEmptyIconClass = 'grid place-items-center p-5 rounded-2xl bg-(--care-tint) text-(--care-blue)';
export const careEmptyTitleClass = 'mt-4 text-base font-bold';
export const careEmptyDescriptionClass = 'mt-1 max-w-[22rem] text-[0.9rem] text-(--care-secondary)';
