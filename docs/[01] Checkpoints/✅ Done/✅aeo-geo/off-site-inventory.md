# TheraLink — Off-site entity inventory (Phase 0)

**Date:** 2026-10-25  
**Companion to:** `[01] aeo-geo-phase-plan.md`  
**Constraint:** No new public marketing URLs in this pass — corpus = existing home/about/contact/policies + blog.

---

## Maintained profiles (on-site `sameAs` candidates)

| Surface | URL | Status | Notes |
|---------|-----|--------|-------|
| Facebook | `https://www.facebook.com/theralink.lb` | ✅ Default in `config/services.php` | Included in Organization `sameAs` |
| Instagram | `https://www.instagram.com/theralink.lb` | ✅ Default in `config/services.php` + footer | Included in Organization `sameAs` |
| LinkedIn company | — | ⛔ Skip | Product decision: no LinkedIn; leave `THERALINK_LINKEDIN_URL` empty |
| X / GitHub | — | ⛔ Skip | No X; do not invent `sameAs` |

---

## Directories / review / launch surfaces

| Surface | Status | Action |
|---------|--------|--------|
| Google Business / Maps (if applicable) | ⬜ Unknown | Inventory if TheraLink has a public listing; keep NAP consistent with entity card |
| Crunchbase / Product Hunt | ⬜ Likely missing | Create only with entity-card boilerplate + link to `theralink.cloud` |
| G2 / Capterra / local SaaS directories | ⬜ Premature until customers | Never fabricate reviews |
| Physiotherapy / health-tech associations (Lebanon / MENA) | ⬜ Gap | Pursue one solid mention over many thin guest posts |
| University / partner mentions | ⬜ Gap | Track inbound links in citation ledger when earned |

---

## Consistency checklist

When creating or updating any off-site profile, paste from `lang/en/public/entity.php` (AR intent from `lang/ar/public/entity.php`):

1. Product name: TheraLink  
2. One-line definition (`one_line`)  
3. Who it’s for / not for  
4. Primary URL: `https://theralink.cloud`  
5. Locales: English + Arabic  
6. Privacy posture: high-level only; link Policies — no invented certifications  

---

## Cycle 0 note (2026-10-25)

Search-grounded brand answers still cite older founder LinkedIn posts more than `theralink.cloud` HTML. With LinkedIn/X and blogs skipped, **indexation of theralink.cloud + FB/IG + directories** must carry GEO — expect slower category citation growth.

---

## Exit for this artifact

- [x] Gap list written  
- [ ] LinkedIn URL set in env when page exists  
- [ ] ≥ 3 high-quality external URLs (Phase 4 — ongoing)  
