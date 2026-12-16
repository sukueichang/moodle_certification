# AICC R02 Phase-2 — Independent Code and Statistics Review

| Item | Value |
|---|---|
| Date | 2026-12-16 |
| Repo | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02` |
| Branch | `feature/aicc-r02-dashboard-phase1` |
| Baseline | `9577551` — `fix(r02): make My courses cards follow the selected period` |
| Target | Plugin tree vs that commit. The review ran before the later version bump to `0.29.0-AICC` / `2026121611`. |
| Reviewer | Independent. Did not implement. Product, tests, and docs were not modified. Only this report was written. No commit. |
| Live QA | `http://127.0.0.1:8080`. Browser was already signed in as User Admin. Pages were read only. No credentials, cookies, or sesskeys are recorded here. |

## Verdict

**PASS**

The previous Major defect is **closed**. Card totals, the venue list, and venue Excel now share one physical-venue grouping. Earlier requested fixes still hold. No new blocker or major was found. Remaining items are minor or live-data limits.

## Scope compared with `9577551`

Tracked plugin diffs: `admin/instructors.php`, `admin/sessions.php`, `admin/venues.php`, `admin_menu.php`, `dashboard_date_filter.php`, `dashboard_helper.php`, lang en/zh_tw/zh_cn, `styles/ops_pages.css`, `tools/aicc_r02_r03_r06_static_check.php`.

Untracked product files: `admin/stats_export.php`, `admin/students.php`, `classes/r02_admin_stats.php`.

Unchanged from `9577551`: `classes/r02_stats.php`, `classes/my_courses_view.php`, `my_courses_export.php`, `version.php`. Local QA plugin copies of the reviewed files match the working tree.

PHP 7.2 lint is clean on the reviewed PHP. `tools/aicc_r02_r03_r06_static_check.php` reports 14 PASS. Moodle 3.10 treats `get_records_sql(..., 0, 0)` as unlimited, so `get_instructor_users_from_mapping(0)` does not truncate.

## Venue major

**Closed.**

The previous defect was: dashboard venue cards and venue Excel counted physical venues grouped by non-empty `venuecode`, while `admin/venues.php` still listed one row per level record.

Current behaviour:

- `r02_admin_stats::physical_venues()` groups non-empty codes as `code:UPPER(TRIM(code))`. Empty or whitespace-only codes stay `id:{venueid}` and are not merged by name.
- `summary()` counts `venue_rows()`. `admin/venues.php` lists `venue_rows()`. `stats_export.php` `kind=venues` exports `venue_rows()`.
- Each listed physical row still exposes edit and delete links for every underlying level id.
- The page states the grouping rule, including that empty codes stay separate.

Live year QA, User Admin:

| Surface | Count |
|---|---:|
| Catalog level records | 10 |
| Distinct non-empty codes | 10 |
| Empty-code records | 0 |
| Card 累計考場數 | 10 |
| Unfiltered year list | 10 (`共 10 筆`) |
| Venue Excel year | 10 data rows |
| Card 期間新增考場 | 10 |
| `new=1` list | 10 |
| `new=1` Excel | 10 data rows |
| Card 活躍考場 | 1 |
| `activity=active` list | 1 (`QAVENUE1`) |

Each live list row currently has one level, so this QA set cannot show a same-code merge. The grouping path is in code. After this review, the catalog still has 10 unique codes and 0 empty codes.

## Requested checks

| Check | Result | Evidence |
|---|---|---|
| Venue list is one row per physical venue from `venue_rows()` | Pass | `admin/venues.php` loads `$physicalvenues = r02_admin_stats::venue_rows(...)` and renders that array. Live year list is 10 physical rows. |
| Card totals, list row count, and venue Excel use the same grouping | Pass | Cards use `summary()` → `count(venue_rows())`. List count is `count($physicalvenues)`. Excel `kind=venues` writes `venue_rows()`. Live year: 10 / 10 / 10. Active card/list both 1. |
| Edit/delete remain available for each underlying level record | Pass | List actions iterate `$physical['rowids']` and emit 編修 / 刪除 per level id. Live rows show `編修 初級` / `刪除 初級` (and `中級` on QA0241). Add/edit form is still above the list. |
| Empty venue codes stay separate and are not merged by name | Pass in code; not live | Empty code key is `id:{venueid}`. Several live venues share the name `QA Map Manual` but have different codes, so they remain separate rows. QA currently has 0 empty-code rows. |
| `qual=valid` drill-down includes expiring | Pass in code; live overlap not exercised | `instructor_rows()` keeps `valid` or `expiring` when `qual=valid`. Card link is `qual=valid`. Summary adds expiring into the valid card. Live year: valid card 2, expiring 0, `qual=valid` list 2 (QA InstA, QA InstB). |
| New instructor/venue cards use `new=1` | Pass | Cards pass `new=1`. Both list pages and Excel honour `onlynew`. Live year: instructors 4 = 4 list headings = 4 Excel rows; venues 10 = 10 list = 10 Excel rows. |
| Migrated dates are not import-day fallbacks | Pass in code; not live | Mapped candidate, instructor-level, venue, and user timestamps go through `kept_source_date()`, which drops a same-calendar-day import fallback. QA `local_tm_cert_mig_map` has 0 user rows and 0 venue rows. |
| Unknown first dates are excluded from a period inactive pool | Pass | `in_pool()` returns false when a period end exists and `first_ts <= 0`. 2024 inactive instructors/venues were 0. No 2024-pool row had unknown first date or a first date after period end. Live unfiltered lists label out-of-pool rows `不在本期母體` rather than inactive. |
| Admin shared cards stay cumulative and match instructor home | Pass | Admin and instructor home both call `r02_stats::summary(0, from, to)` without period cards. Live admin year: 累積檢定場次 15, 累積檢定人次 40, 累積通過人次 26, 期間通過率 65.7%. Year attempts detail is 40 rows, matching the cumulative card, not the period first-attempt pool of 35. Shared Excel year is 40 data rows. Saved instructor-home year capture shows the same 15 / 40 / 26 / 65.7%, not clickable, no Excel. |
| My courses period cards remain intact | Pass | `my_courses_view.php` and `r02_stats.php` are unchanged from `9577551`. Personal stats still call `summary(..., true)` and period labels. Saved QA InstA year capture: 檢定場次 3, 檢定人次 3, 通過人次 1, 通過率 33.3%; English labels Certification sessions / attempts / Passes / Pass rate. CLI year personal totals match. Admin My courses year keeps the period labels; this signed-in manager has no personal sessions, so the live admin page shows 0 / 0 / 0 / —. |
| City names on the admin dashboard are escaped with `s()` | Pass | `render_admin_stat_cards()` prints `s($city)` and `s($labels[$code] ?? $code)`. Live year line: `各縣市考場數：Kaohsiung 1 · Taipei 8 · 未填縣市 1`. Venue list also escapes code, name, levels, and city. |
| Admin management cards and shared detail/Excel require `user_can_manage()` | Pass | Management cards, shared detail, and shared Excel link render only when `user_can_manage()`. `students.php`, `instructors.php`, `venues.php`, and `stats_export.php` require `user_can_manage()`. Anonymous requests to those pages and exports redirect to login. Saved approve-only year dashboard keeps shared cards and the session list, and omits 管理統計, detail links, and Excel. Approve-only students and shared export bodies are access-denied. Instructor admin export is denied. The local QA approver currently also has manage identity, so that account seeing management UI is an environment overlap, not an ACL hole. |

