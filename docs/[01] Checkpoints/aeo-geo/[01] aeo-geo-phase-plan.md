# TheraLink — AEO & GEO phase plan

**Date:** 2026-09-19  
**Type:** Strategy + phased remediation tracker (⬜ todo · 🟡 in progress · ✅ done · ⛔ skip / low ROI)  
**Scope:** Public marketing surface + off-site authority that makes TheraLink **extractable and citable** in answer engines and generative engines.  
**Out of scope:** Panel UI redesign, clinical product features, “Ask ChatGPT/Gemini/Claude” footer buttons (UX only — not an AEO/GEO lever).  
**Authority:** Classic SEO fundamentals still apply. AEO/GEO **build on** crawlable, fast, factual pages — they do not replace them.

---

## 0. Definitions (how we use the terms)

| Term | Meaning here | Surfaces |
|------|----------------|----------|
| **SEO** | Rank and get clicked in classic search results | Google/Bing blue links |
| **AEO** | Be the **extractable answer** across answer surfaces | Featured snippets, People Also Ask, voice, Google AI Overviews / AI Mode, Bing Copilot answers |
| **GEO** | Be **mentioned and cited** inside generative answers | ChatGPT (with browsing/search), Perplexity, Claude (with web), Gemini, Copilot |

**Rule of thumb**

```
SEO foundation → AEO extractability → GEO citations via authority + consistency
```

Footer “open ChatGPT with a prompt” links help **one visitor’s session**. They do **not** improve AEO/GEO for other users. Do not schedule them as a phase in this program.

---

## 1. Verdict (current baseline)

TheraLink already has a **usable public SEO base**, not a greenfield problem:

| Asset | Status | Where |
|-------|--------|--------|
| Locale URLs (`/en/*`, `/ar/*`) + `hreflang` | ✅ | Public routes + page heads + `public/sitemap.xml` |
| Canonical + meta description + OG/Twitter | ✅ | `home` / `about` / `contact` / `policies` |
| `robots.txt` (panels blocked; public allowed) | ✅ | `public/robots.txt` — includes GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended |
| Sitemap | ✅ | `public/sitemap.xml` → `https://theralink.cloud/sitemap.xml` |
| Organization JSON-LD | ✅ | `resources/views/public/partials/organization-json-ld.blade.php` |
| SoftwareApplication JSON-LD | ✅ | Home |
| FAQPage JSON-LD | ✅ | Home FAQ section |
| Site verification hooks | ✅ | Google + Bing partials |
| Public page set | ⚠️ Thin | Only **home, about, contact, policies** — few citable topic pages |
| Off-site entity / reviews / directories | ⚠️ Likely weak | Must inventory in Phase 0 |
| Answer-first copy / entity glossary | ⚠️ Partial | Hero + FAQ exist; no dedicated “what is / for whom / vs alternatives” corpus |
| Citation measurement | ⬜ Missing | No prompt ledger yet |

**Net:** Win AEO/GEO by **widening citable public content**, **locking entity facts**, **earning third-party mentions**, and **measuring citations** — not by more schema gadgets or AI chat buttons.

---

## 2. Goals & success metrics

### 2.1 Product goals

1. When a physiotherapist asks an AI: *“best physiotherapy practice management software for [region]”* / *“what is TheraLink”* / *“software for physio clinics with patient portal”* — TheraLink is **named accurately** (and ideally **linked/cited**).
2. Brand facts (name, what it is, who it’s for, locales, pricing posture, privacy stance) stay **identical** across site + profiles.
3. Public pages remain **thin UI / fat facts** — no clinical data, no panel chrome, no spammy doorway pages.

### 2.2 North-star metrics (track monthly)

| Metric | How | Target (90 days after Phase 3) |
|--------|-----|--------------------------------|
| **Brand mention rate** | Fixed prompt set run on ChatGPT / Perplexity / Gemini / AI Overviews | Rising trend; ≥ 40% of brand prompts mention TheraLink correctly |
| **Citation rate when present** | Of answers that discuss the category, % that cite theralink.cloud | Rising; log URL + snippet |
| **Correctness rate** | % of AI answers with **no** invented features/pricing | ≥ 90% on brand prompts |
| **Organic branded + category queries** | Search Console | Steady growth (secondary) |
| **Waitlist / contact from organic** | Analytics UTM + referrer | Directional only |

