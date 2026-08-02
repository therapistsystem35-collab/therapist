# Task 8 Templates UI Bugs Recon

Date: 2026-07-30

## Phase 2a reconciliation: what "shared therapist builder" actually refers to

### Every `normalizeCustomTemplateFields()` call site found

1. Admin templates create flow

File: `app/Filament/Admin/Pages/Templates.php`

```php
$fields = $this->createData['fields'] === []
    ? []
    : $this->templateService->normalizeCustomTemplateFields($this->createData['fields']);
```

Source lines: [app/Filament/Admin/Pages/Templates.php](/home/user/myproject/app/Filament/Admin/Pages/Templates.php:264)

Context: real admin-facing create submission, wired to `createTemplate()`, then `CreateAdminTemplateAction`.

2. Physio patient-area template builder

File: `app/Filament/Physio/Patients/Pages/PatientTemplates.php`

```php
$fields = app(ITemplateService::class)->normalizeCustomTemplateFields($this->newTemplate_fields);

app(CreateCustomTemplateAction::class)->execute(new CreateCustomTemplateData(
    therapistId: (int) auth()->id(),
    name: trim($this->newTemplate_name),
    description: $this->newTemplate_desc !== null && trim($this->newTemplate_desc) !== ''
        ? trim($this->newTemplate_desc)
        : null,
    level: $this->newTemplate_level,
    fields: $fields,
));
```

Source lines: [app/Filament/Physio/Patients/Pages/PatientTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientTemplates.php:150)

Context: real therapist-facing save path, wired to a Livewire action method `saveTemplate()`.

3. Non-runtime references only

- `app/Domains/Templates/Interface/Services/ITemplateService.php` declares the method.
- `app/Domains/Templates/Services/TemplateService.php` implements the method.
- `app/Domains/Templates/DTO/CreateAdminTemplateData.php` references it in a docblock.

These are not caller/UI sites.

### Is the non-admin call site real and reachable?

Yes, there is a different therapist-facing builder elsewhere in the app:

- The page class exists at `App\Filament\Physio\Patients\Pages\PatientTemplates`.
- It has slug `patient-templates`.
- It is discovered by the Physio Filament panel provider:

File: `app/Providers/Filament/PhysioPanelProvider.php`

```php
->discoverPages(in: app_path('Filament/Physio/Patients/Pages'), for: 'App\Filament\Physio\Patients\Pages')
```

Source lines: [app/Providers/Filament/PhysioPanelProvider.php](/home/user/myproject/app/Providers/Filament/PhysioPanelProvider.php:88)

- The page is therapist-gated and loads real template data:

```php
public static function canAccess(): bool
{
    return auth()->user()?->isPhysioTherapist() ?? false;
}
...
$this->myTemplates = app(ITemplateService::class)
    ->getAllCustomTemplates((int) auth()->id());
```

Source lines: [app/Filament/Physio/Patients/Pages/PatientTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientTemplates.php:53)

- It has real create/delete UI and tests exercising the Livewire component:

File: `tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php`

```php
Livewire::actingAs($user)
    ->test(PatientTemplates::class)
    ->set('newTemplate_name', 'Follow-up checklist')
    ...
    ->call('saveTemplate')
    ->assertHasNoErrors();
```

Source lines: [tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php](/home/user/myproject/tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php:17)

### Important nuance

Although the page is discovered and therefore routable under the Physio panel, it is also marked:

```php
protected static bool $shouldRegisterNavigation = false;
```

Source lines: [app/Filament/Physio/Patients/Pages/PatientTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientTemplates.php:24)

I did not find any in-app link or `getUrl()` reference pointing to this page. So this is not dead code, but it does appear to be an unlisted or indirectly reached therapist builder rather than the dedicated `/physio-dashboard/templates` management page.

### Explicit answer

Task 6's "shared with the therapist builder" claim was not purely hypothetical. There is a different, real therapist-facing builder in `PatientTemplates`, and it does call the shared normalization method during actual form submission.

However, it is not the same flow as `/physio-dashboard/templates`:

- `PatientTemplates` is a separate Physio patient-area page using a modal CRUD UI for the therapist's own custom templates only.
- `/physio-dashboard/templates` is a separate dedicated Templates page that is currently still mock data and mock builder UI.

So the current codebase contains two therapist template-management experiences with different implementation states:

- one real but unlisted patient-area builder
- one dedicated templates page that is still a mock shell

