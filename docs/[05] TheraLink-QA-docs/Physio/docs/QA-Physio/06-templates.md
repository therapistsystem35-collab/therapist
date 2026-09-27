# Physio Panel — Page 6: Templates (Clinical Forms)

Static (admin) + Custom (therapist) clinical assessment forms; field types (text, textarea, number, date, dropdown, checkboxes, scale, section heading); read-only after submission.

## 🔒 Security

- Static templates are not editable by therapists — confirm this is enforced server-side (crafted request against a static template's field data), not just an absent edit button.
- Submitted forms become read-only — confirm a therapist cannot edit a `FormAnswer` after submission via a crafted request, even though the UI locks it.
- Confirm a therapist cannot access another therapist's custom template or another patient's submitted form by guessing/editing a `FormEntry`/`FormAnswer` ID.
- Scale field (e.g. 1–10 pain scale) — confirm server-side range validation, not just a client-side slider constraint, since a crafted submission could otherwise inject an out-of-range value.
- Confirm encrypted/sensitive free-text answers (if any clinical template field stores PHI-adjacent text) are never echoed in a log line or error message on validation failure.

## 🎨 UI

- Field-type rendering consistency — confirm each of the eight field types (short text, long text, number, date, dropdown, checkboxes, scale, section heading/divider) renders and behaves correctly both in the template *builder* (if reachable — see Logic Flow) and in the patient-facing *fill* form.
- Read-only submitted form — confirm the visual treatment clearly communicates "this is locked/historical" (greyed fields, no cursor, explicit "Submitted on [date]" label) rather than looking like an editable form that simply doesn't save.
- Long custom templates with many fields — confirm the fill-form UI doesn't become an unnavigable wall of inputs; consider whether section headings actually create visual grouping/anchors.
- Scale field UI — confirm the 1–10 (or whatever range) is clearly labeled with endpoints (e.g. "1 = no pain, 10 = worst pain") consistent with how pain is labeled elsewhere in the app (Cases & Sessions pain tracking).

## ⚡ Performance

- Confirm template list loading (static + custom combined) doesn't eagerly load every historical `FormEntry`/`FormAnswer` just to show the template metadata list — those are separate, potentially much larger datasets.
- Confirm submitting a form with many fields (e.g. 20+ across several sections) doesn't fire one write per field — should be a single transactional save of the full `FormEntry` + all `FormAnswer` rows.

## 🔀 Logic Flow

- Field-based custom template builder reachability — confirm whether a therapist-facing UI for building custom template fields actually exists and is reachable, or whether only the domain-level `TemplateService::createCustomTemplate()` supports it without any UI; this is an open, unconfirmed item — document exactly what you find, don't assume either way.
- Edit a custom template's fields after patients have already submitted forms from it — change a field (e.g. change a dropdown's options, or remove a field entirely), then view an old submission; confirm historical `FormAnswer` rows remain intact and correctly labeled, not corrupted or silently relabeled by the definition change.
- Delete a custom template that already has submissions — confirm this is blocked (referential integrity) or explicitly preserves historical submissions with a "template deleted" indicator, rather than cascading and destroying patient form history.
- A template's field list is edited to *remove* a field that already has answered data across many submissions — confirm old submissions still display the now-removed field's historical answer (since it belongs to the patient's record at that point in time), rather than that data becoming inaccessible or orphaned.
