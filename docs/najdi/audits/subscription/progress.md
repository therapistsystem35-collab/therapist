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
| 1 | Read only controls (G03,B08) | | | |
| 2 | X04 old payment after admin plan | | | |
| 3 | B12 no plan record | | | |
| 4 | X36 renewal message | | | |
| 5 | Lost callback 30 days | | | |
| 6 | Apply now | | | |
| 7 | Refunds | | | |
| 8 | Double payment proofs | | | |
| 9 | Amount not verified | | | |

## Parts 2-4, finish, report
Not started.