### 2.3 Citation ledger (required artifact)

Maintain `docs/[01] Checkpoints/aeo-geo/citation-ledger.md` (create in Phase 0):

| Date | Engine | Prompt ID | Mentioned? | Cited URL? | Accuracy notes | Action |
|------|--------|-----------|------------|------------|----------------|--------|

Run the **same** prompt set every 2–4 weeks. One-off checks are noise.

---

## 3. Non-goals / anti-patterns

| Do | Don’t |
|----|--------|
| Answer-first HTML that a model can lift in 1–3 sentences | Keyword stuffing or AI-generated fluff walls |
| Schema that **matches visible content** | Schema-only “FAQ” blocks users never see |
| Earn real reviews / directory / press mentions | Fake review farms, private blog networks |
| Allow AI crawlers on **public** pages only | Open dashboards / Livewire / auth to bots |
| Refresh facts when product changes | Stale pricing/features that models then hallucinate around |
| Optional `llms.txt` as a **nice summary** | Rely on `llms.txt` as a ranking/citation hack (weak/no evidence mid-2026) |
| — | “Ask ChatGPT about us” as an AEO phase |

**Clinical / legal:** Public GEO content must never expose patient data, therapist tenant data, or overclaim medical outcomes. Prefer practice-ops language (“scheduling, records, portals”) over clinical efficacy claims.

---

## 4. Entity canon (lock once, reuse everywhere)

Create and maintain a single **entity card** (Phase 1). Every public page, schema, LinkedIn, directories, and press kit must match it.

Suggested fields:

| Field | Example shape (fill with real facts) |
|-------|--------------------------------------|
| Legal / product name | TheraLink |
| One-line definition | Physiotherapy practice-management SaaS for therapists and their patients |
| Who it’s for | Physiotherapists / clinics; patients via portal |
| Core capabilities | Cases & sessions, appointments, exercises, docs/exports, billing/subscriptions, reminders, EN+AR |
| Not for | Generic EMR claims you don’t support; hospitals if not true |
| Primary URL | `https://theralink.cloud` |
| Locales | English, Arabic |
| Contact | Public contact + waitlist paths |
| Trust | Encryption of clinical data, tenant scoping (high-level only) |
| sameAs | Official social / store / directory URLs only |

**Guard:** One owner updates the entity card; public copy and JSON-LD pull from lang keys / config — no free-form drift.

---

## 5. Target question clusters (content map)

Build pages/sections that answer how buyers and AIs actually ask:

### Cluster A — Brand

- What is TheraLink?
- Who makes TheraLink / where is it based?
- Is TheraLink available in Arabic?
- How do I contact / join the waitlist?

### Cluster B — Category

- What is physiotherapy practice management software?
- Patient portal for physiotherapy clinics — what should it include?
- How do physio clinics manage appointments, cases, and home exercises?

### Cluster C — Comparison / fit (honest, non-spammy)

- TheraLink vs generic clinic software / vs paper workflows (criteria tables, not smear pages)
- Who TheraLink is **not** for

### Cluster D — Trust / compliance (high-level)

- How TheraLink handles clinical data privacy (point to `/policies`, no security theater)

### Cluster E — Locale / market

- Physiotherapy software for Arabic-speaking practices
- Practice software for [your launch markets] (only if you can support claims)

Each cluster needs **at least one crawlable URL** with an answer-first lead, clear H2 questions, and visible last-updated where facts can change.

---

## 6. Phase tracker

