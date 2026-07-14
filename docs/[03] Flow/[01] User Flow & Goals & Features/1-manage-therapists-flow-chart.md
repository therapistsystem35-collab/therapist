# 1. Manage therapists — Flow chart

Real admin user flow as nodes + lines (from code).  
View this file in a Markdown preview that supports Mermaid.

---

## Full chart (list + details)

```mermaid
flowchart TD
  Start([Admin authenticated]) --> Entry{Entry}
  Entry -->|People nav / Dashboard| List[Therapists list]
  Entry -->|encrypt profile id link| Details[Therapist details]

  List --> Filter[Search / Status / Plan / Ending]
  Filter -->|reset page| List

  List -->|Add therapist| CreateOpen[Open create modal]
  CreateOpen --> ClientVal{Client validation}
  ClientVal -->|fail| CreateOpen
  ClientVal -->|pass| ServerVal{Server: rules plan duration discount}
  ServerVal -->|fail| CreateFail[Danger toast modal stays]
  CreateFail --> CreateOpen
  ServerVal -->|pass| CreateAct[CreateTherapistAction]
  CreateAct -->|unique email/phone| CreateFail
  CreateAct -->|ok| PwdBlank{Password blank?}
  PwdBlank -->|yes| WA{Phone and not claimed?}
  WA -->|no| CreateOkBlank[Success created]
  WA -->|yes| WAsend[WhatsApp activation]
  WAsend -->|fail| CreateWarn[Warning created WA failed]
  WAsend -->|ok| CreateOkBlank
  PwdBlank -->|no| LoginReady[Set password portal_enabled login WA]
  LoginReady --> CreateOkPwd[Success created]
  CreateOkBlank --> List
  CreateOkPwd --> List
  CreateWarn --> List

  List -->|toggle Active| Toggle[ToggleTherapistStatus]
  Toggle -->|deactivate| Revoke[Revoke sessions]
  Toggle -->|activate or done| List
  Revoke --> List

  List -->|Delete confirm| DelGuard{Blocking related rows?}
  DelGuard -->|yes| DelBlock[Cannot delete toast]
  DelBlock --> List
  DelGuard -->|no| DelOk[Delete user cascade]
  DelOk --> List

  List -->|View / name| Enc[encrypt profile id]
  Enc --> Details

  Details -->|bad id| E404([404])
  Details --> DetActions[Details actions]

  DetActions -->|Edit| EditVal{Edit validation}
  EditVal -->|fail| DetActions
  EditVal -->|pass| EditSave[UpdateTherapist + optional password]
  EditSave --> Details

  DetActions -->|Resend activation| ResendElig{Phone + pending token + not claimed?}
  ResendElig -->|no| ResendHidden[Button hidden / no-op]
  ResendElig -->|yes| ResendRate{Under 1 per hour?}
  ResendRate -->|no| ResendLimit[Rate limit warning]
  ResendRate -->|yes| ResendWA[WhatsApp resend]
  ResendWA --> Details
  ResendLimit --> Details
  ResendHidden --> DetActions

  DetActions -->|Activate Deactivate| ToggleD[ToggleTherapistStatus]
  ToggleD --> Details

  DetActions -->|Assign plan| PlanVal{Active plan + duration + discount OK?}
  PlanVal -->|no| PlanFail[Danger toast]
  PlanVal -->|yes| PlanUsage{Usage fits plan limits?}
  PlanUsage -->|no| PlanFail
  PlanUsage -->|yes| PlanAssign[Cancel old Active + charge + reset ends_at from now]
  PlanAssign --> Details
  PlanFail --> Details

  DetActions -->|Add days| DaysVal{Days 1 to 1000?}
  DaysVal -->|no| Details
  DaysVal -->|yes| DaysExt[Extend from max now or current end]
  DaysExt --> Details

  DetActions -->|Add patient quota| QuotaVal{Amount 1 to 1000?}
  QuotaVal -->|no| Details
  QuotaVal -->|yes| QuotaAdd[max_patients plus N]
  QuotaAdd --> Details

  DetActions -->|Storage| StorView[View usage bar]
  StorView --> StorFlag{ADJUST_STORAGE_QUOTA_ENABLED?}
  StorFlag -->|false| StorBlocked[Adjust disabled later phase]
  StorFlag -->|true| StorAdj[Adjust quota 1024 to 102400 MB]
  StorBlocked --> Details
  StorAdj --> Details

  Details -->|Back| List
```

---

## Create only

```mermaid
flowchart LR
  A[Open modal] --> B{Client OK}
  B -->|no| A
  B -->|yes| C{Server OK}
  C -->|no| D[Fail toast]
  D --> A
  C -->|yes| E{Password blank}
  E -->|yes| F[Activation WA]
  E -->|no| G[Login-ready WA]
  F --> H[List refreshed]
  G --> H
```

---

## Delete only

```mermaid
flowchart LR
  A[Confirm delete] --> B{Related rows exist}
  B -->|patients appointments cases sessions templates forms exercises notifications reminders devices payments| C[Blocked]
  B -->|none| D[User deleted]
  C --> E[List]
  D --> E
```

---

## Assign plan only

```mermaid
flowchart LR
  A[Assign plan] --> B{Plan active + duration}
  B -->|no| X[Fail]
  B -->|yes| C{Discount if requested}
  C -->|invalid| X
  C -->|ok| D{Patients and storage fit}
  D -->|no| X
  D -->|yes| E[New Active sub + charge]
  E --> F[ends_at = now + months x 30d]
  F --> G[Apply plan caps]
```

---

## Legend

| Shape | Meaning |
|-------|---------|
| Rounded start | Auth / entry |
| Rectangle | Screen or action |
| Diamond | Condition from code |
| Stadium / circle end | Terminal (404) |

| Line label | Meaning |
|------------|---------|
| fail / no / pass / yes | Branch outcome |
| encrypt profile id | Details URL param |