## Findings

### Blocker

None.

### Major

None. The venue grouping mismatch is closed.

### Minor

1. **`admin/venues.php` prints the venue-identity note twice.** The same `dash_admin_venue_identity_note` is echoed above the date filter and again above the result count. Readable, but duplicated.

2. **Period 全部 treats every dated student/instructor/venue as new-in-period.** `in_window()` is unbounded when both ends are null, and `new_in_period` only requires `first_ts > 0`. CLI: 60/60 students are “new” under 全部.

3. **Non-migrated students can still take `local_tm_cert_candidates.timecreated` as the original date.** Mapped migration users blank that timestamp through `kept_source_date()`. Unmapped bind/import paths are not covered. Migration map is empty on this QA site, so the mapped path was not live-checked.

4. **Qualification and venue-enabled status are current-state.** A historical chip still shows today’s qualification mix and venue enablement. The on-page note already says qualification is separate from activity.

5. **Admin instructor rows recompute personal `r02_stats::summary()` once per instructor.** Correct for the My courses scope, but cost grows with instructor count.

6. **`version.php` is still `0.28.0-AICC` / `2026121610`.** Behaviour changed; the version was not bumped in this tree.

7. **No automated test covers physical-venue grouping, empty-code isolation, or card/list/Excel count equality.** PHP 7.2 lint and the static filter check passed. No new DB tables or fields.

8. **`admin/sessions.php` remains reachable by approve-only users.** List stats are manage-or-approve. Session Excel stays manage-only. This matches the earlier ACL note and is not a new defect.

9. **zh_tw dashboard city names remain stored English values.** They are escaped. Display localisation was already noted as out of the current stats fix.

## Residuals and limits

- Same-code multi-level merge was not visible on current live data: 10 catalog rows, 10 distinct codes, 0 empty codes. Grouping is verified from `physical_venues()` / `venue_key_from_parts()` and from the live 10 = 10 = 10 alignment.
- Empty-code non-merge is code-verified only.
- Migrated-date fallbacks were not live-verified: `local_tm_cert_mig_map` has no user or venue rows.
- `qual=valid` including expiring was not live-overlapped: expiring count is 0.
- Instructor home and QA InstA My courses were not re-opened in this signed-in admin browser. Those surfaces are unchanged from `9577551` plus the saved year captures and CLI totals.
- Approve-only ACL was not re-created in this session. Code gates plus the saved approve-only captures were used. Temporary approve-only accounts were not created.
- No VM, production, or Site A check.
- Saved `artifacts/aicc-r02-phase2/http/admin-venues.html` is a pre-fix capture: per-row 編修, no `共 10 筆`, no per-level action labels. Live pages after the fix were used instead.

## Method

- Read the current `r02_admin_stats.php`, `admin/venues.php`, `admin/stats_export.php`, `admin/instructors.php`, `admin/students.php`, `admin/sessions.php`, and the admin/instructor render paths in `dashboard_helper.php`.
- Diffed the working tree against `9577551`.
- Bootstrapped local QA CLI counts for site/admin/personal stats, venue grouping, qualification filters, and the 2024 inactive pool.
- Read live admin dashboard, venue list (`year`, `year+new=1`, `year+activity=active`), instructor `qual=valid` and `new=1` lists, shared attempts detail, and My courses year.
- Downloaded live admin Excel in-session and counted sheet data rows: venues 10, venues `new=1` 10, instructors `new=1` 4, shared 40.
- Anonymous HTTP checks used no stored session.
