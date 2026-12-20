# Recon 2.7: `origin/main` versus `work/from-play` (recon only, no ports tonight)

Method: `git log`, `git cherry`, `git diff --name-status` and `git cat-file -e` / `git grep` against both refs. No fetch, no checkout. Local `origin/main` is at `7ed32dccd` (2026-11-16, "Merge branch 'dev'"). It may be behind the real remote.
Earlier plan: `docs/najdi/audits/branch-port-plan.md` (2026-11-20). Most of it has been executed since (see section 3).

## 1. Numbers

| | |
|---|---|
| Merge-base | `e266e62fb` |
| `work/from-play..origin/main` | 140 commits (main-only) |
| `origin/main..work/from-play` | 560 commits (the React port, Filament removal) |
| `git cherry`: main commits not patch-identical on the branch | 31 of 140. The other 75 (plus 34 merges) have an equal patch here |
| Files main changed since the merge-base | 1,520 (583 app non-Filament, 256 tests, 224 Blade views, 110 public, 78 Filament, 78+52 docs, 42 JS, 33 migrations, 15 config, 12 lang) |

Caution: the branch has 560 commits and removed Filament, Blade and Livewire. A raw `git diff` between the tips (2,092 files) is noise. Always compare against the merge-base.

## 2. The 31 main-only commits, grouped

"Here" means checked by file or class name on `work/from-play`. I did not diff the code line by line, so "ported" means "the artefact exists", not "byte-equal".

| Group | Commits | Needed by the React port? | Already ported? | Risk |
|---|---|---|---|---|
| A. Filament / Livewire / Blade only | `185a2c831` recent-patients dropdown (Filament views), `6d2655afd` + `4dd9d36cf` Subjective Info blank-phone hotfix (Livewire 3.8.11, `composer.lock`), `c4a0ca750` compact admin WhatsApp rows (Blade + CSS), `32e2ccb55` plan-gated nav upsell (Filament support classes), `48956d846` and `fd9b65659` 404 Blade/CSS/JS, `47c4e09ea` (settings + generated i18n), `ExportAutoDownload` Livewire, `SubjectiveBlankPhoneSaveTest`, `ExportAutoDownloadTest` | No. These views do not exist in the React port | Their behaviour is ported where it mattered: recent patients (`RecentPatientsService`), nav lock (`1d2b39907`), 404 (`NotFoundPageContext`, `NotFoundFallbackController`, `config/not_found_page.php` here) | None. Do not port |
| B. WhatsApp backend shared with the React pages | `d9255c94b`, `2622fa49c`, `e512df8a3`, `ee91205bf`, `29b941e92`, `ce1ebe8cc`, `4d7b2e526`, `ead2b22e5`, `f2b12e3f1`, `b6a663643`, `438bbafbf`, `21091516d`, `5ad7ce7af` | Yes | Yes, in `c8c852897` and `f7102e6c0` and follow-ups: Meta-only delivery, safety layer, reminder log, templates and quality check commands, diagnose command, `GuardedMessageChannel`, recipient window, `PeriodPresetRange`, `CloseReminderMessageAction`, admin message service, demo seeders, Twilio gone (0 Twilio files). One difference: main renamed the interfaces into `Interface/` folders (e.g. `IMetaWhatsAppClient`, `IOutboundMessageReadRepository`); the branch has the implementation under its older layout | Low. Only leftover: `docs/najdi/audits/whatsapp-delivered-status-lost.md` (docs) |
| C. Leads, identity, recent patients, appointment chain stats (hidden inside `ead2b22e5`, `d6378737c`, `ffc0900e5`) | `d6378737c`, `ffc0900e5`, parts of `ead2b22e5` | Yes (admin leads pipeline, patient identity lock, patient list) | Yes in `53cc6b42a`, `fc970ac04` (en and ar leads strings), `4180749b0`: leads import actions, `can_edit_patient_identity`, `PatientIdentityAccessRepository`, `RecentPatients*`, `AppointmentChainStats` all exist here | Low |
| D. Injuries referral columns | `4aa8c470d` | Yes | Yes (`UpdateCaseReferralBackgroundAction`, migration `2026_11_10_000001`) | None |
| E. Migrations | 33 files in the diff | Yes | All 33 migration file names exist here (checked one by one), including the 12 listed in the earlier plan, `2026_11_15_00000*` leads and `2026_11_14_000001` | None. Check once that the branch has no migration with an equal timestamp that does something different |
| F. Tests and CI | `7493ae970` clock zone, `b018f888e` base image pull, `2a6f7addd` | Yes, small | `AppointmentClockTest` already uses `America/New_York`. Deploy workflows already have `pull: true`. Of the 114 test files main added, only `ExportAutoDownloadTest` and `SubjectiveBlankPhoneSaveTest` (Filament) are missing here | None |
| G. Housekeeping | `afb215882`, `347869bfe`, `37e2ee2b8` (prod DB dumps) | No. They add and then untrack `theralink-prod-*.sql/json` | Not needed. `.gitignore` here has `theralink-prod-*` only | **Do not cherry-pick** (they fail on a modify/delete conflict). Optional: add `/*.sql`, `/*.sql.gz`, `/*.dump` to `.gitignore` by hand |
| H. Infra changes buried in group B commits | `ead2b22e5` (redis), earlier Dockerfile work | Yes, runtime | Dockerfile imagick and libs: here. **Redis AOF (`command: redis-server --appendonly yes`, "delayed auto-close jobs live only in Redis") is NOT in `docker-compose.yml` here** (0 matches). Staging and prod compose also have no AOF | **Medium for go-live**: a hard stop of Redis loses the delayed auto-close jobs. One-line change, but it is infra, so your OK |