## Consolidation decision follow-up: can `PatientTemplates` be retired safely?

### Full reference sweep for `PatientTemplates`

Search terms checked:

- `PatientTemplates::class`
- `patient-templates`
- `PatientTemplates::getUrl(...)`
- route/url references to `/patient-templates`

### Hits found

1. Standalone page class itself

File: `app/Filament/Physio/Patients/Pages/PatientTemplates.php`

```php
protected static ?string $slug = 'patient-templates';
protected string $view = 'filament.physio.patients.patient-templates';
```

Source lines: [app/Filament/Physio/Patients/Pages/PatientTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientTemplates.php:22)

Classification: page definition itself, not an inbound dependency.

2. Standalone page Blade view itself

File: `resources/views/filament/physio/patients/patient-templates.blade.php`

This file contains the standalone page UI only (`My Assessment Templates`, create modal, view fields, delete flow).

Classification: page view itself, not an inbound dependency.

3. Test coverage for the standalone page

File: `tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php`

```php
Livewire::actingAs($user)
    ->test(PatientTemplates::class)
```

Source lines: [tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php](/home/user/myproject/tests/Feature/Filament/Physio/PatientTemplatesBuilderTest.php:17)

Classification: test-only dependency.

### What I did not find

I did not find any of the following anywhere else in the codebase:

- `PatientTemplates::getUrl(...)`
- any Blade `<a>` or button linking to the `patient-templates` slug
- any route helper/reference targeting `/patient-templates`
- any JS navigation reference to that page
- any patient-detail/case/session page opening or redirecting to `PatientTemplates`

### Patient-context check: is there still a real use case from patient/case/session screens?

Yes, patient-context screens do depend on templates as a feature, but not on `PatientTemplates` as a page.

Case/session detail pages use the assigned-template flow through the shared partials and concern:

File: `resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php`

```blade
<span class="pcd-btn__label">Assign Template</span>
```

Source lines: [resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assigned-templates-section.blade.php:10)

That button opens the assign modal, which sources templates from the active picker list:

File: `app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php`

```php
public function getAssignPickerTemplatesProperty(): array
{
    $available = app(ITemplateService::class)->getAvailableTemplates(
        $this->therapistUserId(),
        $this->templateAssignmentLevel()->value,
    );

    return array_merge(
        $available['system']->all(),
        $available['custom']->all(),
    );
}
```

Source lines: [app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php](/home/user/myproject/app/Filament/Physio/Patients/Concerns/ManagesAssignedTemplates.php:57)

The assign modal itself has only picker behavior:

File: `resources/views/filament/physio/patients/partials/assign-template-modal.blade.php`

```blade
<option value="">— Select template —</option>
@foreach ($this->assignPickerTemplates as $template)
    <option value="{{ $template->id }}">{{ $template->name }}</option>
@endforeach
```

Source lines: [resources/views/filament/physio/patients/partials/assign-template-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/assign-template-modal.blade.php:27)

### Recon conclusion on retirement safety

It is safe to retire `PatientTemplates` as a standalone page.

Reasons:

- I found no inbound UI link, route reference, or navigation path to it.
- The only concrete dependency is its feature test.
- Patient/case/session workflows already use a different template entry point: the assign-template picker fed by `ITemplateService::getAvailableTemplates()`, not the standalone page.

### Important nuance for Phase 2

I did not find any existing quick-create entry point from patient context into `PatientTemplates`.
So retiring the page should not break an existing button or route.

However, patient-context users still may benefit from a future shortcut into the consolidated `/physio-dashboard/templates` page if product wants "create while assigning" convenience. That would be a new enhancement, not a required migration for an existing dependency.

## Phase 3a: used-template edit behavior recon

### Current list-page behavior for a used custom template

The consolidated list only shows the `Edit` action when `canEditTemplate()` returns true:

File: `app/Filament/Physio/Pages/TemplatesList.php`

```php
public function canEditTemplate(Template $template): bool
{
    return $this->templateService->canEditCustomTemplate($template, (int) auth()->id());
}
```

Source lines: [app/Filament/Physio/Pages/TemplatesList.php](/home/user/myproject/app/Filament/Physio/Pages/TemplatesList.php:150)

`canEditCustomTemplate()` currently returns `false` as soon as the template has any answered data:

File: `app/Domains/Templates/Services/TemplateService.php`

