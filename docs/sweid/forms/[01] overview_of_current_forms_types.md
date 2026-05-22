Short answers
Question	Answer
Consistent flow?
Partially. Same ideas (Livewire + Page + validation + Action), but several different UI/submit patterns.
Consistent style?
No. At least 4–5 different form/modal design systems in use.
Should they be consistent?
Yes — your own workspace rule already says so (theralink-form-modal-pattern.mdc).
All Livewire vs all Filament Forms?
Neither “pure” option. Best fit for your app: custom Blade + Livewire + Alpine modals (not Filament Form:: schemas for these custom pages).
You are not using Filament’s built-in form builder (Forms\Components\TextInput, etc.) anywhere in app/Filament — forms are hand-written Blade + Livewire.

Form flow — what you actually have
Pattern A — Target pattern (Therapists create only)
This matches your documented standard:

Alpine: createModalOpen (instant open/close)
<x-form-modal> + form-modal.css + tm-* classes
Livewire: createData on the Page
JS: therapist-create-form.js → client validate → $wire.submitNewTherapist()
PHP: validate → DTO → CreateTherapistAction
Reference: Therapists.php + AddTherapist.blade.php

Pattern B — Livewire-owned modal (older)
PHP flag: $showAddPatientModal + @if in Blade
Open/close: wire:click → server round-trip to show modal
Submit: wire:submit="createPatient" (good)
Still uses Action on submit (good)
Example: PatientsList.php + physio/pages/patients.blade.php

Your rules say to avoid this for new modals (slower UX).

Pattern C — Vanilla JS modal open/close
openAddPlan() / closeAddPlan() in AddPlanJS.js
onclick="closeAddPlan()" on overlay
data-ap-open buttons
Submit still goes through Livewire/JS on the page, but modal visibility is not Alpine
Examples: Subscription plans (AddPlan.blade.php), Therapist edit (EditTherapistJS.js + EditTherapist.blade.php)

Your rules explicitly forbid this for new work.

Pattern D — Alpine + client-side form state (little/no wire:model on fields)
Form fields: x-model="form.name"
Submit: x-on:submit.prevent="saveExercise()" in JS
Server called from JS ($wire or fetch-style methods on the Page)
Examples: Physio exercise-form-modal.blade.php, Admin exercises.blade.php (create modal uses novalidate + Alpine)

Good for heavy client UX; different from therapist create (which syncs fields with Livewire).

Pattern E — Inline / page-embedded forms
wire:click="showAdd" toggles form on same page
Often inline style="" instead of shared CSS
Example: medical-history.blade.php, parts of patient folders

Same backend idea (Livewire method → Action), different presentation.

Pattern F — Settings / profile (big Livewire forms, not modals)
Many wire:model fields on the page
wire:submit or button methods
Custom CSS per page (settings.blade.php, profile.blade.php)
Fine for full-page forms; not the same as modal CRUD.

Flow consistency scorecard
Piece	Consistent?
State on Filament Page ($createData, $createForm, etc.)
Mostly yes
Submit → validate → DTO → Action
Often yes on newer features
Modal open/close
No (Alpine vs $showModal vs vanilla JS)
Submit trigger
No ($wire from JS vs wire:submit vs pure Alpine submit)
Per-field Livewire validation (updated + validateOnly)
Only on some pages (e.g. TherapistDetails, SystemSettings)
Client validator JS
Only some modals (therapist, plans, exercises each have their own JS file)
So: backend flow is trending consistent; UI/submit flow is not.

Form style — what you actually have
System	CSS / classes	Used on
tm-* + form-modal.css
tm-input, tm-section, <x-form-modal>
Therapists create (and edit markup uses tm-* but different shell)
physio-patients-*
patients.css
Physio patient create modal
plan-modal__*
plan-modal.css
Subscription plans add/edit
exercises-page__modal-* / exercise-modal
per-page CSS
Admin + physio exercises
Inline styles
style="..." on elements
Medical history, some older physio pages
Admin page shells
admin-dashboard.css, page-specific
Tables/toolbars around forms
Visual result: modals do not all look or behave the same, even when they do the same job (create entity).

Is it good to force one approach?
Yes, for modals and repeated CRUD — not because Filament Forms are “better,” but because your team already chose a standard and only part of the app follows it.

What I would not push as the default
Filament Form schemas on custom Pages — you deliberately use custom Blade for layout, Alpine modals, and DDD-friendly submit methods. Switching everything to Form::make() would be a large rewrite and fights your current architecture.

What I would standardize on (matches your rules)
For Admin + Physio create/edit modals:

Livewire — form array on Page, rules(), resetCreateForm(), submit method → DTO → Action
Alpine — open/close only (createModalOpen / editModalOpen)
Blade — <x-form-modal> + tm-* (no forked modal shells)
Submit — prefer wire:submit or documented JS gate + $wire.method() (pick one per modal; therapist create uses the latter)
HTML5 — required, pattern, etc. (no novalidate on new modals)
Dual validation — PHP authoritative; optional shared client helper where needed
For full-page forms (settings, long patient profile): keep Livewire + page CSS, but reuse tm-* inputs where possible so fields look the same.

Practical recommendation (priority order)
New forms → Therapists create pattern only (AddTherapist + form-modal rule).
Migrate when you touch a screen:
Physio patients modal: $showAddPatientModal → Alpine + <x-form-modal>
Subscription plans: drop openAddPlan() / data-ap-open → Alpine
Therapist edit: align with create (same modal shell; remove EditTherapistJS.js open/close)
Exercises: keep Alpine-heavy submit if needed, but restyle fields to tm-* for visual consistency
Stop adding new plan-modal__, physio-patients-modal, or inline-styled modals unless there is a strong reason.
Do not introduce Filament Form builder for these custom pages unless you want to redesign the whole Filament UX layer.
One-line mental model
Flow: Always Livewire Page + PHP validation + Action (you’re mostly there).
Modal UX: Standardize on Alpine open/close + <x-form-modal> (only Therapists create fully does this today).
Look: Standardize on tm-* + form-modal.css (only Therapists create fully does this today).
Filament Forms: Optional elsewhere; not what your app is built on now.
If you want this captured in docs like the other sweid files, say the word and we can add docs/sweid/form_consistency_audit.md in Agent mode.