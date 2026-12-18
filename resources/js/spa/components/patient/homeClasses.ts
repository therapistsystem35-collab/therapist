export const homeAmberBadgeClass =
  'inline-flex items-center gap-[6px] rounded-[999px] py-[4px] px-[12px] text-[0.75rem] font-semibold border border-pt-home-amber-border bg-pt-home-amber-bg text-pt-home-amber-text';

/** Guardian banner and care-team notices, above the page column (siblings in Filament's page content wrapper, gap 2rem). */
export const homeTopClass = 'flex flex-col gap-8 mb-8 w-full dark:[&_:is(p,span,button)]:text-white dark:[&_svg]:text-white';

export const homeGuardianBannerClass =
  'flex items-center gap-2.5 py-2.5 px-4 mx-auto w-full box-border bg-[#fff7ed] text-[#9a3412] text-[0.8125rem] font-semibold leading-[1.4] rounded-[0.875rem] border border-[#fed7aa] border-s-[3px] border-s-[#f97316] [&_svg]:shrink-0 dark:bg-[#111c34] dark:text-white dark:border-[rgba(255,255,255,0.28)] dark:border-s-[rgba(255,255,255,0.28)] dark:shadow-none';

export const homeNoticesClass = 'flex flex-col gap-2.5 mt-0 mx-auto mb-4 w-full box-border';

export const homeNoticeClass =
  'flex items-start justify-between gap-3.5 py-3.5 px-4 bg-[#f8fafc] rounded-[0.875rem] border border-[#e2e8f0] border-s-[3px] border-s-[#94a3b8] dark:bg-[#111c34] dark:text-white dark:border-[rgba(255,255,255,0.28)] dark:border-s-[rgba(255,255,255,0.28)] dark:shadow-none';

export const homeNoticeBodyClass = 'flex-1 min-w-0';

export const homeNoticeTitleClass = 'mt-0 mx-0 mb-1 text-[0.8125rem] font-semibold text-[#0f172a]';

export const homeNoticeMessageClass = 'm-0 text-[0.8125rem] leading-[1.45] text-[#475569]';

export const homeNoticeDismissClass =
  'shrink-0 border border-[#d1d5db] bg-white text-[#374151] text-[0.75rem] font-semibold rounded-[999px] py-1.5 px-3 cursor-pointer [transition:background_0.15s,border-color_0.15s] hover:bg-[#f9fafb] hover:border-[#cbd5e1] disabled:opacity-60 disabled:cursor-not-allowed';
