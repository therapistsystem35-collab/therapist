# Subscription + booking messages: close-out run (13 Dec 2026)

Task: fix 9 problems, rerun all 124 + new scenarios (X37-X42 + 10 own), booking messages, cleanup.
One agent, no commit/stash/reset/checkout, no new CSS, local only, fake Whish/WhatsApp/mail.
Previous run's notes are in report.md / scenarios.md.

## Safety (checked)
- Containers running (not started by this run): env has MESSAGE_CHANNEL=log, WHISH_ENABLED=false, mail = Mailtrap sandbox, DB therapist. They hold a real Meta token; scheduled whatsapp:check-quality can call Meta (read only). Left as is.
- QA server/worker: storage/app/qa-subscription/env.sh blanks Meta, AI and R2 keys, fake Whish.
- Dev DB backup: /home/user/db-backups/therapist-2026-12-13-before-subscription-fixes.sql.gz (migrations _000004/_000005 already applied there).

## Part 1 status
| # | Item | Test | Fix | Browser |
|---|---|---|---|---|
| 1 | Read only controls (G03,B08) | lib/auth/readOnly.test.tsx | done (context + `writes` prop; notification delete blocked server side) | pending |
| 2 | X04 old payment after admin plan | SubscriptionCloseOutTest | done | pending |
| 3 | B12 no plan record | CloseOutTest, Subscription.test | done | pending |
| 4 | X36 renewal message | CloseOutTest, Subscription.test | done | pending |
| 5 | Lost callback 30 days | CloseOutTest X40 | done | n/a |
| 6 | Apply now | CloseOutTest X38 | done (+ admin Whish Pay UI) | pending |
| 7 | Refunds | DROPPED (owner change, 13 Dec) | removed by hand: service, routes, buttons, EN/AR strings, money check edits, tests. No migration was added. | n/a |
| 8 | Double payment proofs | CloseOutTest item 8 (verified by breaking the rule) | already held | n/a |
| 9 | Amount not verified | CloseOutTest X41 | done (+ admin Whish Pay UI) | pending |

## Parts 2-4, finish, report
Part 1 code and unit tests done (367 subscription tests). Next: browser checks + 124+ scenarios on a fresh QA DB (storage/app/qa-subscription).

Tooling: frontend tests on Node 22: `docker exec -e NODE_ENV=test myproject-renderer-1 npx vitest run` (1 GiB cap: use --maxWorkers=2). PHP: PEST_DB_DATABASE=therapist_testing_subscription. 7 AppointmentsPage tests fail before and after (date dependent).

## Owner change during the run (13 Dec)
No refund feature. The owner refunds from their own Whish account. X37 is dropped (other scenario IDs keep their numbers).
After a manual refund the days STAY and the payment STILL counts as revenue. The "payment needs review" admin tasks stay: they say which payments to return.