```php
public function canEditCustomTemplate(Template $template, int $actingUserId): bool
{
    if ($template->type !== TemplateType::Custom) {
        return false;
    }

    if ((int) $template->user_id !== $actingUserId) {
        return false;
    }

    return ! $this->templateRepository->templateHasAnsweredData($template);
}
```

Source lines: [app/Domains/Templates/Services/TemplateService.php](/home/user/myproject/app/Domains/Templates/Services/TemplateService.php:200)

### What happens if a used custom template edit URL is hit directly?

The edit page mount repeats the same blanket guard and aborts with `403` if `canEditCustomTemplate()` is false:

File: `app/Filament/Physio/Templates/EditTemplate.php`

```php
if ($templateId > 0) {
    $template = $this->templateService->findVisibleToTherapist($templateId, (int) auth()->id());

    abort_unless(
        $template !== null && $this->templateService->canEditCustomTemplate($template, (int) auth()->id()),
        403,
    );

    $this->fillFromTemplate($template);
}
```

Source lines: [app/Filament/Physio/Templates/EditTemplate.php](/home/user/myproject/app/Filament/Physio/Templates/EditTemplate.php:71)

So for a used custom template:

- the `Edit` button does not appear on the list
- a direct hit to the edit URL is blocked with `403`

### What would `updateCustomTemplate()` do if reached?

The service method also blocks the update entirely through the same guard:

File: `app/Domains/Templates/Services/TemplateService.php`

```php
if (! $this->canEditCustomTemplate($template, $data->therapistId)) {
    throw ValidationException::withMessages([
        'template' => 'This template can no longer be edited.',
    ]);
}
```

Source lines: [app/Domains/Templates/Services/TemplateService.php](/home/user/myproject/app/Domains/Templates/Services/TemplateService.php:118)

If the guard were removed without any further change, the current implementation would be unsafe for used templates because it hard-deletes every existing field row before recreating the submitted set:

```php
foreach ($template->fields as $field) {
    $this->templateRepository->deleteField($field);
}

$this->persistFields($template->fresh(), $data->fields);
```

Source lines: [app/Domains/Templates/Services/TemplateService.php](/home/user/myproject/app/Domains/Templates/Services/TemplateService.php:132)

That would violate the locked rule for fields with answered data, because answered fields must be archived, not hard-deleted.

### Explicit answers

1. Can a therapist currently edit a used custom template's name/description?

No. Current behavior blocks editing entirely once any answered data exists, so even safe metadata-only edits to name/description are not allowed.

2. Should they be able to edit name/description?

This appears safe and product-consistent based on the task prompt's framing, because changing template metadata does not destroy historical answers. But this is a product/business rule decision rather than something the current code already enforces.

3. Can a therapist currently remove/change a field on a used template?

No in the current shipped implementation, because the entire edit flow is blocked before it opens. So the user cannot currently remove/change fields on used templates through the Physio UI.

4. Is the archive-on-used-field behavior implemented if used-template editing were opened up?

No. The current `updateCustomTemplate()` path would hard-delete all existing fields and recreate the submitted set, which is not safe for answered fields.

### Recon conclusion for Gate 3a

There is a real gap, but it is slightly different from "used templates are editable unsafely":

- current behavior is over-restrictive for used templates because it blocks even safe metadata edits
- current update internals are under-protective for used-template field mutations because they would hard-delete fields if we simply enabled used-template editing

### Proposed scoped fix

1. Split "used template metadata edit" from "used template field mutation".
2. Allow therapists to open/edit their own used custom templates for name/description changes.
3. Keep field mutation safe:
   - if a field on a used template has answered data and is omitted/changed via edit flow, archive the old field instead of deleting it
   - if a field has no answered data, real delete is still fine
4. Reuse existing `archived_at` on `template_fields`; no migration should be needed.
5. Keep this logic entirely in `TemplateService::updateCustomTemplate()` / related service methods, not in Livewire.

Implemented in the revised Phase 3a direction:

- metadata edits are now allowed for owned custom templates even when answered data exists
- field mutation on used templates is explicitly rejected with a validation error rather than silently ignored

I chose explicit rejection over silent ignore because it is safer against crafted requests and makes the lock understandable to both the UI and the tests while keeping the fix small.

## Scope checked

- Physio create route: `/physio-dashboard/templates/create`
- Physio list route: `/physio-dashboard/templates`
- Admin templates page for comparison
- Existing template delete/deactivate guard logic
- Existing schema support for deactivation

