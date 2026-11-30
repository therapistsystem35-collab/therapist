/**
 * The Patient shell's parts (was styles/patient-shell.css; ported 1:1 to Tailwind in the CSS → Tailwind track, batch 4 and C2).
 * Every size and colour is a patient-tokens.css variable. The old hover rules were plain `:hover` (not behind
 * @media (hover: hover)), so they are `[&:hover]:` here. The BEM names still in the markup are hooks: the dark text
 * override below (.pshell-sidebar, .pshell-sheet__panel, .pshell-topbar, .pshell-mobile-nav, .pshell-lang), the
 * collapsed-rail variants (.pshell-sidebar) and the screenshot harness (.pshell-account-menu__trigger, .pshell-trigger,
 * .pshell-rail, .pshell-sheet__panel) select them.
 *
 * Collapsed rail = `group-data-[collapsible=icon]/ps:` (the wrapper is `group/ps`, see sidebarClass); where a white-theme rule
 * must beat it the selector is spelled out (`[.pshell-sidebar[data-collapsible=icon]_&]:`) so the order never decides.
 * White theme = `[[data-theme=white]_&]:` (and `[[data-theme=white][dir=rtl]_&]:`); dark = `dark:`.
 */

/**
 * The dark text override (production dark-overrides.css forces white on these tags in the shell). `String.raw` keeps the `\_` that
 * stands for a literal underscore in the class names (`.pshell-sheet__panel`), so the class on the element is the one Tailwind scanned.
 */
const darkTextOverride = String.raw`dark:[&:not([data-page=notifications])_:is(.pshell-sidebar,.pshell-sheet\_\_panel,.pshell-topbar,.pshell-mobile-nav)_:is(h1,h2,h3,h4,h5,h6,p,span,label,strong,b,small,li,dt,dd,th,td,a,button,svg):not(.pshell-lang,.pshell-lang_*)]:text-white! dark:[&:not([data-page=notifications])_.pshell-mobile-nav\_\_link[aria-current=page][aria-current=page]_span]:text-(--pt-primary-deeper)!`;

/** .pshell: the gradient frame, the shell's base text, the shadcn aliases, the focus ring, the reduced-motion and dark rules. */
export const shellRootClass =
  `pshell flex flex-auto flex-row min-h-svh min-w-0 w-full bg-(image:--patient-shell-frame-gradient) bg-fixed text-patient-shell-base-text font-(family-name:--patient-shell-font-family) text-(length:--patient-shell-font-size) font-(--patient-shell-font-weight) leading-(--patient-shell-line-height) dark:data-[page=notifications]:[--patient-shell-base-text:#030712] motion-reduce:[&_*]:[scroll-behavior:auto]! motion-reduce:[&_*]:[animation:none]! motion-reduce:[&_*]:[transition:none]! motion-reduce:[&_*::before]:[scroll-behavior:auto]! motion-reduce:[&_*::before]:[animation:none]! motion-reduce:[&_*::before]:[transition:none]! motion-reduce:[&_*::after]:[scroll-behavior:auto]! motion-reduce:[&_*::after]:[animation:none]! motion-reduce:[&_*::after]:[transition:none]! [@media(pointer:coarse),(any-pointer:coarse)]:bg-scroll ${darkTextOverride}`;

export const shellProviderClass =
  'pshell__provider flex flex-auto flex-row items-stretch min-h-svh min-w-0 w-full bg-(image:--patient-shell-frame-gradient) bg-fixed [@media(pointer:coarse),(any-pointer:coarse)]:bg-scroll';

/** The fixed desktop panel (shown from 768px); collapsed it is the icon width. */
export const sidebarPanelClass =
  'pshell-sidebar__panel fixed inset-y-0 start-0 z-10 hidden w-(--sidebar-width) h-dvh max-h-dvh [transition:inset-inline-start_var(--patient-shell-slide)_linear,inset-inline-end_var(--patient-shell-slide)_linear,width_var(--patient-shell-slide)_linear,transform_var(--patient-shell-slide)_linear] group-data-[state=collapsed]/ps:w-(--sidebar-width-icon) md:flex';

