# Flow 5: local split run (2026-12-17)

Local dev database `therapist` only. Commands ran inside the container as `docker.exe exec myproject-app-1 php artisan ...` (plain `php artisan` on production).

## Result in one paragraph

Dry run, --execute, second --execute and the value-for-value check all passed. The first --rollback exposed a bug in my predecessor's code (groupBy re-indexed the old-form ids, so rollback restored the wrong ids and left the ledger and three old forms behind). The code is fixed (`preserveKeys: true`) and covered by the Pest test "rolls back to the exact before state" (three old forms in one case). The **local database is currently NOT in the original state**: see "Local data state and repair" at the end. The final "--execute again" was not run for that reason.

## 7a. Counts before (section 2.2 SQL, original data: 3 old forms)
```
 id |           name            | is_active | applies_to_case | applies_to_session 
----+---------------------------+-----------+-----------------+--------------------
  1 | ROM & Strength Assessment | t         | t               | f
(1 row)

 id |    field_key    | type | archived_at 
----+-----------------+------+-------------
  1 | range_of_motion | grid | 
  2 | muscle_strength | grid | 
(2 rows)

 level | is_active | total | filled | unfilled | both_fields | rom_only | strength_only | neither | filled_but_no_answers | unfilled_with_answers 
-------+-----------+-------+--------+----------+-------------+----------+---------------+---------+-----------------------+-----------------------
 case  | t         |     3 |      3 |        0 |           3 |        0 |             0 |       0 |                     0 |                     0
(1 row)

 therapists | patients | cases 
------------+----------+-------
          1 |        1 |     1
(1 row)

 therapist_id | entries | filled 
--------------+---------+--------
            4 |       3 |      3
(1 row)

 template_field_id | count 
-------------------+-------
                 1 |     3
                 2 |     3
(2 rows)

 both_scope | no_scope 
------------+----------
          0 |        0
(1 row)

```
## 7b. Migration and seeder
```

   INFO  Running migrations.  

  2026_12_17_000001_create_form_entry_splits_table ............. 121.90ms DONE


   INFO  Seeding database.  

```
## 7c. Test forms created on local data

The old template has applies_to_session = false, so both were created directly with the models (FormEntry and FormAnswer, value cast encrypted), not through the assign service.

- form_entries id **17**: old template, session level (session 254 of case 2, Sarah Demo), patient 5, therapist 4, filled 2026-11-05 10:00, both fields.
- form_entries id **18**: old template, case level on case 1 (patient 5, therapist 4), filled 2026-11-06 10:00, ROM only (half-filled).

