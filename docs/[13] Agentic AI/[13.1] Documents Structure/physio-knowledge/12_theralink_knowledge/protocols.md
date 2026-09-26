# TheraLink Protocols

**Status:** starter / product — **no clinic-approved protocols yet**  
**Use:** store TheraLink-specific, **therapist-signed** workflows (not textbook rehab phases)  
**Not for:** inventing post-op week charts, copying a surgeon’s PDF without approval, or substituting `04_rehabilitation/`  
**Siblings:** `04_rehabilitation/` and `06_clinical_guidelines/` are external/general. A protocol here is “this is how *we* run it in TheraLink.”  
**Later:** split into `protocols/` (`assessment.md`, `reassessment.md`, `return-to-activity.md`, named post-op files)  
**Review:** only add a protocol after a named physiotherapist (or clinical lead) approves it

If a protocol is not in the approved table below, the AI **must not** treat any week-by-week recipe as a TheraLink protocol. It may still use general rehab *principles* from folder 04 and reasoning from folder 10.

---

## Rule / principle

| Field | Content |
|---|---|
| **Rule / principle** | No unsigned protocol may be applied as if it were clinic law |
| **Clinical context** | Any request for “the protocol,” “week 6 post-op,” or a standard pathway |
| **Required patient information** | Procedure/condition, date, surgeon rules in the record, therapist-approved protocol ID if one exists |
| **Recommended action** | If no approved ID → say so; use reasoning + CPG framework + surgeon restrictions; mark the plan draft |
| **Exceptions** | None. A blog, Physiopedia page, or old course handout is not a TheraLink protocol |
| **Approval / source** | Product convention |
| **Version / date** | 0.1 / 2026-09-26 |
| **Status** | approved as a *meta-rule* only; **zero clinical protocols approved** |

---

## Approved protocols

| Protocol ID | Name | Population | Owner | Version | Date | Status |
|---|---|---|---|---|---|---|
| — | — | — | — | — | — | **none** |

When one exists, link the file and the card below.

---

## Protocol card (use this when a protocol is signed)

```
Protocol ID:
Name:
Population / indication:
When NOT to use:
Required inputs:
Steps / phases:          (only what the team actually approved)
Progression / exit criteria:
Regression / stop rules:
Reassessment points:
Handoff / referral:
Relationship to CPG:     (implements / adapts / stricter than [source])
Approval / source:
Version / date:
Status: approved
```

Do not paste a full external CPG and rename it a protocol. A protocol is **operational**: who does what, in this product, for this clinic.

---

## Intended slots (empty on purpose)

These are the protocol types the product is expected to grow. **Do not fill them until signed.**

### Assessment protocol

- When the AI / therapist should collect which blocks  
- Clinic “never skip” questions  
- Default comparable-sign choices  

*Status: not approved. Reasoning only: `10_clinical_reasoning/assessment-reasoning.md`, `02_assessments/`.*

### Reassessment protocol

- Default interval (session asterisk vs formal measure)  
- What must be recorded before a plan can be marked reviewed  

*Status: not approved. Reasoning only: `10_clinical_reasoning/reassessment.md`.*

### Return-to-activity protocol

- Work / sport / daily-life exit criteria the clinic will stand behind  
- Who may clear a jump  

*Status: not approved. Principles only: `04_rehabilitation/`, `10_clinical_reasoning/progression.md`.*

### Post-operative protocol

- Named procedures only, with surgeon-compatible gates  
- Never a generic “TKA week-by-week” invented from a CPG  

*Status: not approved. CPG *framework* (e.g. APTA TKA 2026) may inform a draft plan; it is not this clinic’s protocol until signed.*

---

## How the AI should speak when asked for a protocol

Allowed:

> There is no approved TheraLink protocol for this yet. I can propose a draft plan from the patient’s data, safety rules, and published guidelines. It needs your review.

Not allowed:

> Follow our ACL protocol: week 1… week 12…  
> (when no such row exists in the approved table)

---

## Still to add (therapist review)

- [ ] First signed assessment protocol  
- [ ] First signed reassessment protocol  
- [ ] First signed return-to-activity protocol  
- [ ] Any post-op protocol the clinic actually uses, with owner and date  
- [ ] Which published CPG each protocol implements or tightens  