export const sidebarInnerClass =
  'pshell-sidebar__inner flex flex-col w-full h-full max-h-full min-h-0 overflow-hidden bg-transparent bg-(image:--patient-shell-frame-gradient) bg-fixed [@media(pointer:coarse),(any-pointer:coarse)]:bg-scroll [[data-theme=white]_&]:[box-shadow:inset_-1px_0_0_var(--pt-panel-sidebar-border)] [[data-theme=white][dir=rtl]_&]:[box-shadow:inset_1px_0_0_var(--pt-panel-sidebar-border)]';

/** The rail: an invisible 44px strip on the sidebar's edge that toggles it (from 640px). */
export const sidebarRailClass =
  "pshell-rail absolute top-1/2 bottom-auto -end-(--patient-shell-rail-w) z-20 hidden w-(--patient-shell-touch) h-(--patient-shell-touch) min-w-(--patient-shell-touch) min-h-(--patient-shell-touch) [translate:-50%_-50%] cursor-w-resize [transition:all_var(--patient-shell-slide)_linear] rtl:[translate:50%_-50%] rtl:cursor-e-resize after:content-[''] after:absolute after:inset-y-0 after:start-1/2 after:w-(--patient-shell-rail-line) after:bg-transparent [[data-theme=white]_&]:hover:after:bg-(color:--pt-panel-sidebar-border) sm:flex";

export const sidebarHeaderClass =
  'pshell-sidebar-header flex flex-col shrink-0 gap-(--patient-shell-sidebar-gap) p-(--patient-shell-sidebar-pad) overflow-visible group-data-[collapsible=icon]/ps:justify-center';

export const menuListClass = 'flex flex-col gap-(--patient-shell-menu-gap) w-full min-w-0 m-0 p-0 list-none';

export const brandLinkClass =
  'pshell-brand flex items-center justify-center gap-(--patient-shell-brand-gap) w-full h-(--patient-shell-brand-h) min-h-(--patient-shell-touch) p-(--patient-shell-brand-pad) overflow-visible rounded-patient-shell-nav bg-transparent text-inherit text-(length:--patient-shell-nav-font-size) leading-[calc(1.25/0.875)] text-start no-underline group-data-[collapsible=icon]/ps:size-(--patient-shell-brand-collapsed) group-data-[collapsible=icon]/ps:p-0';

export const brandMarkClass =
  'pshell-brand__mark flex shrink-0 items-center justify-center w-full max-w-full min-h-(--patient-shell-brand-mark-min-h) overflow-visible group-data-[collapsible=icon]/ps:min-h-(--patient-shell-brand-collapsed)';

export const brandLogoClass =
  'pshell-brand__logo h-(--patient-shell-logo-h) w-auto max-w-(--patient-shell-logo-max-w) object-contain object-center transform-none';

/** The dark-surface logo: hidden on the white theme and on the rail. */
export const brandLogoOnDarkClass = `${brandLogoClass} pshell-brand__logo--on-dark block [[data-theme=white]_&]:hidden [.pshell-sidebar[data-collapsible=icon]_&]:hidden`;

/** The light-surface logo: only on the white theme (a touch larger), never on the rail. */
export const brandLogoOnLightClass = `${brandLogoClass} pshell-brand__logo--on-light hidden [[data-theme=white]_&]:block [[data-theme=white]_&]:h-(--patient-shell-logo-light-h) [[data-theme=white]_&]:[transform:scale(var(--patient-shell-logo-light-scale))] [.pshell-sidebar[data-collapsible=icon]_&]:hidden`;

/** The collapse button in the brand row: desktop only (the rail shows it too, from patient-shell.css). */
export const sidebarTriggerClass =
  'pshell-trigger hidden shrink-0 items-center justify-center size-(--patient-shell-trigger-size) rounded-patient-shell-trigger text-sidebar-foreground text-(length:--patient-shell-menu-font-size) font-medium whitespace-nowrap [transition:background-color_var(--patient-shell-transition),color_var(--patient-shell-transition)] [&:hover]:bg-sidebar-accent [&:hover]:text-sidebar-accent-foreground [&_svg]:size-(--patient-shell-trigger-icon) [&_svg]:shrink-0 rtl:[&_svg]:[transform:scaleX(-1)] md:inline-flex group-data-[collapsible=icon]/ps:inline-flex';

export const sidebarContentClass =
  'flex flex-auto flex-col gap-(--patient-shell-sidebar-gap) min-h-0 pt-(--patient-shell-content-pad-top) overflow-x-hidden overflow-y-auto overscroll-contain [touch-action:pan-y] [-webkit-overflow-scrolling:touch]';