## 7d. Dry run, execute, second execute
```
## COUNTS AFTER CREATING TEST FORMS
  level  | is_active | total | filled | unfilled | both_fields | rom_only | strength_only | neither | filled_but_no_answers | unfilled_with_answers 
---------+-----------+-------+--------+----------+-------------+----------+---------------+---------+-----------------------+-----------------------
 case    | t         |     4 |      4 |        0 |           3 |        1 |             0 |       0 |                     0 |                     0
 session | t         |     1 |      1 |        0 |           1 |        0 |             0 |       0 |                     0 |                     0
(2 rows)

 therapists | patients | cases 
------------+----------+-------
          1 |        1 |     2
(1 row)

## DRY RUN
ROM & Strength split: DRY RUN (no writes; pass --execute to apply)
Before:
+----------------+-------+
| Metric         | Count |
+----------------+-------+
| active forms   | 5     |
| case level     | 4     |
| session level  | 1     |
| filled         | 5     |
| unfilled       | 0     |
| already hidden | 0     |
| therapists     | 1     |
| patients       | 1     |
| cases          | 2     |
+----------------+-------+
+----------------------------------------------+-------+
| Result                                       | Count |
+----------------------------------------------+-------+
| Would create ROM forms                       | 5     |
| Would create Muscle Strength forms           | 4     |
| Would hide old forms                         | 5     |
| Old filled forms with no values (no copy)    | 0     |
| Values that are not grid data (copied as is) | 2     |
| Would deactivate old template                | yes   |
| Failed cases                                 | 0     |
+----------------------------------------------+-------+
Per therapist:
+--------------+-----------+-----+----------+
| Therapist id | Old forms | ROM | Strength |
+--------------+-----------+-----+----------+
| 4            | 5         | 5   | 4        |
+--------------+-----------+-----+----------+
dry-run: snapshot identical
## EXECUTE
ROM & Strength split: EXECUTE (writes)
Run id: 25497778-5021-4f6e-9912-f973ba48343f
Before:
+----------------+-------+
| Metric         | Count |
+----------------+-------+
| active forms   | 5     |
| case level     | 4     |
| session level  | 1     |
| filled         | 5     |
| unfilled       | 0     |
| already hidden | 0     |
| therapists     | 1     |
| patients       | 1     |
| cases          | 2     |
+----------------+-------+
+----------------------------------------------+-------+
| Result                                       | Count |
+----------------------------------------------+-------+
| create ROM forms                             | 5     |
| create Muscle Strength forms                 | 4     |
| hide old forms                               | 5     |
| Old filled forms with no values (no copy)    | 0     |
| Values that are not grid data (copied as is) | 2     |
| deactivate old template                      | yes   |
| Failed cases                                 | 0     |
+----------------------------------------------+-------+
Per therapist:
+--------------+-----------+-----+----------+
| Therapist id | Old forms | ROM | Strength |
+--------------+-----------+-----+----------+
| 4            | 5         | 5   | 4        |
+--------------+-----------+-----+----------+
## SECOND EXECUTE
ROM & Strength split: EXECUTE (writes)
Run id: 4540a8a8-a6d6-4c4b-8b9a-ac29d3419707
Before:
+----------------+-------+
| Metric         | Count |
+----------------+-------+
| active forms   | 0     |
| case level     | 0     |
| session level  | 0     |
| filled         | 0     |
| unfilled       | 0     |
| already hidden | 5     |
| therapists     | 0     |
| patients       | 0     |
| cases          | 0     |
+----------------+-------+
+----------------------------------------------+-------+
| Result                                       | Count |
+----------------------------------------------+-------+
| create ROM forms                             | 0     |
| create Muscle Strength forms                 | 0     |
| hide old forms                               | 0     |
| Old filled forms with no values (no copy)    | 0     |
| Values that are not grid data (copied as is) | 0     |
| deactivate old template                      | no    |
| Failed cases                                 | 0     |
+----------------------------------------------+-------+
second execute: snapshot identical
```
## 7e. Value-for-value check (decrypted answers, read-only tinker, after the first --execute)
```
old 1 -> new 19 (rom) tpl 7 session= injury=2 filled_at=2026-05-14 00:00:00 == old 2026-05-14 00:00:00: OK | value IDENTICAL (11 bytes) Demo answer
old 1 -> new 20 (strength) tpl 8 session= injury=2 filled_at=2026-05-14 00:00:00 == old 2026-05-14 00:00:00: OK | value IDENTICAL (11 bytes) Demo answer
old 3 -> new 21 (rom) tpl 7 session= injury=2 filled_at=2026-09-26 11:44:24 == old 2026-09-26 11:44:24: OK | value IDENTICAL (252 bytes) {"neck":{"left":"70","right":"70"},"shou
old 3 -> new 22 (strength) tpl 8 session= injury=2 filled_at=2026-09-26 11:44:24 == old 2026-09-26 11:44:24: OK | value IDENTICAL (243 bytes) {"deltoid":{"left":"5","right":"5"},"bic
old 7 -> new 23 (rom) tpl 7 session= injury=2 filled_at=2026-11-01 14:17:41 == old 2026-11-01 14:17:41: OK | value IDENTICAL (252 bytes) {"neck":{"left":"70","right":"70"},"shou
old 7 -> new 24 (strength) tpl 8 session= injury=2 filled_at=2026-11-01 14:17:41 == old 2026-11-01 14:17:41: OK | value IDENTICAL (243 bytes) {"deltoid":{"left":"5","right":"5"},"bic
old 17 -> new 25 (rom) tpl 7 session=254 injury= filled_at=2026-11-05 10:00:00 == old 2026-11-05 10:00:00: OK | value IDENTICAL (75 bytes) {"neck":{"left":"70","right":"72"},"shou
old 17 -> new 26 (strength) tpl 8 session=254 injury= filled_at=2026-11-05 10:00:00 == old 2026-11-05 10:00:00: OK | value IDENTICAL (69 bytes) {"deltoid":{"left":"4","right":"5"},"bic
old 18 -> new 27 (rom) tpl 7 session= injury=1 filled_at=2026-11-06 10:00:00 == old 2026-11-06 10:00:00: OK | value IDENTICAL (75 bytes) {"neck":{"left":"70","right":"72"},"shou
```
Entry 1 (May 14, literal `Demo answer`) is copied byte for byte (11 bytes) into both the ROM and the strength copy.

