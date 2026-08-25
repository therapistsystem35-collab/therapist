# Activation Link URL Doubling Recon

**Date:** 2026-08-25  
**Phase:** Read-only recon only. No runtime code changes implemented.

## Executive Summary

- The current PHP activation send path is built around **full activation URLs**, not raw tokens.
- `AccountActivationService::issueActivationUrl()` returns `url('/activate/'.$plainToken)` at [app/Domains/PatientPortal/Services/AccountActivationService.php](app/Domains/PatientPortal/Services/AccountActivationService.php:125).
- Both patient and therapist WhatsApp activation flows pass that full URL directly into Twilio content variable `{{1}}` through `ActivationWhatsAppVariables::fromActivationUrl()`.
- The codebase itself documents this expectation in [app/Domains/Automation/Support/ActivationWhatsAppVariables.php](app/Domains/Automation/Support/ActivationWhatsAppVariables.php:8) and locks it in with tests such as [tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php](tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php:154) and [tests/Feature/Auth/UnifiedActivationLifecycleTest.php](tests/Feature/Auth/UnifiedActivationLifecycleTest.php:200).
- The newly updated env comments now describe `copy_account_activation_link` as **token-only** (`{{1}} = token`) in [`.env.example`](.env.example:126) and [`env/.env.example`](env/.env.example:126). That is the opposite of the current PHP contract.
- If the Twilio template button is indeed configured as `https://theralink.cloud/activate/{{1}}` and PHP supplies `https://theralink.cloud/activate/{token}` as `{{1}}`, the resulting doubled URL `.../activate/https://theralink.cloud/activate/{token}` is fully explained by the current code.

## 1. Full Call Chain for Activation WhatsApp

### Patient activation path

1. Manual/admin/physio patient activation send starts in [app/Domains/PatientPortal/Actions/SendPatientActivationAction.php](app/Domains/PatientPortal/Actions/SendPatientActivationAction.php:49), which records phone/rate-limit state, marks portal enabled, and dispatches `PatientPortalAccountCreated`.
2. `PatientPortalAccountCreated` is explicitly documented as the event whose listener "issues an activation link and sends it via WhatsApp" in [app/Domains/PatientPortal/Events/PatientPortalAccountCreated.php](app/Domains/PatientPortal/Events/PatientPortalAccountCreated.php:11).
3. The listener [app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php](app/Domains/PatientPortal/Listeners/SendActivationMessageListener.php:24) calls `SendPatientActivationMessageAction::execute($event->patientUser)`.
4. [app/Domains/Automation/Actions/SendPatientActivationMessageAction.php](app/Domains/Automation/Actions/SendPatientActivationMessageAction.php:36) calls `AccountActivationService::issueActivationUrl($patient)` and then passes the return value into `NotificationDispatcher::sendActivationMessage($patient, $activationUrl)`.
5. [app/Domains/Automation/Services/NotificationDispatcher.php](app/Domains/Automation/Services/NotificationDispatcher.php:58) sends `MessageData` with:
   - `variables: ActivationWhatsAppVariables::fromActivationUrl($activationUrl)`
   - `contentSid: ActivationWhatsAppVariables::activationTemplateSid()`
6. [app/Domains/Automation/Support/ActivationWhatsAppVariables.php](app/Domains/Automation/Support/ActivationWhatsAppVariables.php:17) maps that value directly to `['1' => $activationUrl]`.
7. [app/Domains/Automation/Channels/WhatsAppChannel.php](app/Domains/Automation/Channels/WhatsAppChannel.php:41) passes `contentSid` and JSON-encoded `contentVariables` to the Twilio client.

### Therapist activation path

1. Therapist account creation triggers [app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php](app/Domains/Therapists/Listeners/SendTherapistActivationMessageListener.php:37).
2. That listener calls [app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php](app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:40).
3. `SendTherapistActivationMessageAction` also calls `AccountActivationService::issueActivationUrl($user)`.
4. It then sends `MessageData` with:
   - `variables: ActivationWhatsAppVariables::fromActivationUrl($activationUrl)` at [app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php](app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:55)
   - `contentSid: ActivationWhatsAppVariables::activationTemplateSid()` at [app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php](app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:56)

## 2. Exact Current Behavior

### Source of the URL