export const navGroupClass = 'relative flex flex-col w-full min-w-0 py-(--patient-shell-group-pad-y) px-(--patient-shell-group-pad-x)';

export const navLinkClass =
  'pshell-nav flex items-center gap-(--patient-shell-nav-gap) w-full min-h-(--patient-shell-nav-min-h) p-(--patient-shell-nav-pad) overflow-hidden rounded-patient-shell-nav text-inherit text-(length:--patient-shell-nav-font-size) leading-[calc(1.25/0.875)] text-start no-underline [transition:background-color_var(--patient-shell-transition),color_var(--patient-shell-transition)] [&>svg]:size-(--patient-shell-nav-icon) [&>svg]:shrink-0 focus-visible:[box-shadow:0_0_0_var(--patient-shell-ring)_var(--sidebar-ring)] [&:hover]:bg-sidebar-accent [&:hover]:text-sidebar-accent-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:text-sidebar-accent-foreground data-[active=true]:font-(--patient-shell-nav-active-weight) [&:hover_svg]:text-sidebar-accent-foreground [&[data-active=true]_svg]:text-sidebar-accent-foreground group-data-[collapsible=icon]/ps:size-(--patient-shell-touch) group-data-[collapsible=icon]/ps:min-w-(--patient-shell-touch) group-data-[collapsible=icon]/ps:min-h-(--patient-shell-touch)';

/** The unread count (production sidebar menu-badge, danger). */
export const unreadBadgeClass =
  'pshell-badge absolute end-(--patient-shell-badge-inset) top-(--patient-shell-badge-top) flex items-center justify-center h-(--patient-shell-badge-h) min-w-(--patient-shell-badge-min-w) px-(--patient-shell-badge-pad-x) rounded-patient-shell-badge bg-patient-shell-badge-bg text-patient-shell-badge-fg text-(length:--patient-shell-badge-font-size) font-medium leading-(--patient-shell-badge-line-height) tabular-nums pointer-events-none select-none group-data-[collapsible=icon]/ps:hidden';

/** In the phone bottom nav the badge sits on the icon. */
export const unreadBadgeMobileNavClass = 'upto-767:end-(--patient-shell-nav-badge-end) upto-767:top-(--patient-shell-nav-badge-top)';

export const sidebarFooterClass =
  'flex shrink-0 flex-col gap-(--patient-shell-footer-gap) mt-auto p-(--patient-shell-footer-pad) pt-(--patient-shell-footer-pad-top) border-t border-sidebar-border bg-patient-shell-footer-bg';

export const accountIdentityClass =
  'pshell-account__identity flex flex-auto items-center gap-(--patient-shell-account-gap) min-w-0 py-(--patient-shell-account-pad-y) px-(--patient-shell-account-pad-x) rounded-patient-shell-account text-inherit no-underline group-data-[collapsible=icon]/ps:justify-center group-data-[collapsible=icon]/ps:px-(--patient-shell-account-collapsed-pad-x)';

export const accountIdentityLinkClass =
  '[transition:background-color_var(--patient-shell-transition),color_var(--patient-shell-transition)] [&:hover]:bg-sidebar-accent [&:hover]:text-sidebar-accent-foreground';

export const accountNameClass =
  'm-0 overflow-hidden text-sidebar-foreground text-(length:--patient-shell-name-size) font-(--patient-shell-name-weight) leading-(--patient-shell-name-line-height) text-ellipsis whitespace-nowrap';

export const accountEmailClass =
  'mt-(--patient-shell-email-gap) mx-0 mb-0 overflow-hidden text-patient-shell-email-text text-(length:--patient-shell-email-size) leading-(--patient-shell-email-line-height) text-ellipsis whitespace-nowrap';

export const signOutButtonClass =
  'pshell-signout__btn inline-flex items-center justify-center gap-(--patient-shell-signout-gap) min-w-(--patient-shell-signout-min-w) min-h-(--patient-shell-touch) py-(--patient-shell-signout-pad-y) px-(--patient-shell-signout-pad-x) border border-pt-panel-sidebar-border rounded-patient-shell-signout bg-patient-shell-signout-bg text-pt-panel-sidebar-text text-(length:--patient-shell-signout-size) font-(--patient-shell-signout-weight) leading-none cursor-pointer [transition:background-color_var(--patient-shell-transition),border-color_var(--patient-shell-transition),color_var(--patient-shell-transition)] [&:hover]:border-patient-shell-signout-hover-border [&:hover]:bg-patient-shell-signout-hover-bg [&:hover]:text-patient-shell-signout-hover-fg focus-visible:[box-shadow:0_0_0_var(--patient-shell-ring)_var(--ring)] [&_svg]:size-(--patient-shell-signout-icon) [&_svg]:shrink-0 [&_svg]:text-inherit rtl:[&_svg]:[transform:scaleX(-1)] group-data-[collapsible=icon]/ps:w-(--patient-shell-signout-collapsed-w) group-data-[collapsible=icon]/ps:min-w-(--patient-shell-signout-collapsed-w) group-data-[collapsible=icon]/ps:px-0';