## Finding 1: Bug 1 is caused by hardcoded mock UI state in the Physio create flow

The Physio create page is not loading dynamic template state at all. It is a static mock Blade view plus a hardcoded frontend `questions` array.

### Exact offending code

File: `public/js/filament/filament/edit-template.js`

```js
var questions = [
    {
        id: 1,
        type: 'multiple_choice',
        title: 'Where is your pain located?',
        required: true,
        options: ['Shoulder', 'Back', 'Knee'],
    },
    {
        id: 2,
        type: 'pain_scale',
        title: 'Rate your pain level.',
        required: true,
        options: [],
    },
    {
        id: 3,
        type: 'paragraph',
        title: 'Describe your symptoms.',
        required: false,
        options: [],
    },
];
```

Source lines: [public/js/filament/filament/edit-template.js](/home/user/myproject/public/js/filament/filament/edit-template.js:71)

The Blade view itself is also hardcoded to a sample template instead of blank create-state:

File: `resources/views/filament/physio/templates/edit-template.blade.php`

```blade
<h2 class="template-title">Pain Assessment</h2>
...
<input id="template-name" type="text" value="Pain Assessment">
...
<textarea id="template-description" rows="3">Focused template for tracking pain location, intensity, and triggers.</textarea>
...
<span id="summary-total-questions">3 questions total</span>
<span id="summary-required-questions">2 required</span>
```

Source lines: [resources/views/filament/physio/templates/edit-template.blade.php](/home/user/myproject/resources/views/filament/physio/templates/edit-template.blade.php:26)

There is no `mount()` state, no Livewire form model, and no repository/service lookup in the page class. The page class only defines the route and title:

File: `app/Filament/Physio/Templates/EditTemplate.php`

```php
protected static ?string $slug = 'templates/create';
...
public function getTitle(): string
{
    return 'Create template';
}
```

Source lines: [app/Filament/Physio/Templates/EditTemplate.php](/home/user/myproject/app/Filament/Physio/Templates/EditTemplate.php:12)

### Recon conclusion

Bug 1 is not caused by seeding/factories/database defaults. It is caused by hardcoded mock/demo markup and JS in the Physio create page.

## Finding 2: Admin-side Templates create flow appears clean for this bug

The admin page initializes its create form with an empty fields array:

File: `app/Filament/Admin/Pages/Templates.php`

```php
public array $createData = [
    'owner_type' => 'admin',
    'therapist_user_id' => '',
    'name' => '',
    'desc' => '',
    'type' => '',
    'level' => '',
    'is_default' => '1',
    'fields' => [],
];
```

Source lines: [app/Filament/Admin/Pages/Templates.php](/home/user/myproject/app/Filament/Admin/Pages/Templates.php:48)

The same empty array is restored by `resetCreateForm()`:

```php
$this->createData = [
    'owner_type' => 'admin',
    'therapist_user_id' => '',
    'name' => '',
    'desc' => '',
    'type' => '',
    'level' => '',
    'is_default' => '1',
    'fields' => [],
];
```

Source lines: [app/Filament/Admin/Pages/Templates.php](/home/user/myproject/app/Filament/Admin/Pages/Templates.php:152)

### Recon conclusion

I did not find the 3 seeded questions on the admin-side create flow. This bug appears Physio-panel-only.

## Finding 3: The Physio Templates index truly has no delete/deactivate action

The Physio list page is also built on mock data, not live templates. The page class returns `DummyPhysioTemplateCatalog::all()`:

File: `app/Filament/Physio/Pages/TemplatesList.php`

```php
public function getDummyTemplates(): array
{
    return array_values(DummyPhysioTemplateCatalog::all());
}
```

Source lines: [app/Filament/Physio/Pages/TemplatesList.php](/home/user/myproject/app/Filament/Physio/Pages/TemplatesList.php:58)

The Blade view consumes that dummy data:

File: `resources/views/filament/physio/pages/templates.blade.php`

```blade
$templates = $this->getDummyTemplates();
```

Source lines: [resources/views/filament/physio/pages/templates.blade.php](/home/user/myproject/resources/views/filament/physio/pages/templates.blade.php:8)

Only three card actions are rendered:

```blade
<span class="pcd-btn__label">View</span>
...
<span class="pcd-btn__label">Edit</span>
...
<span class="pcd-btn__label">Preview</span>
```

Source lines: [resources/views/filament/physio/pages/templates.blade.php](/home/user/myproject/resources/views/filament/physio/pages/templates.blade.php:105)