| Phase | Name | Depends on | Status | Outcome |
|------:|------|------------|--------|---------|
| 0 | Baseline audit + citation ledger | — | ⬜ | Honest map of gaps + first prompt scores |
| 1 | Entity lock + on-page extractability | 0 | ⬜ | Canon facts; home/about answer-first |
| 2 | Technical AEO hygiene | 0 | ⬜ | Crawl, schema validate, CWV, index |
| 3 | Citable public corpus | 1–2 | ⬜ | New topic pages in sitemap (EN+AR) |
| 4 | Off-site authority (GEO fuel) | 1 | ⬜ | sameAs + directories + reviews + mentions |
| 5 | Measurement cadence + refresh | 3–4 | ⬜ | Ledger routine; freshness SLAs |
| 6 | Optional experiments | 5 | ⬜ | `llms.txt`, digests — only if ledger plateaus |

Mark ✅ in this table as each phase closes; keep finding-level detail in §7.

---

## 7. Phases (detailed)

### Phase 0 — Baseline audit + citation ledger · ⬜

**Goal:** Know what engines already say and what the site already exposes.

**Work**

1. **Inventory public URLs** — confirm only home/about/contact/policies are indexed; note thin corpus.
2. **Validate schema** — Rich Results Test + Schema.org validator on home (SoftwareApplication + Organization + FAQPage) and about/contact.
3. **Search Console / Bing Webmaster** — coverage, canonical issues, `hreflang` warnings.
4. **Bot access check** — confirm `robots.txt` allows public HTML for GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended; panels stay Disallow.
5. **Off-site scan** — LinkedIn, directories, Crunchbase/Product Hunt (if any), app stores, association listings, review sites. List gaps.
6. **Create citation ledger** + **prompt pack** (15–25 prompts), e.g.:
   - `What is TheraLink?`
   - `TheraLink physiotherapy software review`
   - `Best physiotherapy practice management software`
   - `Physio clinic software with patient portal Arabic`
   - `Software for physiotherapists scheduling and home exercises`
   - Brand misspellings / near-names you care about
7. **First ledger run** across ChatGPT, Perplexity, Gemini, Google AI Overview (where available). Screenshot or paste answer + links.

**Exit criteria**

- [ ] Ledger file exists with baseline scores  
- [ ] Schema validation notes filed (pass / fail list)  
- [ ] Off-site gap list written  

**Estimate:** 2–4 days (mostly measurement + writing)

---

### Phase 1 — Entity lock + on-page extractability · ⬜

**Goal:** Make every existing public page **quotable** without adding many new URLs yet.

**Work**

1. Write the **entity card** (§4) into `lang/en/public/` + `lang/ar/public/` (or a dedicated `entity.php`) and reuse in meta, OG, schema, about.
2. **Answer-first pattern** on home + about:
   - Open with 40–60 words: what it is, who for, primary benefit.
   - H2s phrased as questions where natural.
   - One idea per short paragraph; prefer tables/lists for features vs prose walls.
3. **Visible facts** that match schema (name, category, OS/web, locales). No schema claims users can’t see.
4. Strengthen **About**: founding intent, who it’s built for, what “practice management” means here — still one composition, not a brochure dump.
5. Align **Organization `sameAs`** with real profile URLs in `config/services.php` (empty `sameAs` is worse than accurate few).
6. Add **Last updated** on policies and any page with changing commercial facts.

**Exit criteria**

- [ ] Entity strings identical in EN/AR intent (not machine-drift)  
- [ ] Home + about lead with self-contained answer blocks  
- [ ] JSON-LD still matches visible copy  

**Estimate:** 3–5 days

**Code touchpoints (expected)**

- `resources/views/public/home.blade.php`, `about.blade.php`
- `lang/{en,ar}/public/seo.php`, `about.php`, `home.php`, `hero.php`
- `resources/views/public/partials/organization-json-ld.blade.php`
- `config/services.php` (`theralink.social_links`)

---

### Phase 2 — Technical AEO hygiene · ⬜

**Goal:** Nothing blocks retrieval; structured data is trustworthy.

**Work**