/** The content card on the frame. */
export const insetClass =
  'relative flex flex-auto flex-col min-w-0 min-h-[calc(100svh_-_(2_*_var(--patient-shell-frame-gap)))] m-(--patient-shell-frame-gap) rounded-patient-shell-content bg-background';

/** The top bar; sticky under the phone header from 767px down. */
export const topbarClass =
  'pshell-topbar relative z-30 flex shrink-0 items-center gap-(--patient-shell-topbar-gap) min-h-0 py-(--patient-shell-topbar-pad-y) px-(--patient-shell-topbar-pad-x) border-b border-border rounded-ss-patient-shell-content rounded-se-patient-shell-content bg-pt-panel-topbar-bg upto-767:sticky upto-767:top-0 upto-767:min-h-(--patient-shell-mobile-header-min-h)';

export const topbarStartClass = 'flex flex-1 items-center gap-(--patient-shell-topbar-gap) min-w-0 pe-(--patient-shell-topbar-start-pad-end)';

export const topbarEndClass = 'relative z-30 flex shrink-0 items-center justify-end gap-(--patient-shell-topbar-end-gap) ms-auto';

/** Phone brand in the top bar (shown up to 767px). */
export const mobileBrandClass =
  'hidden flex-col text-pt-panel-accent text-(length:--patient-shell-brand-title-size) font-(--patient-shell-brand-title-weight) leading-(--patient-shell-brand-title-line-height) no-underline upto-767:flex';

export const mobileBrandTaglineClass = 'text-pt-panel-text-muted text-(length:--patient-shell-brand-sub-size) font-(--patient-shell-brand-sub-weight)';

export const accountMenuTriggerClass =
  'pshell-account-menu__trigger inline-flex shrink-0 items-center justify-center min-w-(--patient-shell-account-btn) min-h-(--patient-shell-account-btn) rounded-full [transition:opacity_var(--patient-shell-transition)] [&:hover]:opacity-90 focus-visible:[box-shadow:0_0_0_var(--patient-shell-ring)_var(--ring)]';

export const accountMenuPanelClass =
  'absolute end-0 top-full z-50 min-w-(--patient-shell-menu-min-w) w-max mt-(--patient-shell-menu-offset) p-(--patient-shell-menu-pad) overflow-x-hidden overflow-y-auto border border-pt-panel-border rounded-patient-shell-menu bg-pt-panel-surface-alt text-pt-panel-text shadow-patient-shell-menu';

export const accountMenuLinkClass =
  'flex items-center min-h-(--patient-shell-touch) py-(--patient-shell-menu-link-pad-y) px-(--patient-shell-menu-link-pad-x) text-inherit text-(length:--patient-shell-menu-font-size) no-underline';

export const accountMenuItemClass =
  'flex items-center gap-(--patient-shell-nav-gap) w-full min-h-(--patient-shell-menu-item-min-h) py-(--patient-shell-menu-link-pad-y) px-(--patient-shell-menu-link-pad-x) rounded-patient-shell-menu-item text-pt-panel-text text-(length:--patient-shell-menu-font-size) leading-(--patient-shell-menu-line-height) text-start whitespace-nowrap [&:hover]:bg-pt-panel-accent-soft [&:hover]:text-pt-panel-text';