## 7f. Rollback and re-execute, FIRST attempt with the buggy code (kept as evidence)
```
## COUNTS AFTER EXECUTE
  level  | is_active | total | filled | unfilled | both_fields | rom_only | strength_only | neither | filled_but_no_answers | unfilled_with_answers 
---------+-----------+-------+--------+----------+-------------+----------+---------------+---------+-----------------------+-----------------------
 case    | f         |     4 |      4 |        0 |           3 |        1 |             0 |       0 |                     0 |                     0
 session | f         |     1 |      1 |        0 |           1 |        0 |             0 |       0 |                     0 |                     0
(2 rows)

 therapists | patients | cases 
------------+----------+-------
          1 |        1 |     2
(1 row)

## STATE AFTER EXECUTE
 id | template_id | injury_id | session_id | is_active |     updated_at      
----+-------------+-----------+------------+-----------+---------------------
  1 |           1 |         2 |            | f         | 2026-09-12 19:40:28
  2 |           2 |           |          1 | t         | 2026-09-12 19:40:28
  3 |           1 |         2 |            | f         | 2026-11-20 12:40:12
  6 |           2 |         3 |            | t         | 2026-10-17 21:45:46
  7 |           1 |         2 |            | f         | 2026-11-20 12:40:12
  8 |           2 |           |        250 | t         | 2026-11-01 12:26:21
 10 |           2 |         2 |            | t         | 2026-11-20 12:40:12
 11 |           3 |         2 |            | t         | 2026-11-20 12:40:12
 12 |           4 |         2 |            | t         | 2026-11-20 12:40:12
 13 |           2 |           |        253 | t         | 2026-11-20 12:40:12
 14 |           2 |           |        254 | t         | 2026-11-20 12:40:12
 17 |           1 |           |        254 | f         | 2026-12-17 10:20:23
 18 |           1 |         1 |            | f         | 2026-12-17 10:20:23
 19 |           7 |         2 |            | t         | 2026-12-17 10:20:33
 20 |           8 |         2 |            | t         | 2026-12-17 10:20:33
 21 |           7 |         2 |            | t         | 2026-12-17 10:20:33
 22 |           8 |         2 |            | t         | 2026-12-17 10:20:33
 23 |           7 |         2 |            | t         | 2026-12-17 10:20:33
 24 |           8 |         2 |            | t         | 2026-12-17 10:20:33
 25 |           7 |           |        254 | t         | 2026-12-17 10:20:33
 26 |           8 |           |        254 | t         | 2026-12-17 10:20:33
 27 |           7 |         1 |            | t         | 2026-12-17 10:20:33
(22 rows)

 id |            name            | is_active |     updated_at      
----+----------------------------+-----------+---------------------
  1 | ROM & Strength Assessment  | f         | 2026-09-12 19:40:27
  2 | Pain Assessment            | t         | 2026-09-12 19:40:27
  3 | Inspection & Palpation     | t         | 2026-09-12 19:40:27
  4 | Lower Back Follow-Up       | t         | 2026-09-12 19:40:28
  7 | ROM Assessment             | t         | 2026-12-17 10:19:54
  8 | Muscle Strength Assessment | t         | 2026-12-17 10:19:54
(6 rows)

 ledger 
--------
      9
(1 row)

 answers 
---------
      47
(1 row)

## ROLLBACK
ROM & Strength split: ROLLBACK (writes)
+--------------------------------+-------+
| Result                         | Count |
+--------------------------------+-------+
| Old forms restored             | 5     |
| Copies removed                 | 9     |
| Groups skipped (changed since) | 0     |
| Old template reactivated       | yes   |
| Failed cases                   | 0     |
+--------------------------------+-------+
## STATE AFTER ROLLBACK
 id | template_id | injury_id | session_id | is_active |     updated_at      
----+-------------+-----------+------------+-----------+---------------------
  1 |           1 |         2 |            | t         | 2026-09-12 19:40:28
  2 |           2 |           |          1 | t         | 2026-09-12 19:40:28
  3 |           1 |         2 |            | t         | 2026-11-20 12:40:12
  6 |           2 |         3 |            | t         | 2026-10-17 21:45:46
  7 |           1 |         2 |            | f         | 2026-11-20 12:40:12
  8 |           2 |           |        250 | t         | 2026-11-01 12:26:21
 10 |           2 |         2 |            | t         | 2026-11-20 12:40:12
 11 |           3 |         2 |            | t         | 2026-11-20 12:40:12
 12 |           4 |         2 |            | t         | 2026-11-20 12:40:12
 13 |           2 |           |        253 | t         | 2026-11-20 12:40:12
 14 |           2 |           |        254 | t         | 2026-11-20 12:40:12
 17 |           1 |           |        254 | f         | 2026-12-17 10:20:23
 18 |           1 |         1 |            | f         | 2026-12-17 10:20:23
(13 rows)

 id |            name            | is_active |     updated_at      
----+----------------------------+-----------+---------------------
  1 | ROM & Strength Assessment  | t         | 2026-09-12 19:40:27
  2 | Pain Assessment            | t         | 2026-09-12 19:40:27
  3 | Inspection & Palpation     | t         | 2026-09-12 19:40:27
  4 | Lower Back Follow-Up       | t         | 2026-09-12 19:40:28
  7 | ROM Assessment             | t         | 2026-12-17 10:19:54
  8 | Muscle Strength Assessment | t         | 2026-12-17 10:19:54
(6 rows)

 ledger 
--------
      5
(1 row)

 answers 
---------
      38
(1 row)

## DIFF before vs after rollback (form_entries/templates/ledger, excluding rows of the 10 copies)
 id | template_id | is_active |     updated_at      
----+-------------+-----------+---------------------
  1 |           1 | t         | 2026-09-12 19:40:28
  2 |           2 | t         | 2026-09-12 19:40:28
  3 |           1 | t         | 2026-11-20 12:40:12
  6 |           2 | t         | 2026-10-17 21:45:46
  7 |           1 | f         | 2026-11-20 12:40:12
  8 |           2 | t         | 2026-11-01 12:26:21
 10 |           2 | t         | 2026-11-20 12:40:12
 11 |           3 | t         | 2026-11-20 12:40:12
 12 |           4 | t         | 2026-11-20 12:40:12
 13 |           2 | t         | 2026-11-20 12:40:12
 14 |           2 | t         | 2026-11-20 12:40:12
 17 |           1 | f         | 2026-12-17 10:20:23
 18 |           1 | f         | 2026-12-17 10:20:23
(13 rows)

 copies_left 
-------------
           0
(1 row)

## RE-EXECUTE
ROM & Strength split: EXECUTE (writes)
Run id: 727e9b27-17dc-4f1e-8eec-4fb2eb09a993
Before:
+----------------+-------+
| Metric         | Count |
+----------------+-------+
| active forms   | 2     |
| case level     | 2     |
| session level  | 0     |
| filled         | 2     |
| unfilled       | 0     |
| already hidden | 3     |
| therapists     | 1     |
| patients       | 1     |
| cases          | 1     |
+----------------+-------+
+----------------------------------------------+-------+
| Result                                       | Count |
+----------------------------------------------+-------+
| create ROM forms                             | 2     |
| create Muscle Strength forms                 | 2     |
| hide old forms                               | 2     |
| Old filled forms with no values (no copy)    | 0     |
| Values that are not grid data (copied as is) | 2     |
| deactivate old template                      | yes   |
| Failed cases                                 | 0     |
+----------------------------------------------+-------+
Per therapist:
+--------------+-----------+-----+----------+
| Therapist id | Old forms | ROM | Strength |
+--------------+-----------+-----+----------+
| 4            | 2         | 2   | 2        |
+--------------+-----------+-----+----------+
## COUNTS FINAL
  level  | is_active | total | filled | unfilled | both_fields | rom_only | strength_only | neither | filled_but_no_answers | unfilled_with_answers 
---------+-----------+-------+--------+----------+-------------+----------+---------------+---------+-----------------------+-----------------------
 case    | f         |     4 |      4 |        0 |           3 |        1 |             0 |       0 |                     0 |                     0
 session | f         |     1 |      1 |        0 |           1 |        0 |             0 |       0 |                     0 |                     0
(2 rows)

 therapists | patients | cases 
------------+----------+-------
          1 |        1 |     2
(1 row)

```
The BEFORE-vs-ROLLBACK diff at the bottom of the original output showed entries 7, 17, 18 still hidden and 5 ledger rows left. Cause: `groupBy()` without preserveKeys renumbers the groups 0,1,2,..., so the loop used 0..3 as old-form ids. The copies were removed (correct group), but the old forms and ledger rows touched were the wrong ids (1 and 3 happened to match).