I found no delete/deactivate action in this page class or view, and the view is not branching on permissions or ownership. So this is not a hidden action; it is missing entirely.

## Finding 4: The delete/deactivate business rule mostly already exists in the domain layer

There is already a repository-level answered-data check:

File: `app/Domains/Templates/Repositories/TemplateRepository.php`

```php
public function templateHasAnsweredData(Template|int $template): bool
{
    $templateId = $template instanceof Template ? (int) $template->id : $template;

    return FormAnswer::query()
        ->whereHas('templateField', fn ($query) => $query->where('template_id', $templateId))
        ->exists();
}
```

Source lines: [app/Domains/Templates/Repositories/TemplateRepository.php](/home/user/myproject/app/Domains/Templates/Repositories/TemplateRepository.php:87)

There is already a service-layer hard-delete guard:

File: `app/Domains/Templates/Services/TemplateService.php`

```php
public function deleteCustomTemplate(Template $template): void
{
    if ($template->type !== TemplateType::Custom) {
        throw new Exception('Cannot delete system templates.');
    }

    if ($this->templateRepository->templateHasAnsweredData($template)) {
        throw TemplateHasAnsweredDataException::hasAnsweredData();
    }

    $this->templateRepository->deleteTemplate($template);
}
```

Source lines: [app/Domains/Templates/Services/TemplateService.php](/home/user/myproject/app/Domains/Templates/Services/TemplateService.php:99)

There is already a service-layer deactivation path:

```php
public function deactivateTemplate(Template $template, int $actingUserId): void
{
    $actingUser = User::query()->findOrFail($actingUserId);

    $this->assertCanDeactivate($template, $actingUserId, $actingUser->isAdmin());

    $this->templateRepository->deactivateTemplate($template);
}
```

Source lines: [app/Domains/Templates/Services/TemplateService.php](/home/user/myproject/app/Domains/Templates/Services/TemplateService.php:112)

### Recon conclusion

The rule is already implemented in substance, but not in the exact API shape requested in the task brief. Phase 2 likely does not need net-new answered-data logic from scratch. It more likely needs:

- a public service method such as `canHardDelete(Template $template): bool` for UI branching
- an action/service entry point for therapist-side delete/deactivate with audit logging
- Physio pages converted off dummy/mock data onto real template records

## Finding 5: Schema support for deactivation already exists

There is already an `is_active` column on `templates`:

File: `database/migrations/2026_07_29_000002_add_template_active_and_field_archive_columns.php`

```php
Schema::table('templates', function (Blueprint $table): void {
    $table->boolean('is_active')->default(true)->after('level');
});
```

Source lines: [database/migrations/2026_07_29_000002_add_template_active_and_field_archive_columns.php](/home/user/myproject/database/migrations/2026_07_29_000002_add_template_active_and_field_archive_columns.php:13)

The `Template` model also exposes it as a cast and an `active()` scope:

File: `app/Domains/Templates/Models/Template.php`

```php
'is_active' => 'boolean',
...
public function scopeActive(Builder $query): Builder
{
    return $query->where('is_active', true);
}
```

Source lines: [app/Domains/Templates/Models/Template.php](/home/user/myproject/app/Domains/Templates/Models/Template.php:25)

### Recon conclusion

No migration is needed for the deactivation flag itself.

## Additional implementation notes for Phase 2

1. The Physio Templates area is currently still a mock UI shell.
2. Fixing Bug 2 minimally but correctly will require swapping the Physio list away from `DummyPhysioTemplateCatalog` and onto real `Template` records for the signed-in therapist.
3. Fixing Bug 1 minimally but correctly will require replacing the mock create page with real blank form state, not just deleting the JS seed array. The Blade view currently hardcodes the sample title/description/summary too.
4. I did not find any existing template-specific audit logging path yet. Phase 2 will need to thread template delete/deactivate through `AuditLogService` per the standing rule.

## Stop Gate 1 recommendation

Recommended fix approach after approval:

1. Replace the Physio mock create page with a real therapist-owned create/edit flow backed by domain services.
2. Replace the Physio dummy list with real therapist custom templates.
3. Add a UI branch for `Delete` versus `Deactivate` based on a public service method wrapping the existing answered-data rule.
4. Route delete/deactivate through service-layer methods that also write via `AuditLogService`.

Stopped here per Gate 1. No implementation changes made beyond this recon document.