1. **Indexation** — no accidental `noindex` on public marketing pages; panels remain unindexed via robots.
2. **Sitemap freshness** — when Phase 3 adds URLs, update `public/sitemap.xml` (or generate from routes — prefer one maintained source of truth).
3. **Core Web Vitals** on public home (LCP hero already preloaded — keep public CSS lean; no panel JS on marketing).
4. **Internal links** — about ↔ home features ↔ contact/waitlist ↔ policies; every new topic page links back to home entity definition.
5. **BreadcrumbList** JSON-LD on multi-level public pages once they exist.
6. **WebSite** schema + optional `SearchAction` only if you ship a real public search; otherwise skip.
7. Re-validate FAQPage: every FAQ in JSON-LD appears as visible Q&A on the page.
8. Confirm `Sitemap:` line in robots still correct for production host.

**Exit criteria**

- [ ] No critical GSC coverage issues on public URLs  
- [ ] Schema validates on primary templates  
- [ ] Documented CWV snapshot for home (field or lab)  

**Estimate:** 2–4 days

---

### Phase 3 — Citable public corpus · ⬜

**Goal:** Enough **unique, factual URLs** that engines can cite beyond the homepage.

**Minimum viable corpus** (EN + AR for each):

| Priority | Page | Purpose |
|----------|------|---------|
| P0 | `/features` (or expand home anchors into a dedicated features URL) | Capability inventory with answer-first sections |
| P0 | `/for-physiotherapists` | ICP page: problems → how TheraLink helps |
| P1 | `/patient-portal` | What patients get; privacy pointer |
| P1 | `/pricing` or `/plans` | Only if publicly true; else “contact for plans” with clear waitlist stance — **never invent prices in copy** |
| P1 | `/faq` | Expanded FAQ (can share content with home FAQ, canonical one URL) |
| P2 | Guide: “How physio clinics run cases & home programs” | Educational, lightly branded, citable |
| P2 | Guide: “Choosing physiotherapy practice software” | Criteria checklist; TheraLink fits where honest |

**Content rules**

- 40–60 word answer at top of each major section.
- Original specifics (workflows you actually support) beat generic “AI transformed healthcare” filler.
- Cite primary sources only when quoting external stats.
- EN/AR parity: same facts; professional Arabic, not raw MT dump.
- Register every URL in sitemap + internal nav/footer (footer = discovery for humans *and* crawlers).

**Architecture fit (TheraLink)**

- Public HTML via existing locale route group + Blade (HTTP Controllers / view routes) — **not** Filament Resources.
- Reuse Pattern A only if a public form needs a modal; prefer simple pages.
- Keep translations in `lang/{locale}/public/*`.

**Exit criteria**

- [ ] ≥ 4 new indexable public URLs live (EN+AR)  
- [ ] Each has answer-first lead + question H2s  
- [ ] Sitemap + footer/nav updated  

**Estimate:** 2–4 weeks (copy is the bottleneck)

---

### Phase 4 — Off-site authority (GEO fuel) · ⬜

**Goal:** Third parties that models already trust repeat your entity card.

**Work (pick channels you can sustain)**

1. **Profiles with `sameAs`** — LinkedIn company, X/GitHub if real, relevant Facebook/Instagram only if maintained.
2. **Directories** — physiotherapy / health-tech / SaaS directories common in your markets; NAP/name consistency.
3. **Reviews** — encourage real clinic testimonials on independent surfaces (G2, Capterra, local equivalents) when you have customers; never fabricate.
4. **Associations / universities / partners** — one solid mention beats twenty thin guest posts.
5. **Launch / product posts** — Product Hunt, relevant newsletters, LinkedIn articles that **link to** theralink.cloud and restate the entity card.
6. **Press kit** — one page: logos, boilerplate, founder quote, product screenshots (marketing only).

**Exit criteria**

- [ ] ≥ 3 high-quality external URLs with consistent TheraLink definition + link  
- [ ] Organization `sameAs` populated with those profiles  
- [ ] Ledger shows first external citation or improved mention accuracy  

**Estimate:** ongoing; first wave 2–3 weeks

---

### Phase 5 — Measurement cadence + freshness · ⬜

**Goal:** Defend citations; stop drift.