### Main-only items I could not find on the branch (list, for your decision)
1. Redis AOF in `docker-compose.yml` (and check `docker-compose.prod.yml` and `docker-compose.staging.yml`). Needed.
2. `BlogTranslationService` (main, Filament admin blog "translate" feature, from `209750f81` era). The branch React admin `BlogPostForm.tsx` has no translate code. Needed only if you use the admin translate button; it is a feature port, not a fix.
3. `app/Domains/Blog/Actions/{Upload,Delete}BlogImageAction.php` and `IBlogPostRepository` (main). The branch handles blog images differently (check before porting; may be equivalent).
4. `lang/{en,ar}/public/blog.php`, `lang/*/whatsapp.php`, `lang/*/appointment_links.php`: main has them as files in `lang/`; the branch uses `lang-parts` plus `lang/blog.php`. Content parity not diffed. Part of the i18n pass below.
5. `composer.json`: main's `test:e2e:parallel` script and `--processes=6` for Unit. The branch removed Filament and Twilio from `composer.json` (correct). Do not take main's `composer.json` or `composer.lock`.
6. `phpunit.xml`: the branch differs (no Browser suite, different excluded group). Keep the branch's.
7. `docs/najdi/audits/whatsapp-delivered-status-lost.md`, `404-page-redesign-recon.md` etc.: docs only, copy if wanted.

Not main-only (do not port): the Interface-folder refactor of main (`Domains/*/Interface/...`, 47 deleted and many added paths). It is a structure change on main. The branch keeps its own layout, so porting it would be churn.

## 3. Status since `branch-port-plan.md` (2026-11-20)
That plan listed items 1 to 11 and decisions D1 to D6. The branch commits `c8c852897` (WhatsApp Meta-only, safety layer, log), `f7102e6c0` (reminders page), `53cc6b42a` (leads, identity lock, recent patients, maintenance, appointments), `fc970ac04` (leads strings), `4180749b0` (follow-ups), `1d2b39907` (admin WhatsApp messages, plan-lock nav) executed D1 = B, D2 (Twilio removed), D4 = yes, D5 = yes, D6 = in. Remaining from that plan: item 3 `.gitignore` lines, item 1 and 2 (already fine).

## 4. i18n and tests
- i18n: main's lang files are named differently (see item 4 above). The "missing key" recon lane covers `lang/en` and `lang/ar` of the branch, which is what the React app reads. Main-only strings that belong to Filament screens are dead here.
- Tests: the branch has 867 test files, main 753. The shared WhatsApp and leads tests exist here. Nothing main-only is needed except the two Filament ones.

## 5. Recommendation and order
Nothing big is left. The branch already contains the main-only product work. Suggested small ports, each its own patch, all waiting for your OK:
1. **Redis AOF** in `docker-compose.yml` (and prod/staging compose after you check them). Highest value, one line each.
2. `.gitignore`: `/*.sql`, `/*.sql.gz`, `/*.dump` (optional hygiene).
3. Docs: copy the two WhatsApp and 404 audit docs if you want them in the branch.
4. A line-by-line diff of the WhatsApp and leads files against main's versions to confirm group B and C are equal in behaviour (a half-day read lane; this recon only checked that they exist).
5. Blog translate and blog image actions, only if the React admin blog form needs them (ask the admin users; defer past go-live).
Do not port: groups A and G, main's `composer.*`, `phpunit.xml`, the `Interface/` refactor.

When the branches finally meet: do not `git merge origin/main`. Hundreds of both-sides edits and 47 main-side deletions will conflict. Keep `work/from-play` as the new line of history.