/** The language switch; icon-only (44px square) below 1024px. `pshell-lang` stays: the dark text override skips it. */
export const localeToggleClass =
  'pshell-lang inline-flex shrink-0 items-center justify-center gap-(--patient-shell-lang-gap) min-h-(--patient-shell-lang-h) px-(--patient-shell-lang-pad-x) border border-pt-panel-input-border rounded-patient-shell-lang bg-pt-panel-input-bg text-pt-panel-text text-(length:--patient-shell-lang-size) font-(--patient-shell-lang-weight) leading-none whitespace-nowrap cursor-pointer [transition:border-color_var(--patient-shell-transition),box-shadow_var(--patient-shell-transition)] [&:hover:not(:focus-visible)]:border-patient-shell-lang-hover-border focus-visible:border-patient-shell-lang-focus-border focus-visible:[box-shadow:0_0_0_3px_var(--pt-panel-input-ring)] disabled:cursor-progress disabled:opacity-70 [&_svg]:size-(--patient-shell-lang-icon) [&_svg]:shrink-0 upto-1023:w-(--patient-shell-lang-h) upto-1023:px-0';

/** Below 1024px the language name is read out, not shown. */
export const localeToggleLabelClass =
  'upto-1023:absolute upto-1023:w-px upto-1023:h-px upto-1023:overflow-hidden upto-1023:[clip-path:inset(50%)] upto-1023:whitespace-nowrap';

export const bodyClass = 'relative flex flex-auto flex-col min-w-0 min-h-svh';

export const pageClass =
  'flex flex-auto flex-col min-w-0 px-(--patient-shell-page-pad-x) pt-(--patient-shell-page-pad-top) pb-(--patient-shell-page-pad-bottom)';

/** The phone bottom bar (up to 767px): 3 equal columns over the safe area. */
export const mobileNavClass =
  'pshell-mobile-nav hidden upto-767:fixed upto-767:inset-x-0 upto-767:bottom-0 upto-767:z-(--patient-shell-nav-bar-z) upto-767:grid upto-767:grid-cols-3 upto-767:[padding-block-start:var(--patient-shell-nav-bar-pad-y)] upto-767:[padding-block-end:calc(var(--patient-shell-nav-bar-pad-y)_+_env(safe-area-inset-bottom,0px))] upto-767:[padding-inline-start:max(var(--patient-shell-nav-bar-pad-x),env(safe-area-inset-left,0px))] upto-767:[padding-inline-end:max(var(--patient-shell-nav-bar-pad-x),env(safe-area-inset-right,0px))] upto-767:border-t upto-767:border-pt-panel-border upto-767:bg-pt-panel-surface upto-767:shadow-patient-shell-nav-bar';

/** The links only render inside the bar, which only shows up to 767px. `pshell-mobile-nav__link` stays for the dark active label. */
export const mobileNavLinkClass =
  'pshell-mobile-nav__link flex flex-col items-center justify-center gap-(--patient-shell-nav-link-gap) min-h-(--patient-shell-nav-link-min-h) rounded-patient-shell-nav-link text-pt-panel-text-muted text-(length:--patient-shell-nav-link-size) font-(--patient-shell-nav-link-weight) no-underline aria-[current=page]:bg-pt-panel-accent-soft aria-[current=page]:text-pt-panel-accent';

export const mobileNavIconClass = 'relative flex size-(--patient-shell-nav-icon-box) [&>svg]:size-(--patient-shell-nav-icon-box)';

/** `group/ps`: the collapsed-rail variants of its descendants read data-state / data-collapsible from this wrapper. */
export const sidebarClass = 'pshell-sidebar group/ps hidden text-sidebar-foreground md:block';

export const sidebarGapClass = 'pshell-sidebar__gap relative w-(--sidebar-width) bg-transparent [transition:width_var(--patient-shell-slide)_linear] group-data-[state=collapsed]/ps:w-(--sidebar-width-icon)';

export const sidebarHeaderRowClass = 'pshell-sidebar-header__row flex items-center gap-(--patient-shell-brand-row-gap) w-full min-w-0 group-data-[collapsible=icon]/ps:flex-col';

export const brandIconClass = 'pshell-brand__icon hidden size-(--patient-shell-icon-size) object-contain';

/** The rail mark for dark surfaces: shown on the rail, except on the white theme. */
export const brandIconOnDarkClass = `${brandIconClass} pshell-brand__icon--on-dark [.pshell-sidebar[data-collapsible=icon]_&]:block [[data-theme=white]_.pshell-sidebar[data-collapsible=icon]_&]:hidden`;

/** The rail mark for the white theme. */
export const brandIconOnLightClass = `${brandIconClass} pshell-brand__icon--on-light [[data-theme=white]_.pshell-sidebar[data-collapsible=icon]_&]:block`;

