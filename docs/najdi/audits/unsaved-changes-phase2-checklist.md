# Phase 2 unsaved changes verification checklist

Date: 2026-10-17  
Scope: Physio Subjective Info, Health Profile, Case page, and Calendar only.

## Expected dialogs

- Page leave/tab change: title **You have unsaved changes**; body **Save them before leaving, or discard them.**; actions Save (when safely registered), Discard, Keep editing.
- Dirty modal close or dirty inline Cancel: title **Discard changes?**; body **What you entered in this window will be lost.**; actions Discard and Keep editing.
- Reload/tab close: browser-native `beforeunload` dialog.
- Edit then restore every field to its opening value: no warning.
- Successful save: no warning. Validation failure: warning remains active.

For each row, test at phone, iPad/touch, and desktop widths where the control is available. “N/A” means that exit does not exist for that surface (for example, an inline editor has no overlay).

## Flow 1: Subjective Info

Route: `/physio-dashboard/patients/subjective-info`

| Surface | Sidebar/link | Breadcrumb | Back | Reload | Tab switch | X | Overlay | Escape | Cancel/Discard | Revert | Save then leave | Failed save then leave |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Overview identity/contact form | Leave dialog, Save/Discard/Keep | Same | Same | Native | Leave dialog before Demographic | N/A | N/A | N/A | Existing Discard clears warning | No dialog | No dialog | Dialog remains |
| Demographic/social/clinical-note form | Leave dialog, Save/Discard/Keep | Same | Same | Native | Leave dialog before Overview | N/A | N/A | N/A | Existing Discard clears warning | No dialog | No dialog | Dialog remains |

Additional checks:

- Tab and section labels read “Demographic”, not “Dymographic”.
- Leave-dialog Save invokes the same existing method as the sticky bar and continues only after the existing success event.
- Leave-dialog Discard invokes the same existing discard method as the sticky bar.
- Fields already persisted by `updated()` do not independently register as dirty.

## Flow 2: Health Profile

Route: `/physio-dashboard/patients/medical-history`

| Surface | Sidebar/link | Breadcrumb | Back | Reload | Tab switch | X/overlay/Escape | Cancel | Revert | Save then leave | Failed save then leave |
|---|---|---|---|---|---|---|---|---|---|---|
| Chronic condition add row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Chronic condition edit row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Allergy add row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Allergy edit row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Rehabilitation add row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Rehabilitation edit row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Surgical-history add row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Surgical-history edit row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Chronic-medication add row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Chronic-medication edit row | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | No dialog | No dialog | Dialog remains |
| Document upload (file/category selected) | Leave dialog | Same | Same | Native | Leave dialog | N/A | Discard dialog | Restore category; file cannot be restored | No dialog | Dialog remains |

The Health Profile leave dialog intentionally has Discard and Keep editing only. Its add/edit methods live in separate nested Livewire islands and do not expose one safe generic save callback to the page-level coordinator.

## Flow 3: Case page

Route: `/physio-dashboard/patients/case`

For every modal row below, repeat: edit then sidebar link, breadcrumb, Back, reload, X, overlay, Escape, and Cancel; edit then revert; save then leave; cause validation failure then try to leave. Expected result is the page leave dialog for navigation, native dialog for reload, and discard dialog for every modal close path.

| Surface | Dirty source | Modal close guard | Leave Save available | Special verification |
|---|---|---|---|---|
| Edit case info | Any changed field | Yes | No | Existing successful close clears key |
| Notes | Notes text | Yes | No | Validation error stays dirty |
| Discharge summary | Summary text | Yes | No | Reverting full text is clean |
| Reason for referral | Referral fields | Yes | No | Shared patient-level referral form |
| Referral background | Background fields | Yes | No | Distinct key from referral modal |
| Activities | Any activity field | Yes | No | Existing transient draft behavior unchanged |
| Pain map | Point add, undo, or clear that differs from opening points | Yes | No | Save closes/cleans; read-only closed case never dirty |
| Assign template | Template/settings selection | Yes | No | Opening with defaults remains clean |
| Fill template | Deferred answer changes only | Yes | No | Per-answer SurveyJS saves do not mark dirty; successful final save cleans |
| New/log session | Session fields | Yes | No | Opening defaults remain clean |
| Edit session | Change from loaded session | Yes | No | Edit then restore is clean |
| Session treatment | Treatment textarea | Inline Cancel uses discard dialog | No | Success event cleans; validation failure does not dispatch it |
| Add session exercise | Exercise/dosage fields | Yes | No | Opening/select defaults remain clean until change |
| Edit session exercise row | Dosage/notes fields | Inline Cancel uses discard dialog | No | Successful morph removes/cleans editor |
| Session payment | Amount/date | Yes | No | Opening values remain clean |
| Upload case document | File/category | Yes | No | Selected file counts dirty; file is never stored as a draft |
| Case layout settings | Any layout toggle | Yes | No | Browser-local save behavior is unchanged |

Save is omitted from the Case-page leave dialog for these surfaces because no single safe cross-component save contract exists, several saves require client-side payload preparation, and triggering the wrong method could create a partial clinical record. Discard and Keep editing are provided as required by the fallback rule.

## Flow 4: Calendar

Routes: `/physio-dashboard/appointments` and the same shared booking component opened from `/physio-dashboard/patients/profile`.

| Surface | Sidebar/link | Breadcrumb | Back | Reload | X | Overlay | Escape | Cancel | Revert | Save then leave | Failed save then leave |
|---|---|---|---|---|---|---|---|---|---|---|---|
| New appointment | Leave dialog | Same | Same | Native | Discard dialog | Same | Same | Same | No dialog | No dialog | Dialog remains |
| Edit appointment | Leave dialog | Same | Same | Native | Discard dialog | Same | Same | Same | No dialog | No dialog | Dialog remains |
| New appointment from clicked slot | Clean initially | Same | Same | No native warning until edit | No dialog until edit | Same | Same | Same | No dialog | No dialog | Dialog remains after invalid edit |
| Shared booking modal from patient profile | Leave dialog | Same | Same | Native | Discard dialog | Same | Same | Same | No dialog | No dialog | Dialog remains |

Calendar drag/drop is excluded and must continue saving immediately without registering a dirty key.

The Calendar leave dialog intentionally has Discard and Keep editing only. Appointment submission assembles an Alpine payload and calls create/edit methods conditionally; no safe generic save callback was added. The patient-profile booking flow is covered automatically because it renders `AppointmentBookingModal` and the dirty key is declared inside that shared component.

## Regression checks

- Modals outside these four flows behave exactly as before because `dirty-key` is opt-in.
- `lockWhen` still blocks all closing while submitting and is independent of dirty state.
- Only real input/change events are compared with the opening snapshot; prefilled values alone are clean.
- No panel provider enables `unsavedChangesAlerts()`.
- No autosave, durable draft, migration, or database schema was added.
- Native browser history/SPA links continue after Discard, and after Subjective Info Save only when its success event arrives.
- Confirm dialogs are keyboard reachable, focus-trapped, scroll-locked, and usable by touch.

