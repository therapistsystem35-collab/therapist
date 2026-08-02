# Recon: Patient Portal Session Report 404

**Date:** 2026-07-22  
**Scope:** Phase 1 read-only recon for patient portal session report inline-view 404. No application code changed.

## Summary

The 404 is caused by a contract mismatch inside the patient Case Detail blade:

- The patient panel inline-view and export routes now expect **EncryptedId-encoded** path segments and explicitly call `EncryptedId::decode()` before dispatching to the report service/controller.
- The Case Detail blade still generates both case and session report URLs with the **raw integer** IDs.
- When a patient clicks the session eye icon, `/patient-dashboard/view/session/2` reaches the registered route, but `EncryptedId::decode('2')` fails and aborts with **HTTP 404**.

This is **not** a missing-route 404. The route exists; the 404 is rendered by the route closure during decode failure.

## 1. Case inline-view link generation

The case inline-view link is built in [resources/views/filament/patient/pages/case-detail.blade.php](/home/user/myproject/resources/views/filament/patient/pages/case-detail.blade.php:81):

- `route('filament.patient.report.case.view', $injury->id)`

Current state:

- It passes the raw integer injury ID.
- It does **not** encrypt the path segment in the blade.

That means the user report about case inline view using an encrypted token does not match the current source tree. The current blade still emits raw integers for the case view link as well.

## 2. Session inline-view link generation

The session eye-icon link is built in [resources/views/filament/patient/pages/case-detail.blade.php](/home/user/myproject/resources/views/filament/patient/pages/case-detail.blade.php:142):

- `route('filament.patient.report.session.view', $session->id)`

Current state:

- It passes the raw integer session ID.
- This is the direct cause of `/patient-dashboard/view/session/2`.

Diagnosis:

- This matches scenario `2a` from the task: the row action passes a raw integer even though the route/controller path now expects an encrypted ID.

## 3. Route registration and parameter contract

Both inline view routes are registered in [app/Providers/Filament/PatientPanelProvider.php](/home/user/myproject/app/Providers/Filament/PatientPanelProvider.php:72):

- `GET /patient-dashboard/view/case/{injuryId}`
- `GET /patient-dashboard/view/session/{sessionId}`

Current handler contract:

- Both route closures accept `string` path params.
- Both immediately call `EncryptedId::decode(...)`.

Relevant lines:

- Case view: [PatientPanelProvider.php](/home/user/myproject/app/Providers/Filament/PatientPanelProvider.php:72)
- Session view: [PatientPanelProvider.php](/home/user/myproject/app/Providers/Filament/PatientPanelProvider.php:84)

Conclusion:

- Route registration is present for both `view/case` and `view/session`.
- There is no route-definition mismatch anymore; the route layer has already been migrated to encrypted path segments.
- The remaining mismatch is in the blade-generated URLs.

## 4. `IPatientReportViewService::getSessionReportForViewing()` contract

Service definition:

- Interface: `getSessionReportForViewing(int $sessionId, int $userId): array`
- Implementation: [app/Domains/PatientPortal/Services/PatientReportViewService.php](/home/user/myproject/app/Domains/PatientPortal/Services/PatientReportViewService.php:58)

Current state:

- The service expects a decoded integer session ID.
- It does **not** decrypt route values itself.
- The route layer is responsible for decrypting before calling the service.

This matches the current route contract correctly:

- Route param: encrypted string
- Route closure: `EncryptedId::decode($sessionId)`
- Service: decoded `int $sessionId`

So the bug is not in the service signature or type-casting.

## 5. Ownership guard status

The ownership guard remains enforced after decryption and should not be weakened:

- In the inline-view service, session ownership is enforced through session -> injury -> patient resolution and `userOwnsPatient(...)` in [PatientReportViewService.php](/home/user/myproject/app/Domains/PatientPortal/Services/PatientReportViewService.php:69).
- In the page mount, the patient can only open the Case Detail page for an owned injury because [app/Filament/Patient/Pages/CaseDetail.php](/home/user/myproject/app/Filament/Patient/Pages/CaseDetail.php:34) decodes the case ID, resolves the patient from the injury, and checks `IPatientPortalRepository::userOwnsPatient(...)`.

Important nuance:

- The inline session view route currently authorizes at the patient ownership level via session -> injury -> patient.
- It does **not** separately compare `session.injury_id === mounted CaseDetail.injuryId`, because this route is not a Livewire action on the mounted page; it is a standalone authenticated GET route.
- Fixing the URL encoding does not change or weaken any existing ownership behavior.

## 6. Download flow check

The download links in the same blade have the same raw-ID problem:

- Case download: [case-detail.blade.php](/home/user/myproject/resources/views/filament/patient/pages/case-detail.blade.php:92)
- Session download: [case-detail.blade.php](/home/user/myproject/resources/views/filament/patient/pages/case-detail.blade.php:153)

The export controller already expects encrypted path segments and decodes them:

- Case export decode: [app/Http/Controllers/Exports/PatientExportController.php](/home/user/myproject/app/Http/Controllers/Exports/PatientExportController.php:29)
- Session export decode: [app/Http/Controllers/Exports/PatientExportController.php](/home/user/myproject/app/Http/Controllers/Exports/PatientExportController.php:65)

Conclusion:

- The download flow has the same blade-to-route mismatch.
- Per task instructions, this should be reported separately and not changed unless explicitly approved after recon.

## 7. Reproduction status

Attempted local reproduction paths:

- Host `php artisan ...` execution: unavailable because `php` is not installed on the host shell in this session.
- `docker compose ...`: blocked by the sandbox with `cannot join mount namespace of pid 1: Operation not permitted`.

Even without live container execution, the runtime failure mode is explicit from code:

- `GET /patient-dashboard/view/session/2` matches the registered route.
- The route closure calls `EncryptedId::decode('2')`.
- [app/Core/Support/EncryptedId.php](/home/user/myproject/app/Core/Support/EncryptedId.php:16) catches `DecryptException` and immediately `abort(404)`.

So the expected runtime outcome is:

- Registered route hit
- Decrypt failure
- Controller/closure-level 404 response
- Not a route-not-found 404

No specific Laravel log line could be captured from this session because Docker execution is blocked here and the host lacks PHP.

## Root Cause

`resources/views/filament/patient/pages/case-detail.blade.php` still builds patient report view/download URLs with raw integer IDs, while `PatientPanelProvider::authenticatedRoutes()` and `PatientExportController` now require EncryptedId-encoded path segments and abort 404 on decode failure.

## Proposed minimal fix

Update the patient Case Detail report links to pass `EncryptedId::encode(...)` for the session inline-view URL so it matches the existing route/service contract; separately note that the case/session download links and case inline-view link have the same mismatch and need explicit approval if they should be changed in the same pass.
