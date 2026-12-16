# R02 Phase-1 Independent Code Review (re-review of current working tree)

| Item | Value |
|---|---|
| Date | 2026-12-16 |
| Repo | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02` |
| Branch | `feature/aicc-r02-dashboard-phase1` |
| Base | `8ea8f78` / `0.27.5-AICC` (HEAD is still this commit) |
| Target | `0.28.0-AICC` / `2026121610` (`version.php` already bumped) |
| Current uncommitted tree | 20 modified tracked files (docs, evidence JSON, `dashboard_helper`, `instructor_stats`, `material_*`, `my_courses_view`, `lib.php`, `material_file.php`, lang en/zh_tw/zh_cn, CSS, `version.php`, one tool test) + untracked `r02_cohort.php`, `r02_stats.php`, `my_courses_export.php`, `tools/aicc_r02_cohort_test.php`, `artifacts/` |
| Spec | `R02-SPEC.md`, `R02-OWNER-DECISIONS.md`, `R02-METRIC-MATRIX.md`, `R02-FILTER-EXPORT-MATRIX.md` |
| Reviewer | Independent; did not implement. Only this report file was written. No product, test, or docs file was modified. |

This report **replaces** the earlier `R02-CODE-REVIEW.md`. That review was stale on two points (historical quiz fill, certificate ordering); both are re-read and re-judged below against the current code.

## Method

- Read the four spec files, then the current `r02_cohort.php`, `r02_stats.php` (all of it, with focus on `historical_events()` lines 202-334), `my_courses_export.php`, and the full diffs of `instructor_stats.php`, `dashboard_helper.php`, `my_courses_view.php`, `material_*`, `material_file.php`, `lib.php`, `version.php`, lang files, CSS.
- Read supporting code: `dashboard_date_filter.php`, `permissions_manager.php` (`user_has_identity`, `user_can_*`), `material_guard.php`, `session_manager.php` validation, `assessment_manager::get_components/ensure_blueprint`, `national_id_helper::csv_neutralize`, `my_courses.php`.
- Executed with PHP 7.2.34 (`D:\aicc-moodle-qa\runtime\php72\php.exe`):
  - `tools\aicc_r02_cohort_test.php` -> `FAIL=0` (C1-C6, 20 PASS lines)
  - `tools\aicc_material_center_policy_test.php` -> `pass=37 fail=0`
  - `tools\aicc_0232_regression_test.php` -> `PASS 14/14`
  - `php72 -l` on every changed/new PHP file (all 14 tracked-modified PHP files, 4 new product/tool files, 6 `artifacts/*.php` QA scripts): **No syntax errors** in all.
- grep for PHP 7.3+/8 functions (`array_key_first/last`, `is_countable`, `str_contains`, `str_starts_with`, ...) in changed files: none.
- Not run: any production or VM verification (explicitly out of scope).

## Verdict

**Approve** (updated after the post-review fix; originally "Approve with conditions" because of P2-1, now closed - see "Post-review fix verification" at the end).

**P1 count: 0. Open P2 count: 0.**

*Original verdict text below is kept for history.*

**Approve with conditions (original).**

Core R02 math, scope, ACL, export, materials, and historical fill behave per spec in the current tree. One P2 remains (a per-level chart row that can show a numerator/denominator that contradicts the displayed period pass rate). It should be fixed or explicitly accepted by Owner before sign-off; it is not a data-correctness bug in the stored metrics. The previous review's quiz-fill P2 and certificate-order P2 are **closed** by current code.

## Requirement checklist

| Check | Result |
|---|---|
| `userid+certlevel` first-attempt / first-pass; full-history dedupe, then date window | **Pass.** `r02_stats::summary()` builds all events, `r02_cohort::reduce()` once with no window, then `summarize($cohorts, $from, $to)` filters on `first_attempt_ts` / `first_pass_ts`. Tie-breaks deterministic. CLI C1-C6 pass. |
| Period pass rate = ever-passed among first-attempt-in-window | **Pass.** `r02_cohort.php:142-153` rate cohort = first attempt in window; numerator = `ever_passed` regardless of when the pass happened. C6: "2025 period passes=1 but ever-pass rate=2/2". "All" period uses the all-history summary (`r02_stats.php:62-63`). Not period passes / period attempts. |
| Instructor home site-wide; cards not clickable; no Excel; `aicc_stat` ignored | **Pass.** `dashboard_helper.php:1177-1198`: `summary(0,…)`, `$filter['stat'] = ''`, `render_r02_stat_cards(..., false, [])` renders plain `div` cards; no export link; no detail table. |
| My courses personal scope; detail ACL | **Pass.** `my_courses_view::render_personal_stats()` always uses the logged-in `$userid`; no instructor-id request parameter. Page gate `user_can_instruct() \|\| user_can_manage()` (`my_courses.php:23`). Personal historical fill returns `[]` (`r02_stats.php:207-211`), so no invented attribution. Cumulative detail ignores period; rate detail uses period (`r02_stats.php:111-114`). |
| Excel ACL and formula neutralization | **Pass.** `my_courses_export.php`: `require_login()`, same ACL, guests fail `user_has_identity`; rows always from `$USER->id`; `write_string` + `csv_neutralize()` on every header and cell (`= + - @ TAB CR`). No national id, password, token. |
| `/my/` date-filter URLs | **Pass.** `dashboard_filter_url()` returns `/my/` for `mydashboard` layout / `my-index` pagetype. Used for instructor home and examinee panel; `render_form` preset chips and the GET form both derive from the action URL; stat param cleared on instructor home. Sidebar/login landing still `/`. |
| Historical fill: open/absent/cancelled roster rows not reintroduced | **Pass.** `enrolled_level_keys()` (lines 179-194) takes **every** `local_tm_cert_enrols` row joined to a session, no status filter; `events()` also adds keys of valid events. `historical_events()` skips any `$seen` key for both certificate and quiz. |
| Historical fill: quiz-only fail-then-pass can pass | **Pass (previous P2 closed).** Lines 280-306: every finished, non-preview attempt for a not-yet-seen key is emitted with its own `passed`; `$seen` is marked only in a second loop after all attempts are emitted. `reduce()` then yields `first_attempt_ts` = earliest attempt, `first_pass_ts` = earliest passing attempt, `ever_passed` true, result "pass". |
| Historical fill: earliest certificate date | **Pass (previous P2 closed).** SQL ends `ORDER BY ci.timecreated ASC, ci.id ASC` (line 230); the first row per key wins and `$seen` blocks later certs and quiz fill. Certificate wins over quiz, as spec requires. |
| R02-11 examinee all mapped levels without enrol | **Pass.** `material_access::may_read_level()` passes `isexaminee` into `material_policy::may_read_level()`; no enrolment is created. Policy tests `POL-EXAMINEE-ALL` / `POL-EXAMINEE-BLOCK` pass. |
| R02-11 guests / non-examinee not expanded | **Pass.** `user_has_identity()` returns false for guests; blocked (deleted/suspended/nologin) accounts return false first. Non-examinee, non-instructor still uses approved-roster grant only. |
| R02-11 instructor library instructor-only | **Pass.** `may_read_instructor_library()` unchanged; requires instructor identity. `may_read_cm()` routes the zone course to it unless the zone overlaps a level course. |
| R02-11 quizzes not opened | **Pass.** `supported_modules()` is `resource/folder/url`; `material_file.php` accepts only `resource`/`folder`; guard still skips quiz/attendance scripts. |
| `material_file.php` backend ACL | **Pass with P3 notes.** `may_read_cm()` runs before serving; level resolved from the mapped course; modname limited; `..` rejected in filepath. The relaxed visibility check is the intended R02-11 consequence (see P3-1/P3-2). |
| PHP 7.2 compatibility | **Pass.** `php72 -l` clean on all changed/new PHP; all three CLI tests run under 7.2.34; no 7.3+/8-only functions or syntax found. |
| No DB schema change | **Pass.** `local_tm_certification/db/` untouched (`git status` empty). `version.php` is metadata only. No new tables, no writes in R02 stats (`get_components` is used without `ensure_blueprint`, so no lazy seeding). |
| Password-bridge files not broken | **Pass for this diff.** `classes/bridge/*`, `login.php`, `forgot_password.php`, `lang_switch.php` unchanged. `lib.php` diff is one critical-CSS line. `aicc_0232_regression_test` 14/14 including `ENH002-NO-CFG` and `SEC-*`. |
| No Admin phase-2 (R02-06 / R02-07) | **Pass.** Manage dashboard, student/instructor/venue Admin stats, certificate-stats removal are not touched. No 7-tab removal. |
| R02-10 naming leftovers in plugin user-visible strings | **Pass.** `dashboard_home_title*`, `dash_*_title` in en / zh_tw / zh_cn use "AI Collaborative Robot" / "AI協作型機器人" / "AI协作型机器人". A case-insensitive scan of the whole plugin for `Cobot`, `機械手臂`, `机械手臂`, `協作型機械` finds nothing. |
| No out-of-scope refactors | **Pass with P3-6.** Changes are confined to R02 files plus shared render helpers and the BUG-20261216-AICC-R02-01 filter URL fix. |

## Findings

### P1

None.

### P2

#### P2-1 [CLOSED - see Post-review fix verification] Per-level chart row shows "passed/attempts" next to a rate that does not equal that fraction when a period is selected

**Where:** `local_tm_certification/classes/dashboard_helper.php:1579` (`render_stat_levels()`), fed by `r02_cohort::summarize()` `levels` (`r02_cohort.php:140-171, 182-188`) via `r02_stats::summary()` (`r02_stats.php:38-51`). Used on instructor home and in My courses.

**What happens:** per level, `attempts` = cohorts whose **first attempt** is in the window; `passed` = cohorts whose **first pass** is in the window; `rate` = ever-passed among the first-attempt cohort. The row prints `passed/attempts · rate`. Example (the C6 case): 2025 window, 2 first-time candidates, 0 first passes dated 2025, both eventually passed -> `0/2 · 100%`. The fraction reads as a pass-rate numerator/denominator and contradicts the percentage, which is the exact confusion R02-08 forbids ("期間通過率 != 期間通過人次 / 期間檢定人次"). With the "All" filter it is consistent, so it will only surface on Owner QA with a period chip.

The monthly chart was already changed to show attempts only (`:1541`), and the card carries the rate note; the level list was left with the old format.

**Suggested fix (not applied):** show attempts and passes as separate labelled values (e.g. "first attempts N · first passes M · rate X%"), or show `ever-passed/attempts · rate` for the rate and a separate first-pass count.

**Closed since the stale review:**

- *Previous P2-1 (historical quiz fill recorded only the first finished attempt):* **closed.** See checklist; all finished attempts are emitted before `$seen` is marked.
- *Previous P2-2 (certificate fill had no earliest-issue order):* **closed.** `ORDER BY ci.timecreated ASC, ci.id ASC` is present.
- *Previous P2-3 (ended sessions with `instructorid = 0` omitted):* **downgraded to P3-4.** `session_manager` validation now rejects `instructorid <= 0` (`session_manager.php:366-368`), so such rows can only be legacy data.

### P3

#### P3-1 Material gateway no longer honours Moodle availability restrictions (still open, carried over)

**Where:** `material_catalog.php:136-139, 175-177`; `material_file.php:76-100`. `uservisible` and `available` checks were removed so unenrolled examinees can read. Module `visible`, `deletioninprogress`, and section `visible` are still required. Any examinee who can guess a `cmid` of a level-course resource/folder with an availability condition (date, group, completion) can fetch it. Acceptable under R02-11 "all mapped levels", but Owner should know it is a deliberate bypass.

#### P3-2 Backend does not check course visibility; catalog does

`material_catalog::level_rows()` returns state `hidden` with no items for a hidden mapped course, but `material_file.php` / `may_read_cm()` never check `course.visible`. This is not a regression (modinfo `uservisible` never covered course visibility), but catalog and backend disagree.

#### P3-3 Historical quiz fill uses only the first active quiz component, no legacy-config fallback

**Where:** `r02_stats.php:252-262`. `instructor_stats::load_components()` falls back to `written_quiz_cmid_*` / `written_pass_*` plugin config when no blueprint rows exist, and requires all quiz components. `historical_events()` calls `assessment_manager::get_components()` only, takes the first quiz component, and silently skips the level if there are no blueprint rows. Only matters for sites with unseeded blueprints or multi-quiz levels.

#### P3-4 Ended sessions with `instructorid = 0` excluded site-wide (legacy only)

`instructor_stats.php:555` (`instructorid <> 0`). Because `enrolled_level_keys()` still includes their roster rows, cert/quiz fill cannot recover those users either. New sessions cannot have `instructorid = 0`, so this affects legacy rows only. Confirm on production data (not verified here).

#### P3-5 Historical rows have no role filter

Certificates issued to, or finished non-preview quiz attempts by, any non-deleted user in a mapped course count as site-wide attempts, including test accounts, staff, or instructors. Suspended users are kept. Not covered by the spec; flag for Owner data sampling.

#### P3-6 Minor scope drift in the shared session row

`dashboard_helper.php:1610-1625` now shows level label and instructor name on every session row (manage, instruct, examinee) and switches the headcount to approved-only. Approved-only headcount is in the metric matrix; level/instructor display is not in the R02 spec. Low risk, but it is a visible change for examinees.

#### P3-7 Export `Source` column prints raw internal codes

`my_courses_export.php:76` writes `first_attempt_source` (`enrol`). Personal export only contains `enrol` rows, so it is harmless today; it should be a localized label if cert/quiz rows ever reach this export.

#### P3-8 Export is a plain GET without sesskey

Read-only, own data, guests/examinees denied. Optional hardening only.

#### P3-9 Test and cost gaps

- No automated test covers `historical_events()` / `enrolled_level_keys()` (DB-dependent), `export` ACL, or `details()` period behaviour. The two closed P2 fixes are not regression-protected by `tools/`.
- Instructor home runs `collect_valid_events(0)`, the roster-key query, certificate queries, and all finished quiz attempts per mapped level on each load; personal My courses still runs `enrolled_level_keys()` before `historical_events()` returns `[]`.
- Rate is clamped to 100% in `r02_cohort::rate_value()`; this should never trigger and would mask a bug if it did.

#### P3-10 Stale docblocks

`r02_stats.php:196-201` says "no valid enrol attempt" while the skip set is any roster row. `instructor_stats.php` has two stacked docblocks above `load_sessions_scope()` (around lines 538-549) and a leftover older one above the legacy method.

#### P3-11 Accepted trade-off

A user with any roster row for a level (including a still-open retake) is suppressed from cert/quiz historical fill until a valid ended attempt exists. This matches the Owner rule not to reintroduce open/absent/cancelled via quiz/cert.

## What looks correct

- `r02_cohort` is pure, DB-free, PHP 7.2-safe, and implements first attempt / first pass / ever-passed / monthly first-attempt bucket correctly; the window is applied only after the full reduce.
- Cumulative cards (sessions, attempts, passed) ignore the period; rate switches between all-history and period cohort exactly as `R02-METRIC-MATRIX.md` specifies; zero denominator renders the existing "—".
- `historical_events()`: pre-seeded roster/valid-event keys; certificates ordered earliest-first and mark `$seen`; quiz attempts emitted per attempt, scored with `sumgrades/quiz.sumgrades*quiz.grade` against the component pass score (60 default), then marked seen; deleted users dropped; `instructorid`/`sessionid` left 0, so no fabricated instructor.
- Personal scope: `load_sessions_scope($id)` filters `instructorid = :userid` and ended status; summary, details, and export share the same cohort source; Owner-documented cross-instructor attribution rule is implemented.
- Instructor home cannot be turned into a drill-down by a crafted `aicc_stat`; no export control exists on that page.
- Detail table handles rate vs attempts vs passed result labels (pass / fail / pending) without marking unfinished rows as fail; sessions detail ignores the period.
- Excel: single sheet, one row per user+level first attempt, period-filtered, seven columns as specified, formula neutralization on all cells.
- Materials: policy, access, catalog, and file gateway are consistent; no enrolment writes; quiz/attendance paths unchanged.
- No DB, no bridge, no Admin phase-2; BUGFIX/FEATURE logs updated with the `/my/` filter prevention rule and the in-progress R02 entry.

## Residual not verified

- Owner live UI (`T-UI`), live material access with real Moodle courses, and two-site password sync (`T-BRIDGE`).
- Real data: existence of `instructorid = 0` ended sessions, multiple customcert issues per user/course, quiz-only fail-then-pass users, test/staff accounts in mapped courses, availability restrictions on level-course materials, whether blueprint rows are seeded on all levels.
- Moodle site name, course names, issued certificates, and appearance custom strings (R02-10 outside the plugin lang pack).
- No production or VM verification was attempted; this review covers the local working tree and local CLI tests only.

## Post-review fix verification

Date: 2026-12-16. Scope: only the files below, re-read after GM's fix. No product code modified.

| File | Observation |
|---|---|
| `classes/r02_cohort.php` `summarize()` (lines 180-189) | Published `levels[]` now carries `ratepassed` (ever-passed among first-attempt-in-window) next to `attempts`, `passed` (period first-pass count, unchanged) and `denominator`. `rate = ratepassed / ratecohort`. `ratecohort` and `attempts` are incremented together (lines 146-153), so `ratepassed/attempts` is exactly the fraction behind `rate`. |
| `classes/r02_stats.php` empty-level fallback (lines 42-49) | Fallback row for levels with no data now includes `'ratepassed' => 0` with the other zero fields; no undefined index. |
| `classes/dashboard_helper.php` `render_stat_levels()` (lines 1575-1584) | Displays `ratepassed/attempts · rate`. `$row['passed']` is used only as a backward-compatible fallback when `ratepassed` is absent from the row; `summary()` always supplies it, so the first-pass count is no longer shown as the numerator. |
| `tools/aicc_r02_cohort_test.php` `C2-2025-LEVEL` | Asserts for the 2025 window: `attempts = 1`, `passed = 0`, `ratepassed = 1`, `rate = 100%`. This is the exact `0/N · 100%` contradiction from P2-1, now regression-protected. |

Run (PHP 7.2.34):

- `php72 -l` on `r02_cohort.php`, `r02_stats.php`, `dashboard_helper.php`: **No syntax errors** in all three.
- `tools\aicc_r02_cohort_test.php`: all PASS including `C2-2025-LEVEL`, **`FAIL=0`**, exit 0.

Result:

- **P2-1 (level-row numerator/rate mismatch): CLOSED.** The 2025 example now renders `1/1 · 100%` instead of `0/1 · 100%`; with the "All" filter the numbers are unchanged. Monthly chart and cards were not affected.
- **New P1 count: 0.** No new P1/P2 introduced by the fix (the `passed` fallback in the renderer is harmless dead path).
- **Remaining P1: none. Remaining P2: none.** All P3 items above (P3-1 .. P3-11) are unchanged by this fix and still apply.
- **Overall verdict: Approve** (P1 = 0, open P2 = 0).
