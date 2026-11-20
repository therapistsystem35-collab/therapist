# Patient panel: security follow-ups

Written 2026-11-21 on `work/from-play`, from section 11.5 of `patient-panel-react-recon.md`. These were already present on this branch before the parity work. None of them was changed in this pass.

## 1. Booking ignores reports access status

A patient whose relationship is declined or still pending sees that therapist as bookable and can book. `BookingPortalRepository::visiblePatients` (`app/Domains/Booking/Repositories/BookingPortalRepository.php:27-35`) returns every visible patient row with no `reports_access_status` filter, and `BookingPortalService::bookableTherapists` / `offers()` (`app/Domains/Booking/Services/BookingPortalService.php:39-89`) build on it. The home grid hides declined relationships, but booking does not. **Smallest fix (once the intended rule is confirmed):** add `->where('reports_access_status', '!=', PatientReportsAccessStatus::Declined)` (or `= Approved`) in `visiblePatients`, with a test in `tests/Feature/Api/PatientBookingTest.php`.

## 2. A revoked guardian can still get an export download link

`PatientExportRequestPolicy::download` (`app/Domains/Exports/Policies/PatientExportRequestPolicy.php:22-37`) only checks that the viewer requested the export. A guardian whose access was later revoked or transferred (`TransferGuardianPortalAccessAction`, `RevokeGuardianAccessAction`) can still open `/patient-dashboard/exports/{exportRequest}/download` and get a fresh 5-minute link for a PDF they requested earlier. **Smallest fix:** in the policy, also require `PatientPortalRepository::userOwnsPatient($user, $exportRequest->patient_id)` (and Approved), with a test that revokes the guardian and then expects 403.

## 3. No per-request maintenance block on the patient panel and API

On `main` the panel stack had `BlockDuringMaintenance` (`PatientPanelProvider.php:76`). On this branch the patient routes (`routes/panels.php:108-109`, `routes/api.php:448-451`) and the web group in `bootstrap/app.php:89-96` do not include it. Maintenance is only checked at login (`LoginResponse.php:97-112`, `SpaController.php:146`), so a patient who is already signed in keeps working during maintenance. **Smallest fix:** add `BlockDuringMaintenance` to the patient panel route group and the patient API group (the physio and admin groups probably need the same check).

## 4. Changing the password does not end other sessions

`main` had Filament's `AuthenticateSession` in the panel stack, so other sessions were logged out after a password change. On this branch `/api/me/password` (`MePasswordController`) calls `UserService::updatePassword` (`app/Domains/Users/Services/UserService.php:23-30`), which only writes the hash. Nothing invalidates other sessions, and the web group has no `AuthenticateSession`. Physio has the same behaviour. **Smallest fix:** after a successful update in `MePasswordController`, call `Auth::logoutOtherDevices($request->input('password'))` (needs `AuthenticateSession` on the web group), or delete the user's other rows from the session store, the same way `GuardianPortalAccessTransferTest` does for transfers. Add a test that a second session is rejected after the change.
