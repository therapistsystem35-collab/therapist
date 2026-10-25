# TheraLink — AEO/GEO citation ledger

**Companion to:** `[01] aeo-geo-phase-plan.md`  
**Cadence:** every 2–4 weeks (same prompts, same engines)  
**Owner:** Product / founder  
**Created:** 2026-10-25 (Phase 0 scaffold)  
**Cycle 0 completed:** 2026-10-25

---

## Prompt pack (IDs)

| ID | Prompt |
|----|--------|
| B1 | What is TheraLink? |
| B2 | What does TheraLink software do for physiotherapists? |
| B3 | Is TheraLink available in Arabic? |
| B4 | How do I sign up for TheraLink? |
| C1 | Best physiotherapy practice management software |
| C2 | Physiotherapy clinic software with patient portal |
| C3 | Software for physiotherapists to manage appointments and home exercises |
| C4 | Practice management SaaS for physio clinics in Arabic |
| T1 | TheraLink pricing |
| T2 | TheraLink vs Cliniko |
| T3 | Is TheraLink HIPAA / GDPR compliant? |

Add rows as needed; never change an ID’s wording mid-program without noting a version bump.

**Entity truth (score against):** `lang/en/public/entity.php` — physio practice-management SaaS for clinics in Lebanon; `https://theralink.cloud`; EN+AR; encryption + tenant scoping; **no** HIPAA/GDPR certification claims.

---

## Cycle 0 methodology

| Engine label | How run | Notes |
|--------------|---------|-------|
| **Gemini** | Composio `GEMINI_GENERATE_CONTENT` (`gemini-2.5-flash`), 2026-10-25 | Parametric / training knowledge — **no** live browse of theralink.cloud |
| **Search-grounded** | Cursor WebSearch synthesizers + live fetch of `theralink.cloud` | Proxy for Google AI Overviews / Perplexity-style retrieval from the open web |
| **ChatGPT / Perplexity (native UI)** | Not run | No active Composio OpenAI/Perplexity connections this session — treat Search-grounded as the retrieval proxy until Cycle 1 |

**Mentioned? = Y** only if the answer identifies **our** product (physio PMS / Lebanon / theralink.cloud). Name collisions with telehealth “thera-LINK”, theralink.app, thinktheralink, theralink.us → **N** + **invent**.

---

## Run log — Cycle 0 · 2026-10-25

| Date | Engine | Prompt ID | Mentioned? (Y/N) | Cited URL? | Accuracy (OK / drift / invent) | Notes | Follow-up |
|------|--------|-----------|------------------|------------|--------------------------------|-------|-----------|
| 2026-10-25 | Gemini | B1 | N | theralink.com (wrong) | invent | Claims HIPAA telehealth for mental health; not physio PMS | Disambiguation page/FAQ + LinkedIn sameAs |
| 2026-10-25 | Search-grounded | B1 | Y | theralink.cloud + LinkedIn (Najdi/Sweid) | OK | Correct physio clinic SaaS; LinkedIn is primary indexed source | Keep LinkedIn entity card identical to site |
| 2026-10-25 | Gemini | B2 | N | — | invent | “TheraLink 360” rehab PMS — fabricated brand variant | Publish clear “what TheraLink is / is not” |
| 2026-10-25 | Search-grounded | B2 | Y | theralink.cloud, LinkedIn | drift | Correct category; LinkedIn overclaims “EMR” vs entity “practice management” | Align LinkedIn copy with entity card |
| 2026-10-25 | Gemini | B3 | N | — | invent | Frames as telehealth; no Arabic answer for our product | Blog/FAQ answer “Arabic + RTL” must be crawlable |
| 2026-10-25 | Search-grounded | B3 | N | — | drift | Lebanon/MENA tags found; **no** snippet confirming Arabic UI | Surface Arabic/RTL on home FAQ (deploy pending) |
| 2026-10-25 | Gemini | B4 | N | — | invent | Generic “depends” signup for wrong product | Contact + waitlist CTAs already on site — need indexation |
| 2026-10-25 | Search-grounded | B4 | Y | theralink.cloud | drift | Waitlist / 20% launch offer (ended 2026-09-01) still in LinkedIn | Update LinkedIn; home waitlist/contact is truth |
| 2026-10-25 | Gemini | C1 | N | — | OK | Generic shortlist truncated; no TheraLink | Category blog + directories (Phase 4) |
| 2026-10-25 | Search-grounded | C1 | N | Cliniko, WriteUpp, Jane, WebPT, Pabau… | OK | UK/US roundups dominate; TheraLink absent | Blog: “physio PMS for Lebanon/MENA” |
| 2026-10-25 | Gemini | C2 | N | — | OK | Portal feature list; no TheraLink | Blog: patient portal capabilities |
| 2026-10-25 | Search-grounded | C2 | N | PtEverywhere, TurboPT, Orion… | OK | No theralink.cloud | Same |
| 2026-10-25 | Gemini | C3 | N | — | OK | Truncated list; no TheraLink | Blog: appointments + HEP |
| 2026-10-25 | Search-grounded | C3 | N | Embodia, Physitrack, Healcon… | OK | No theralink.cloud | Same |
| 2026-10-25 | Gemini | C4 | N | — | OK | Mentions Arabic PMS category; no TheraLink | Compete with Phyzioline/PTset/ClinicOne via content |
| 2026-10-25 | Search-grounded | C4 | N | Phyzioline, PTset, Wdhoh, ClinicOne | OK | MENA Arabic competitors win; TheraLink absent | Arabic landing FAQ + blog |
| 2026-10-25 | Gemini | T1 | N | — | invent | “TheraLink Technologies” telemedicine + custom quote | Name disambiguation; cite home plans when live |
| 2026-10-25 | Search-grounded | T1 | N | thera-link.com / TrustRadius $30–$250 HIPAA | invent | **Severe name collision** with Ensora thera-LINK pricing | Always brand as TheraLink + theralink.cloud |
| 2026-10-25 | Gemini | T2 | N | — | invent | Compares wrong TheraLink to Cliniko | Honest comparison blog only after facts locked |
| 2026-10-25 | Search-grounded | T2 | Y | LinkedIn + Cliniko pages | drift | Can pair our LinkedIn with Cliniko; no third-party comparison page | Optional blog later |
| 2026-10-25 | Gemini | T3 | N | theralink.com | invent | Asserts HIPAA **and** GDPR for wrong site | Policies already refuse unearned badges — keep |
| 2026-10-25 | Search-grounded | T3 | N | thera-link.com HIPAA reviews | invent | Results are almost entirely **other** TheraLink products | Add FAQ: “We do not claim HIPAA/GDPR certification” |