export const accountClass = 'pshell-account flex items-center gap-(--patient-shell-footer-gap) w-full min-w-0 group-data-[collapsible=icon]/ps:flex-col group-data-[collapsible=icon]/ps:items-center group-data-[collapsible=icon]/ps:gap-(--patient-shell-account-collapsed-gap)';

/** The name and e-mail beside the avatar; gone on the rail. */
export const accountCopyClass = 'pshell-account__copy flex-1 min-w-0 group-data-[collapsible=icon]/ps:hidden';

/** The sign-out text; gone on the rail. */
export const signOutLabelClass = 'pshell-signout__label group-data-[collapsible=icon]/ps:hidden';

/** Breadcrumb (x-laralcn.breadcrumb): text-sm, muted; hidden on phones, which show the brand. */
export const breadcrumbClass = 'min-w-0 upto-767:hidden';

/** A long trail would wrap below 1024px (the language toggle shares the bar); the current page truncates instead. */
export const breadcrumbListClass =
  'flex flex-wrap items-center gap-(--patient-shell-breadcrumb-gap) m-0 p-0 list-none [overflow-wrap:break-word] text-muted-foreground text-(length:--patient-shell-breadcrumb-size) leading-(--patient-shell-breadcrumb-line-height) sm:gap-[calc(var(--patient-shell-breadcrumb-gap)_+_0.25rem)] upto-1023:flex-nowrap';

export const breadcrumbItemClass =
  'items-center gap-(--patient-shell-breadcrumb-gap) upto-1023:shrink-0 upto-1023:whitespace-nowrap upto-1023:last:shrink upto-1023:last:min-w-0';

/** Every crumb but the last is for desktops (from 768px). */
export const breadcrumbDesktopOnlyClass = 'hidden md:block';

export const breadcrumbSeparatorClass = '[&_svg]:size-(--patient-shell-breadcrumb-sep) rtl:[&_svg]:[transform:scaleX(-1)]';

export const breadcrumbLinkClass = 'text-inherit no-underline [transition:color_var(--patient-shell-transition)] [&:hover]:text-foreground';

export const breadcrumbPageClass = 'text-foreground font-normal upto-1023:overflow-hidden upto-1023:text-ellipsis';

/** The round/rounded avatar (production x-laralcn.avatar). */
export const avatarClass = 'relative flex shrink-0 size-(--patient-shell-avatar) overflow-hidden rounded-full';

export const avatarFallbackClass =
  'flex items-center justify-center size-full rounded-full bg-patient-shell-avatar-bg text-muted-foreground text-(length:--patient-shell-avatar-font-size) font-medium';

/** The phone sheet (Ctrl/Cmd+B on a phone-width window; production has no visible opener). */
export const sheetOverlayClass = 'fixed inset-0 z-50 bg-(--patient-shell-sheet-overlay)';

export const sheetPanelClass =
  'pshell-sheet__panel fixed inset-y-0 start-0 z-50 flex flex-col w-(--sidebar-width-mobile) max-w-(--patient-shell-sheet-max-w) h-dvh max-h-dvh pt-[env(safe-area-inset-top,0px)] pb-[env(safe-area-inset-bottom,0px)] bg-transparent bg-(image:--patient-shell-frame-gradient) bg-fixed text-sidebar-foreground animate-pshell-sheet-in rtl:animate-pshell-sheet-in-rtl [@media(pointer:coarse),(any-pointer:coarse)]:bg-scroll [[data-theme=white]_&]:[box-shadow:inset_-1px_0_0_var(--pt-panel-sidebar-border)] [[data-theme=white][dir=rtl]_&]:[box-shadow:inset_1px_0_0_var(--pt-panel-sidebar-border)]';

export const sheetInnerClass = 'flex flex-col w-full h-full min-h-0 overflow-hidden';

/** Added to <html> while the shell is mounted (see PatientLayout): the phone scroll padding and the production patient panel svg cap (every svg except `.fc-icon`, 2em: it caps the 2rem empty-state icon at 28px). */
export const documentShellClass =
  'upto-767:[scroll-padding-block:80px_110px] [&_svg:not(.fc-icon)]:max-w-[2em] [&_svg:not(.fc-icon)]:max-h-[2em]';

/** Added to <html> and <body> while the phone sheet is open (with the `pshell-sheet-open` hook the harness waits for). */
export const documentSheetOpenClass = 'pshell-sheet-open overflow-hidden overscroll-none';