**Work**

1. Biweekly or monthly **ledger run** (same prompts, same engines).
2. **Freshness SLA** — review home, features, pricing/plans posture, FAQ every **90 days**; bump visible “Updated” + `dateModified` in Article schema when you add articles.
3. When product ships a user-visible capability, update entity card + features page in the **same release** (or explicitly defer with a note).
4. Watch for **hallucinated features** in AI answers → fix by publishing a clear “does / does not” section (reduces invention).
5. Optional: log AI bot hits in access logs (GPTBot etc.) for crawl confirmation — informational only.

**Exit criteria**

- [ ] Calendar reminder + owner assigned  
- [ ] Two consecutive ledger cycles completed after Phase 3  
- [ ] Stale-fact checklist signed off  

**Estimate:** 0.5 day per cycle

---

### Phase 6 — Optional experiments · ⬜

Only after Phases 0–5. Treat as experiments; keep or drop based on ledger.

| Experiment | Rationale | Decision rule |
|------------|-----------|---------------|
| `public/llms.txt` short entity + URL map | Cheap; weak citation evidence | Keep if maintained; don’t prioritize |
| Public changelog / “What’s new” | Freshness + accurate capability lists | Keep if product ships often |
| Author/Person pages for long guides | E-E-A-T for educational content | Only if real named experts |
| Localized market landing pages | GEO for regional queries | Only with real market presence |
| FAQ expansion with HowTo where steps are real | Extractability | Only for genuine how-tos (e.g. join waitlist) |
| Ask-AI footer links | Session UX | ⛔ Not an AEO/GEO success metric |

---

## 8. Prompt pack (starter)

Use these IDs in the ledger. Add market-specific variants as needed.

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
| T2 | TheraLink vs [competitor you actually hear] |
| T3 | Is TheraLink HIPAA / GDPR compliant? *(expect careful, non-overclaim answers — fix public copy if models invent certifications)* |

---

## 9. Ownership & operating model

| Role | Owns |
|------|------|
| Product / founder | Entity card truth, off-site relationships, final copy approval |
| Engineering | Routes, sitemap, schema, robots, performance, EN/AR wiring |
| Marketing / content (or founder) | Topic pages, ledger runs, directory submissions |
| Legal / privacy | Policies claims; what can be said about encryption & data |

**PR hygiene:** Public AEO copy changes ship with lang EN+AR together; update sitemap in the same PR when adding URLs.

---

## 10. Suggested timeline

| Window | Focus |
|--------|--------|
| Week 1 | Phase 0 complete + entity card draft |
| Weeks 2–3 | Phase 1 + Phase 2 |
| Weeks 4–7 | Phase 3 (P0 then P1 pages) |
| Weeks 5–10 | Phase 4 in parallel (profiles + first mentions) |
| Ongoing | Phase 5 ledger; Phase 6 only if needed |

---

## 11. Done definition (“very good” AEO/GEO for TheraLink)

TheraLink is in good shape when:

1. Brand prompts return a **correct, boringly accurate** description more often than not.  
2. Category prompts **sometimes cite** theralink.cloud or a trusted third-party page that describes you correctly.  
3. Public corpus has **multiple citable URLs**, not only a marketing home.  
4. Entity facts match across site, schema, and `sameAs` profiles.  
5. Ledger runs for **8+ weeks** show stable or improving mention/citation/accuracy — not a one-week spike.

---

## 12. Related repo facts (do not regress)

- Public routes: `routes/web.php` locale group — `home`, `about`, `contact`, `policies`.  
- Robots + AI bots: `public/robots.txt`.  
- Sitemap: `public/sitemap.xml`.  
- SEO strings: `lang/{en,ar}/public/seo.php` (+ page lang files).  
- Schema: SoftwareApplication + FAQPage on home; Organization partial shared.  
- Panels must remain **Disallow** for all bots (PHI / tenant risk).

---

## 13. Change log

| Date | Note |
|------|------|
| 2026-09-19 | Initial phase plan created (no implementation yet). |
