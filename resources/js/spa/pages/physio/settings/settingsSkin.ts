import { cn } from '@/lib/cn';

/*
 * The Settings page as production (Filament) draws it: form controls, buttons and muted text of the Profile, Practice, Reminders,
 * Exercises, Categories and Security sections (settings.css, form-modal.css, the physio components sheet). Descendant utilities on the
 * page wrapper `[data-settings-skin]`, which Settings.tsx sets on every section except Booking: like the CSS before them they reach
 * the DOM children only, so a dialog portaled into <body> keeps the plain kit. Colors are the `sk-*` tokens (styles/tokens.css); the
 * light-only ones sit behind `not-dark:`, so the dark theme stays on the shared dark tokens.
 *
 * The field, label and phone-width rules still in styles/settings-skin.css also serve the location modal (`#location-form`), a view
 * the screenshot harness does not render, and the grey of `.text-muted-foreground` stays there on purpose.
 */

/** Buttons: section-edit button. Primary 13px, 8px 20px, 8px radius, 34px tall. */
const BUTTONS =
  '[&_[data-slot=button][data-variant=default]]:h-auto [&_[data-slot=button][data-variant=default]]:min-h-[2.125rem] [&_[data-slot=button][data-variant=default]]:px-[1.25rem] [&_[data-slot=button][data-variant=default]]:py-[0.5rem] [&_[data-slot=button][data-variant=default]]:border [&_[data-slot=button][data-variant=default]]:border-primary [&_[data-slot=button][data-variant=default]]:rounded-[0.5rem] [&_[data-slot=button][data-variant=default]]:text-[0.8125rem] [&_[data-slot=button][data-variant=default]]:leading-none';

/** Soft buttons: 34px; Edit (the secondary button) is the blue-tinted secondary; Delete / Log out (the danger-outline button) is red text and border on white. */
const SOFT_BUTTONS =
  '[&_[data-slot=soft-button]]:min-h-[2.125rem] not-dark:[&_[data-slot=soft-button][data-tone=neutral]]:text-primary not-dark:[&_[data-slot=soft-button][data-tone=neutral]]:bg-sk-neutral-bg not-dark:[&_[data-slot=soft-button][data-tone=neutral]]:border-sk-neutral-line not-dark:[&_[data-slot=soft-button][data-tone=danger]]:text-sk-danger-ink not-dark:[&_[data-slot=soft-button][data-tone=danger]]:bg-white not-dark:[&_[data-slot=soft-button][data-tone=danger]]:border-sk-danger-line';

/** Pickers (time zone, preview location, country dial): the flag-select trigger, no chevron, 18px flags. */
const PICKERS =
  '[&_[role=combobox]]:h-10 [&_[role=combobox]]:px-[0.75rem] [&_[role=combobox]]:rounded-[0.5rem] [&_[role=combobox]]:text-[0.8125rem] [&_[role=combobox]]:[box-shadow:none] [&_[role=combobox]>svg:last-child]:hidden [&_[role=combobox]_img]:h-[1.125rem] not-dark:[&_[role=combobox]]:border-input not-dark:[&_[role=combobox]]:bg-white';

/** The country dial of a phone field. */
const PHONE_DIAL =
  '[&_[data-slot=phone-dial]]:w-[5.75rem] [&_[data-slot=phone-dial]_[role=combobox]]:justify-center [&_[data-slot=phone-dial]_[role=combobox]]:px-0 [&_[data-slot=phone-dial]_[role=combobox]]:text-[0.875rem] not-dark:[&_[data-slot=phone-dial]_[role=combobox]]:border-sk-dial-line';

/** The either-or pill (the appointment template toggle): 13px / 800, slate text, a pale blue chosen half. */
const EITHER_OR_PILL =
  '[&_[data-slot=radio-pill]]:text-[0.8125rem] [&_[data-slot=radio-pill]]:font-[800] [&_[data-slot=radio-pill]]:leading-none not-dark:[&_[data-slot=radio-pill-group]]:border-sk-pill-line not-dark:[&_[data-slot=radio-pill-group]]:bg-sk-pill-bg not-dark:[&_[data-slot=radio-pill][data-state=unchecked]]:text-sk-pill-ink not-dark:[&_[data-slot=radio-pill][data-state=checked]]:text-sk-pill-on-ink not-dark:[&_[data-slot=radio-pill][data-state=checked]]:bg-sk-pill-on-bg';

/** Tables (income-statement.css .is-table): 11px caps headers, 13px cells, hairline rules, no header band. */
const TABLES =
  '[&_[data-slot=table]]:text-[0.8125rem] [&_[data-slot=table-head]]:h-auto [&_[data-slot=table-head]]:px-[0.75rem] [&_[data-slot=table-head]]:py-[0.5rem] [&_[data-slot=table-head]]:bg-transparent [&_[data-slot=table-cell]]:px-[0.75rem] [&_[data-slot=table-cell]]:py-[0.6875rem] [&_[data-slot=table-cell]]:text-[0.8125rem] not-dark:[&_[data-slot=table-head]]:text-sk-gray-500 not-dark:[&_[data-slot=table-header]]:bg-transparent not-dark:[&_[data-slot=table-header]]:border-sk-rule not-dark:[&_[data-slot=table-header]_[data-slot=table-row]]:bg-transparent not-dark:[&_[data-slot=table-header]_[data-slot=table-row]]:border-sk-rule not-dark:[&_[data-slot=table-body]_[data-slot=table-row]]:border-sk-rule-body';

/** The Income / Expense filter, the show / hide password button in the field corner, and field hints. */
// The show / hide button's colour is `!`: styles/settings-skin.css keeps the unlayered `.text-muted-foreground` grey, which beats any layered utility.
const SMALL_PARTS =
  'not-dark:[&_[data-slot=filter-menu-button]]:bg-sk-faint-bg not-dark:[&_[data-slot=filter-menu-button]]:text-sk-gray-900 [&_[data-slot=input-end]]:[inset-inline-end:0.45rem] [&_[data-slot=input-end]_[data-slot=button]]:size-8 [&_[data-slot=input-end]_[data-slot=button]]:min-w-0 [&_[data-slot=input-end]_[data-slot=button]]:min-h-0 not-dark:[&_[data-slot=input-end]_[data-slot=button]]:text-sk-faint-ink! [&_[data-slot=field-description]]:text-[0.75rem] [&_[data-slot=field-description]]:leading-[1.35] not-dark:[&_[data-slot=field-description]]:text-sk-faint-ink';

export const SETTINGS_SKIN = cn(BUTTONS, SOFT_BUTTONS, PICKERS, PHONE_DIAL, EITHER_OR_PILL, TABLES, SMALL_PARTS);