- `AccountActivationService::issueActivationUrl()` creates the token row and returns a **full absolute URL**:

```php
return url('/activate/'.$plainToken);
```

Source: [app/Domains/PatientPortal/Services/AccountActivationService.php](app/Domains/PatientPortal/Services/AccountActivationService.php:114)

### What gets sent to Twilio

- `ActivationWhatsAppVariables::fromActivationUrl()` returns:

```php
['1' => $activationUrl]
```

Source: [app/Domains/Automation/Support/ActivationWhatsAppVariables.php](app/Domains/Automation/Support/ActivationWhatsAppVariables.php:17)

- The same file contains an explicit contract comment:

> Twilio activation templates use variable `{{1}}` as the full activation URL

Source: [app/Domains/Automation/Support/ActivationWhatsAppVariables.php](app/Domains/Automation/Support/ActivationWhatsAppVariables.php:8)

- `NotificationDispatcher` passes that variable array directly into `MessageData` at [app/Domains/Automation/Services/NotificationDispatcher.php](app/Domains/Automation/Services/NotificationDispatcher.php:58).
- `WhatsAppChannel` serializes `contentVariables` unchanged and submits them to Twilio at [app/Domains/Automation/Channels/WhatsAppChannel.php](app/Domains/Automation/Channels/WhatsAppChannel.php:46).

### Resulting doubling condition

If the Twilio template `copy_account_activation_link` button URL is configured as:

```text
https://theralink.cloud/activate/{{1}}
```

and PHP sends:

```text
{{1}} = https://theralink.cloud/activate/{token}
```

then the final button URL becomes:

```text
https://theralink.cloud/activate/https://theralink.cloud/activate/{token}
```

which matches the reported production failure.

## 3. Template Contract: Confirmed vs Unconfirmed

### Confirmed from local code

- Current PHP code expects `{{1}}` to be the **full activation URL**.
- Existing tests also expect a full URL, not a bare token.

### Confirmed from current repo env comments

- The activation template comment was recently changed to:

```text
# copy_account_activation_link — shared by patient + therapist no-password onboarding (variable {{1}} = token)
```

Sources:
- [`.env.example`](.env.example:126)
- [`env/.env.example`](env/.env.example:126)

That comment conflicts with the current PHP behavior and with the existing activation-variable helper comment/tests.

### Unconfirmed from local workspace

- The Twilio console/button configuration itself is **not directly verifiable from this workspace**.
- The statement that template `copy_account_activation_link` has button URL `https://theralink.cloud/activate/{{1}}` comes from the task context, not from a local file.

## 4. Every Current `issueActivationUrl()` Consumer

### Production/runtime send paths

These are the only runtime call sites found in `app/`:

1. [app/Domains/Automation/Actions/SendPatientActivationMessageAction.php](app/Domains/Automation/Actions/SendPatientActivationMessageAction.php:36)  
   Effect: patient/guardian WhatsApp activation path receives full URL.
2. [app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php](app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:40)  
   Effect: therapist WhatsApp activation path receives full URL.

### Non-send/test consumers

Additional uses are test- or activation-page-related, where a full URL is currently correct/useful:

- [tests/Feature/Auth/TurnstileMissingTokenRateTest.php](tests/Feature/Auth/TurnstileMissingTokenRateTest.php:228)
- [tests/Feature/Auth/TurnstileEnforcementTest.php](tests/Feature/Auth/TurnstileEnforcementTest.php:245)
- [tests/Feature/Domains/Batch5ValidationFixesTest.php](tests/Feature/Domains/Batch5ValidationFixesTest.php:124)
- [tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php](tests/Feature/Domains/PatientPortal/PatientActivationLinkTest.php:170)

These tests issue a URL and then extract/use its token or request it directly. A change to `issueActivationUrl()` itself from full URL to token-only would ripple into non-WhatsApp call sites and contract docs/tests.

## 5. Other Related `/activate/` Construction Patterns

Search results found only one production builder of the full activation URL:

- [app/Domains/PatientPortal/Services/AccountActivationService.php](app/Domains/PatientPortal/Services/AccountActivationService.php:125)

No separate production helper was found that builds a token-only activation variable for Twilio activation sends.

Search results for the activation template SID path confirm the same activation-template wiring is reused in both patient and therapist flows:

- [config/services.php](config/services.php:43)
- [app/Domains/Automation/Support/ActivationWhatsAppVariables.php](app/Domains/Automation/Support/ActivationWhatsAppVariables.php:22)
- [app/Domains/Automation/Services/NotificationDispatcher.php](app/Domains/Automation/Services/NotificationDispatcher.php:61)
- [app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php](app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:55)
- [app/Domains/Automation/Channels/WhatsAppChannel.php](app/Domains/Automation/Channels/WhatsAppChannel.php:36)

## 6. Existing Test Coverage

### Tests that currently lock in full-URL behavior

1. [tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php](tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php:151)  
   Sends `variables: ['1' => 'https://theralink.test/activate/token']` and asserts Twilio receives:
   ```json
   {"1":"https:\/\/theralink.test\/activate\/token"}
   ```

2. [tests/Feature/Auth/UnifiedActivationLifecycleTest.php](tests/Feature/Auth/UnifiedActivationLifecycleTest.php:183)  
   Asserts activation WhatsApp sends with:
   - `contentSid = HX_ACTIVATION_TEMPLATE`
   - `variables['1']` containing `/activate/`
   - `variables['1']` containing `http`

3. [app/Domains/PatientPortal/Interface/Services/IAccountActivationService.php](app/Domains/PatientPortal/Interface/Services/IAccountActivationService.php:18)  
   The interface docblock states `issueActivationUrl()` returns the **full activation URL**.

### Coverage gaps

- No dedicated test currently asserts the activation template expects **token-only** variables.
- No test currently asserts button URL composition for the Twilio console template itself; that part lives outside the repo.

## 7. Exact Lines Most Likely Causing the Doubling

Primary chain:

1. Full URL creation: [app/Domains/PatientPortal/Services/AccountActivationService.php](app/Domains/PatientPortal/Services/AccountActivationService.php:125)
2. Variable mapping to `{{1}}`: [app/Domains/Automation/Support/ActivationWhatsAppVariables.php](app/Domains/Automation/Support/ActivationWhatsAppVariables.php:19)
3. Patient activation Twilio send path: [app/Domains/Automation/Services/NotificationDispatcher.php](app/Domains/Automation/Services/NotificationDispatcher.php:61)
4. Therapist activation Twilio send path: [app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php](app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php:55)
5. Twilio submission: [app/Domains/Automation/Channels/WhatsAppChannel.php](app/Domains/Automation/Channels/WhatsAppChannel.php:46)

## 8. Affected Call Sites

If the template really expects token-only `{{1}}`, both of these production flows are affected:

1. Patient / guardian portal activation WhatsApp
2. Therapist account activation WhatsApp

Because both reuse the same helper and same template SID lookup, a fix must account for both paths together.

## 9. Recommended Fix

### Recommendation

Prefer a **code-side fix for activation-template variables** rather than changing `AccountActivationService::issueActivationUrl()` globally.

### Reasoning

- `issueActivationUrl()` is a broader contract today:
  - interface docs say it returns a full URL
  - tests use it as a full URL
  - non-WhatsApp callers/tests already depend on that shape
- The bug appears to be specifically at the **Twilio activation template variable contract**, not token issuance itself.
- A targeted fix can preserve the existing activation URL API while changing only what gets placed into `{{1}}` for the `copy_account_activation_link` template.

### Safest Phase 2 direction

If Twilio template `copy_account_activation_link` is confirmed to use button URL:

```text
https://theralink.cloud/activate/{{1}}
```

then the safest implementation direction is:

1. Keep `AccountActivationService::issueActivationUrl()` returning a full URL.
2. Introduce an activation-template-specific variable builder that extracts the token portion for `{{1}}`.
3. Update both patient and therapist activation send paths to use that token-only builder.
4. Update tests/comments that currently assert full URL in activation template variable `{{1}}`.

### Alternative

Changing the Twilio template button to use `{{1}}` directly as the full URL would also resolve the doubling, but that pushes correctness into external console configuration and leaves the repo with mixed/template-sensitive behavior that is currently undocumented and already contradicted by env comments.

## 10. Stop Gate

Phase 1 recon is complete. No implementation has been made.  
Wait for explicit approval before Phase 2.
