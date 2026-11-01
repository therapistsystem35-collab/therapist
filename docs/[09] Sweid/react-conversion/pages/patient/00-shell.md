# Patient · Shell

| | |
|---|---|
| Tracker id | P0 |
| Spec status | ✅ reviewed |

The Patient shell is fully specified in `../_shared/shells.md`:
- §1 (common to all panels: head/body order, sidebar behavior, breadcrumbs, loaders, toasts)
- §4 (Patient specifics: 15rem sidebar, no page search, "Your treatment" breadcrumb label, "Profile & appearance" menu link, bottom mobile nav with "Treatment" label and notification badge, themes on `patients.panel_theme`, navigation table, PDF routes)
- §5 (shell Livewire components → React)

CSS order: `../_shared/css-load-order.md` §4. Scripts: `../_shared/scripts.md` §1 (Patient has no panel-specific scripts).
