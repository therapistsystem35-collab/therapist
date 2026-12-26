/*
 * Class strings for the panel shell sidebar (Sidebar.tsx). Admin and Physio share the shell; the `panel` prop on a part
 * picks the looks that belong to one portal (they were admin.css / panel-theme.css rules keyed on [data-portal]).
 */

/** Admin: the nav scrolls on its own, on the icon rail too, so the last item is never under the footer. */
export const ADMIN_CONTENT = 'overflow-y-auto group-data-[collapsible=icon]:overflow-y-auto';

/** Physio: a rule between sidebar groups (group + group), sized by the --shell-group-divider-* variables. */
export const PHYSIO_CONTENT =
  '[&>*+*]:[margin-block-start:var(--shell-group-divider-space)] [&>*+*]:[padding-block-start:var(--shell-group-divider-space)] [&>*+*]:[border-block-start:var(--shell-group-divider-w)_solid_color-mix(in_srgb,var(--sidebar-border)_55%,transparent)] dark:[&>*+*]:[border-block-start-color:color-mix(in_srgb,var(--sidebar-border)_70%,transparent)]';

/** The selected row is the sidebar-primary pill; on the colored rail it is lifted by a shadow. */
export const NAV_ROW =
  'data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground colored:data-[active=true]:[box-shadow:var(--tl-panel-active-row-shadow)]';

/**
 * Admin on the colored rail: the selected row stays semibold, and a count badge (contact submissions) is a white pill
 * with the accent as text, since a red pill clashes with the gradient. On the selected row (already white) it flips.
 */
export const ADMIN_COLORED_NAV_ROW =
  'colored:data-[active=true]:font-semibold colored:[&_[data-slot=badge]]:border-transparent colored:[&_[data-slot=badge]]:bg-sidebar-primary colored:[&_[data-slot=badge]]:text-sidebar-primary-foreground colored:data-[active=true]:[&_[data-slot=badge]]:bg-sidebar-primary-foreground colored:data-[active=true]:[&_[data-slot=badge]]:text-sidebar-primary';

/** Admin: a 36px toggle on the control scale, with a 44px hit area (a pseudo-element, so nothing moves). */
export const ADMIN_TRIGGER = 'relative size-9 after:absolute after:-inset-1 after:content-[""]';

/**
 * Inset shell: one full-viewport brand surface behind the sidebar and the page card. The sidebar fill, and on the colored theme the
 * same rail gradient the sidebar always used, painted once here so the rail is not a second, narrower gradient. The critical
 * physio-theme.css paints `[data-shell]` in its own `tl-critical` layer, so these utilities win over it.
 */
export const INSET_FRAME =
  'h-svh min-h-0 overflow-hidden bg-sidebar bg-none bg-size-[100%_100%] bg-no-repeat text-foreground colored:bg-brand-rail colored:bg-(image:--tl-panel-frame-gradient)';