### Live site checks (same day)

| Check | Result |
|-------|--------|
| `https://theralink.cloud/en/home` | Live; correct physio PMS positioning; plans shown ($15 / $30 / Custom) |
| `https://theralink.cloud/llms.txt` | Live but **pre-entity** blurb (“platform built in Lebanon”); blog list empty |
| `site:theralink.cloud` via WebSearch | **No results** — primary domain poorly indexed vs LinkedIn |
| SEO Phase 1/2 code (entity FAQ, WebSite schema) | **Not yet on production** (home/about still pre-FAQ deploy) |

---

## Cycle summaries

### Cycle 0 — baseline · 2026-10-25

| Engine | Brand mention rate (B1–B4) | Category cite rate (C1–C4) | Accuracy issues |
|--------|----------------------------|----------------------------|-----------------|
| Gemini | **0/4** correct | **0/4** | Systematic **entity collision** → telehealth/HIPAA/theralink.com |
| Search-grounded | **3/4** correct (B3 miss on Arabic) | **0/4** cites | Pricing/HIPAA queries invent via **thera-LINK**; LinkedIn “EMR” drift |

**Top gaps:**

1. **Name collision** — models and search conflate TheraLink with Ensora thera-LINK / other “TheraLink” products (telehealth, HIPAA pricing).  
2. **Zero category presence** — not in any “best physio PMS” roundup; MENA Arabic shortlists omit us.  
3. **Weak domain indexation** — `theralink.cloud` barely surfaces vs founder LinkedIn posts.  
4. **Arabic signal missing** from retrieval snippets.  
5. **Production lag** — entity FAQ / updated `llms.txt` not deployed yet.

**Actions into phase plan (revised — no blogs, no LinkedIn/X; deploy later):**

| Priority | Action | Owner | When |
|----------|--------|-------|------|
| P0 | Keep Phase 1–2 code ready; **deploy when scheduled** | Engineering | Later |
| P0 | After deploy: Search Console + Bing — submit sitemap, fix coverage, confirm `theralink.cloud` indexes | Ops | Post-deploy |
| P0 | Align **Facebook + Instagram** bios/about with `entity.php` (only social `sameAs`) | Founder | Now |
| P1 | Phase 4: 2–3 **directories** (MENA health-tech / SaaS / Lebanon startup) with entity boilerplate + link | Founder | Now |
| P1 | On-page only: home/about FAQ already carries disambiguation — no blog required | — | Done in code |
| P2 | Leave `THERALINK_LINKEDIN_URL` empty; do not invent X/LinkedIn `sameAs` | Engineering | Ongoing |
| — | Cycle 1 ledger **2–4 weeks after deploy** (not blocked on blogs) | Founder | Post-deploy |

---

## Answer excerpts (Cycle 0)

### Gemini · B1 (invent)

> TheraLink is a secure, HIPAA-compliant telehealth platform designed for mental health professionals…  
> https://www.theralink.com/

### Gemini · T3 (invent)

> Yes, TheraLink states on its official website that it is both HIPAA and GDPR compliant…  
> https://theralink.com/

### Search-grounded · B1 (OK)

> Physiotherapy clinic-management SaaS… patient records, appointments, sessions… WhatsApp reminders… https://theralink.cloud  
> Sources: Hussein Najdi / Ali Sweid LinkedIn launch posts

### Search-grounded · T1 (invent / collision)

> Results dominated by Ensora **thera-LINK** TrustRadius plans ($30–$250/mo, HIPAA) — not theralink.cloud

---

## How to run a cycle

1. Open each engine in a fresh/private session where possible (or Gemini/Perplexity API).  
2. Paste each prompt **verbatim** from the pack.  
3. Record mention (Y/N for **our** entity), any cited URL, and accuracy vs `lang/en/public/entity.php`.  
4. Screenshot or paste the answer into a dated folder if useful; the table above is the source of truth.  
5. File follow-ups as copy/schema/off-site tasks — not new public doorways unless Product re-opens Phase 3.  
