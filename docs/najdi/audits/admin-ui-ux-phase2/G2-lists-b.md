# G2 Lists B report

## Files changed
- resources/js/spa/pages/admin/ContactSubmissions.tsx
- resources/js/spa/pages/admin/SystemActivity.tsx and SystemActivity.test.tsx
- resources/js/spa/pages/admin/Storage.tsx
- resources/js/spa/pages/admin/Billing.tsx
- resources/js/spa/pages/admin/WhatsAppMessages.tsx
- lang/en/admin.php, lang/ar/admin.php (groups storage, system_activity, billing only)

## Parity tables
### 23 Contact submissions
| Item | Before | After |
|---|---|---|
| Count | SummaryStrip "Submissions" | AdminStatCard, same number via formatCount |
| Header | default | PageHeader layout admin |
| Filters | FilterBar | FilterBar admin + activeCount (search, enquiry, date) |
| Columns | Contact, Enquiry, Subject, actions | same; subject truncates, actions sticky end |
| Row | View action only | row click opens detail; View action kept |
| Pager | cursor | admin pager (DataTable appearance admin) |
| Detail | email/phone plain; solid Delete | email/phone in Ltr; Delete is danger-outline (confirm keeps solid danger) |

Decisions: the row payload (ContactSubmissionRow) has id, name, enquiry_type, badge variant and subject only. `submitted_at` exists only in the detail. So no received-date column and no sort: needs backend (add `submitted_at` ISO to the row resource and sort newest first on the server; the list is paginated, so a client sort is not valid).

### 24 System activity
| Item | Before | After |
|---|---|---|
| Filters | 7 controls incl. Per page | 6 controls; Per page moved into the pager (perPageOptions 100/200/500) |
| Pager | hand-built nav "Showing 1 to 2 events · more available", Previous/Next | DataTable cursor pager, admin look. Total known only on the last page ("Showing 101 to 101 of 101"); otherwise "Page N" |
| About empty | blank | "—" |
| No column | kept | kept |
| Hit areas | links, summary under 44 | entity link and "Developer details" summary get a 44px pseudo-element hit area; actions use sticky end |
| Count | local formatCount | lib/admin/format formatCount |

Hit areas of FilterSelect, Combobox, DateRangeFilter and pager buttons are shared (G0); not changed here.

### 22 Storage
| Item | Before | After |
|---|---|---|
| Summary | SummaryStrip, labels "Total used (Across N therapists)" etc. | 3 AdminStatCards, label + helper (same two texts), tone warning/danger when above 0 |
| Avatar | server one-letter initial | two-letter initials from name |
| Usage | % + bar, plus Used and Quota columns | "220.2 KB of 5 GB" + "N% Utilized" + bar coloured by status |
| Percent | `${used_percent}%` | formatPercent; "<0.1%" when server percent is 0 and used label is not zero |
| Status | green/amber/red badge on every row | StatusBadge only when not normal; normal shows "—" |
| Files | toLocaleString | formatCount |
| Phone | text status | trailing badge when not normal |

### 19 Billing
| Item | Before | After |
|---|---|---|
| Summary | SummaryStrip (4) | 4 AdminStatCards; failed danger and outstanding warning tone when above 0 |
| Amount | ghost Button with server label | formatMoney(amount_raw, currency), numeric, align end, separate IconButton "Edit amount for <name>" |
| Date | server string | formatDate (payload is Y-m-d) |
| Email | truncated by server | Ltr, truncate max-w-56, full value in title |
| Status | Badge by server variant | StatusBadge (shared map); unknown words keep the server variant badge |
| Phone | amount + status text | amount, date, trailing status badge |
| Pager/filters | default | admin pager, FilterBar admin with activeCount |

"N payments" decision: KEEP. The line shows meta.total (rows matching the filters, refunded included). The stat cards are global (statsGlobal) and exclude refunded (paid + failed + pending/overdue), so they never equal it in every state.

### WhatsApp messages
| Item | Before | After |
|---|---|---|
| Header | default | layout admin |
| Summary | SummaryStrip (5 items) | 5 AdminStatCards, same values; not sent / failed get tone above 0 |
| Count pills | FilterPills | kept (they are filters) |
| Sent time | sent_date, sent_time | formatDateTime(sent_iso) |
| Last update | server label | formatDateTime(last_update_iso), server label as fallback |
| Per page | filter | pager rows-per-page |
| Table/filters | default | DataTable and FilterBar admin, activeCount, actions sticky end |
| Phone | status in meta text | status badge as trailing, status removed from meta text (duplicate) |
| Numbers | lib/format formatNumber | admin formatCount |

## Relabels
- Storage status words: Warning -> Near limit, Full -> At limit (shared map words; keys status_* kept because QuotaPanel uses them).
- Storage stat labels: "Total used (Across N therapists)" -> label "Total used" + helper "Across N therapists"; same for near/at limit.
- Billing amount button: server amount label -> formatMoney output (same value).

## Removed duplicates
- Storage Used and Quota columns (text now in the usage cell "X of Y").
- Billing row-menu "Edit amount" (the IconButton in the Amount cell does the same).
- WhatsApp phone row meta status text (badge now).
- SystemActivity "Showing ... events" line replaced by the pager summary.

## Lang keys
- Added (en and ar, same English): storage.used_of_quota, storage.under_a_tenth_percent.
- Removed: storage.used, storage.quota; system_activity.showing, to_2, events, more_available, showing_0_events, activity_pagination, previous_page, next_page, previous, next, per_page; billing.edit_amount.

## Test changes
SystemActivity.test.tsx (pager now the shared admin pager):
- "lists the newest events": `hasText 'Showing 1 to 2 events'` and `Next page` null -> two View details buttons and no `Next` button.
- "pages with the cursor": `'Showing 1 to 2 events · more available'` -> `'Page 1'`; `Next page` -> `Next`; `'Showing 101 to 101 events'` -> `'Showing 101 to 101 of 101'`; `Previous page` -> `Previous`.
- "starts over": `Next page` -> `Next`; final `'Showing 1 to 2 events'` -> `'Page 1'`.
- "tells an empty log": removed `'Showing 0 events'` (pager hides with no rows).
Other pages' tests unchanged. WhatsApp messages has no Vitest file.

## Needs backend
- Contact submissions: `submitted_at` in the list row, and newest-first sort.
- Storage: raw bytes or an unrounded percent (server rounds to 1 decimal; "<0.1%" is inferred from the used label not being zero).
- WhatsApp: none new.

## Needs from another group (G0)
- Statuses for WhatsApp (queued, sent, delivered, read, not_sent) in statusTone.ts; the page still uses the server tone Badge.
- A pager option to stay visible on a single page, so rows-per-page is always reachable (Storage-style pages now hide it when everything fits one page).
- Hit areas (44px) of FilterSelect, Combobox, DateRangeFilter on System activity.

## Skipped
- WhatsApp drawer status badge left as is (same missing statuses).
- Contact submissions date column (see needs backend).

## Results
- `npx tsc --noEmit`: no errors in G2 files (remaining errors are others: physio exercises x2, mobile.test, LocationFormModal, BlogCategories).
- oxlint on G2 files: 0 errors; pre-existing role warnings only.
- Vitest Billing, ContactSubmissions, Storage, SystemActivity: 4 files, 32 tests pass.
- php -l on both lang files OK; i18n:export run.