### Rollback with the fixed code (state at that time: old 1 and 3 split by the re-execute; 7, 17, 18 hidden without copies)
```
ROM & Strength split: ROLLBACK (writes)
Old forms restored 2 | Copies removed 4 | Groups skipped (changed since) 3 | Old template reactivated yes | Failed cases 0
Skipped old form 7 (case 2): The rom copy was deleted after the split.
Skipped old form 17 (case 2): The rom copy was deleted after the split.
Skipped old form 18 (case 1): The rom copy was deleted after the split.
```
The three skips are the correct behaviour for ledger rows whose copies are gone; they are the leftovers of the buggy rollback.

## 7g. Progress builder (tinker, case 2), after the rollback

Pain: 10 session points with before/after and progression (first point: May 20, before 7, after 6, Stable). ROM and strength blocks report available = true with the new template names, rows, columns, min/max/unit, and **entries: []** because the local data was rolled back to the old template when this ran. Entry values were not shown for that reason; the controller and resource were also called via the route list only.

## Local data state and repair

Now: template 1 active, old forms 1, 3 active, old forms 7, 17, 18 **hidden (is_active = false) with no copies**, ledger has 5 stale rows (old 7, 17, 18; new_form_entry_id NULL). Templates 7 and 8 (ROM, Muscle Strength) exist. My attempt to repair this with raw SQL was blocked by the permission system (it is outside the allowed dev-DB writes), so it is left for you. To repair, then verify the full cycle:
```sql
update form_entries set is_active = true where id in (7, 17, 18) and template_id = 1;
delete from form_entry_splits where old_form_entry_id in (7, 17, 18);
```
Then: `php artisan templates:split-rom-strength --execute` (final split), and delete test forms 17 and 18 and their copies if you do not want them.

## Production commands, in order

The docker.exe form is local only. On production run plain `php artisan` in the app container.

```bash
# 1. Backup (you run this; example only, adjust host/db/user)
pg_dump -h <db-host> -U <db-user> -Fc <db-name> > pre-flow5-$(date +%F).dump

# 2. Deploy the release as usual.

# 3. Migration by hand (migrate does not run reliably on deploy)
php artisan migrate --path=database/migrations/2026_12_17_000001_create_form_entry_splits_table.php --force

# 4. Seed the two new templates (does not re-enable the old one)
php artisan db:seed --class='Database\Seeders\PhysicalExamTemplateSeeder' --force

# 5. Run the section 2.2 count SQL from docs/najdi/audits/case-flow5-recon.md in psql and keep the output

# 6. Dry run, read the report (no writes)
php artisan templates:split-rom-strength

# 7. Apply
php artisan templates:split-rom-strength --execute

# 8. Re-run to confirm 0 changes
php artisan templates:split-rom-strength --execute

# Rollback if needed (removes only the command's own unedited copies, reports skipped groups)
php artisan templates:split-rom-strength --rollback
```
