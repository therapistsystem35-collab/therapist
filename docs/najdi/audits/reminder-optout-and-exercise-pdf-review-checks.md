# Pre-commit review checks: reminder opt-out and exercise PDF

Branch exercise-edit-bugs, HEAD 7d02fb7d, nothing committed. Each check was read directly from the working-tree diff.

## 1. Event and listener
Result: pass.
- ApplyPatientReminderPreferenceListener does not implement ShouldQueue. It is registered with Event::listen in AppServiceProvider and runs synchronously.
- It runs inside the DB::transaction of SetPatientAppointmentRemindersAction, not after commit. This is stronger than after commit: if cancel or re-arm throws, the transaction rolls back and the flag does not change. The toggle cannot show "on" while nothing was re-armed.
- The reminder jobs that arm() dispatches use the queue's after_commit setting (true in config/queue.php), so a rollback leaves no job behind.
- The listener returns the cancelled and re-armed counts on the event, and the Action writes them into the audit entry.
- Turning off is also safe independently, because send() checks the flag.

## 2. The send() gate
Result: pass, with one naming deviation.
- The predicate is `AppointmentReminderEligibility::patientAcceptsReminders(int $patientId)`, not sendsRemindersForPatient. It takes the patient id only and runs one query. A missing row or null value counts as enabled.
- Called exactly three times in AppointmentReminderService:
  - arm(): right after the feature gate returns, before the lockout check. Skips with no job id and audits reminder.skipped_patient_opted_out. Walk-ins (patient_id null) are not gated.
  - queueForFixedTimeBatch(): after the existing sent/job-id/status guards, before the send-instant is resolved. Same audit.
  - send(): after the `reminder_job_id !== $jobId` token check, before recipientResolver->resolve and before claimForSend. Clears the job id with clearJobIdIfMatches, audits, returns.
- Nothing else (activation, OTP, login, expiry, booking messages) was gated.

## 3. RearmTherapistUpcomingRemindersAction refactor
Result: pass. Read hunk by hunk.
- The private rearmReminder body moved verbatim into RearmAppointmentReminderAction::execute: clearJobIdUnlessClaimed, then findForExecution, then arm, then the same rearmed/in_flight_claim/not_due_now outcome decision.
- The three outcome constants moved to the new class and every use was updated. The skipped-counter keys in executeForTimezoneChange still use the same string values.
- AppointmentReminderWindow, the send instant resolver and the cutoff logic were not touched. The only edit in this file is the constructor dependency and the call sites.
- One behaviour change to know about, caused by the new arm() gate and not by the refactor: a settings or timezone re-arm for an opted-out patient now clears the job id, skips, writes a reminder.skipped_patient_opted_out audit row, and counts as not_due_now in the timezone-change summary. That is correct, but it adds one audit row per opted-out appointment per re-arm.

## 4. Unexpected files
Result: pass. Both are in scope for the "Reminders off" UI.
- PhysioPatientListRepository: one added line, the patients.appointment_reminders_enabled column in the select list. Nothing else changed.
- physio/icon.blade.php: two added mappings, bell and bell-slash. Nothing else changed.

## 5. PDF download
Result: pass, with two small notes.
- ExportResponse::streamPdf uses response()->streamDownload.
- Audit order: the audit entry is written inside ExportExerciseProgramAction::execute, after the PDF is built and before the streamed response is returned. So it is written before streaming starts. It is therefore also written if the browser drops the connection mid-stream, and it is not written on a 403 or on the cap error.
- Cap: the count is checked and ExerciseProgramTooLargeException is thrown before the ExerciseImageEmbedder is created and before any image bytes are read. The eager load of coverImageDocument only reads database rows, not R2.
- Note 1: the cap counts all assignments, including any whose exercise row is missing, which are dropped later. At most this refuses a program that would have fit.
- Note 2: the Livewire method checks ownership, case and session with the existing guards, and the action re-checks the full chain from the database and aborts 403 on any mismatch.

## Open items for the reviewer
- Confirm you are happy with the method name patientAcceptsReminders instead of sendsRemindersForPatient.
- The per-re-arm audit volume for opted-out patients (check 3).
- The Arabic spike PDF still needs a visual check, and the Alpine menu and confirm modal still need the jsdom harness (see the Phase 2 report).
