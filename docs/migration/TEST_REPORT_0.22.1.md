# `0.22.1-AICC` Test & Security Verification Report (Checkpoint C6)

- **Plugin Component**: `local_tm_certification`
- **Plugin Version / Release**: `2026121001` / `0.22.1-AICC`
- **Target Production Runtime**: Moodle 3.10.4 / PHP 7.2.24
- **Report Date**: 2026-12-10
- **Scope**: Checkpoint C6 — Automated Simulated Unit/Integration Tests, Static PHP 7.2.24 Compatibility & Lint Audit, Tri-lingual i18n Parity, Security Review, and Real Moodle E2E Status.

---

## Executive Summary

| Verification Track | Status | Result Summary |
| --- | --- | --- |
| **1. Simulated Automated Unit/Integration Tests** | **PASS** | **226 / 226** assertions passed (`0` failures) across 2 standalone CLI suites |
| **2. Static PHP 7.2.24, Lint, i18n & Security Review** | **PASS** | `97 / 97` `php -l` PASS, `0` PHP 7.3+/8.x violations across `21` 0.22.1 files, `0` missing lang keys (`1247 / 1247 / 1247`), all security invariants verified |
| **3. Real Moodle Environment E2E Tests** | **NOT RUN** | **NOT RUN（尚未執行，不得標記為 PASS；待 Owner 於 AICC 站台執行最終驗收）** |

> **Important Distinction**: All passing automated tests below were executed in an in-memory PHP CLI Moodle mock harness (`MockDB`, `MockFileStorage`, mock `\core\lock\lock_config`, mock `quiz_delete_attempt()`). They do **not** substitute for live Moodle 3.10.4 / PHP 7.2.24 E2E acceptance testing on the AICC site.

---

## 1. Simulated Automated Unit/Integration Tests

Executed via PHP CLI with `openssl` and `zip` extensions enabled:
```powershell
$phpdir = Split-Path (Get-Command php).Source
php -d extension_dir="$phpdir\ext" -d extension=openssl -d extension=zip tools/aicc_migration_import_test.php
php -d extension_dir="$phpdir\ext" -d extension=openssl -d extension=zip tools/aicc_0221_regression_test.php
```

### 1.1 `tools/aicc_migration_import_test.php` — **93 / 93 PASS (0 FAILED)**

| Suite | Coverage | Result |
| --- | --- | --- |
| **[A] Archive Store** | AES-256-GCM / HMAC encrypted storage round-trip, tamper rejection, path traversal guard, disk stats | PASS |
| **[B] Package Validator** | v1.0.0 manifest & checksums validation, attachment reads, traversal/backslash/non-whitelist/version/SHA-256 rejection | PASS |
| **[C] Context Matcher & State Fingerprint** | Cert course mapping, role/quiz/answer/attendance/customcert/grade_item matching, non-cert course rejection, state fingerprint mutation detection | PASS |
| **[D] Preview Engine** | Clean package classification, T19 stale skip, username/email split conflict, candidateid mismatch conflict, quiz structure mismatch | PASS |
| **[E] Importer (Groups 1–5) & Rollback** | Full import (`completed`), password hash preservation, AICC protected tables untouched, **T14a** up-front conflict gate (`mig_imp_err_conflicts_blocked` with 0 DB writes), **T14b** Group 5 runtime exception rollback (`status=partial`, 0 partial `quiz_attempts`/`question_usages`, created `stored_file` deleted, other groups committed), **T15** pre-import backup failure abort | PASS |
| **[F] Safe Batch Restorer** | T16 safe restore (delete inserts, revert updates, delete files, clean `mig_map`), T24 post-import edit block, later-batch overlap block, dependent `niduniq` block | PASS |

### 1.2 `tools/aicc_0221_regression_test.php` — **133 / 133 PASS (0 FAILED)**

| Section | Verified Scenarios | Result |
| --- | --- | --- |
| **§7.1 Migration Importer** | Grade Item `#1163` authorized skip (4 learners) recorded in `summaryjson['authorized_skipped_grade_items']` with all 9 audit fields (`package_id`, `source_grade_item_id`, `itemname`, `itemmodule`, `source_userid`, `target_userid`, `actorid`, `reason`, `timestamp`), excluded from `added`/`updated`/`skipped`, all 4 learners' other records (`quiz_attempts`, valid `grade_grades`, `customcert_issues`) imported cleanly; unauthorized Grade Item `#1164` blocked in preview & backend (`mig_imp_err_conflicts_blocked`); package binding mismatch (`package_id` / `source_wwwroot`) rejected (`mig_imp_err_authskip_mismatch`); unresolved Candidate ID conflict blocks preview & backend; 5-way Candidate ID conflict classification (`ACTIVE_USER`, `DELETED_USER_CLEAN`, `DELETED_USER_INPROGRESS_ONLY` with real `attempt#11293` & `quiz#301`, `DELETED_USER_HAS_HISTORY`, `MISSING_USER`); 6-column totals consistency (`add`, `update`, `skip`, `stale_skip`, `authorized_skip`, `conflict`); warnings-only preview has `can_import = true`; `quiz_grades` & `grade_grades` freshness (same timestamp + changed value → `update`, target `timemodified = 0 / NULL` → `update`, target newer than source → `stale_skip`); Safe Restore regression after authorized-skip import | PASS |
| **§7.2 Orphan Cleanup Manager** | Category A (`A_CLEAN_NO_HISTORY`) safe cleanup + `local_tm_cert_orphan_log` audit; Category B (`B_INPROGRESS_QUIZ_ONLY`, `userid=6614`, `attempt=11293`, `candidateid=115475`) native `quiz_delete_attempt()` invocation cleaning Question Engine + File API, `CAT_A_CLEAN` re-verification, `candidateid` release, plus failure path where `quiz_delete_attempt()` throws (retains `candidateid=115475`, logs `failed` audit row); Category C (`C_PROTECTED_HISTORY`) blocked (`orphan_err_protected`) for valued `grade_grades_history` (even when `grade_grades` empty), `customcert_issues`, finished `quiz_attempts`, and practical score; `$CFG->disablegradehistory = 1` & `$CFG->gradehistorylifetime = 30` blocked (`orphan_err_history_untrusted`); `missing_user` blocked by default (`allowmissing = false`), allowed only when `allowmissing = true` AND `CAT_A_CLEAN`; independent `niduniq` cleanup on Cat C deleted user writes masked-only (`A******789`) audit to `local_tm_cert_nidaudit` & `local_tm_cert_orphan_log` with ZERO plaintext NID; independent `pwbackup` cleanup writes ZERO password hash to audit; pre-execution re-check blocks cleanup if protected record appears right before execution | PASS |
| **§7.3 Account Deletion Lifecycle** | Clean user (`local_tm_certification_pre_user_delete` → `deleted=1` → `user_delete_lifecycle::handle_user_deleted`) releases `candidateid`, `niduniq`, `pwbackup` with 3 audit rows, and second call is idempotent (`already_processed`, 0 duplicate audit rows); user with `grade_grades` before core `delete_user()` strips it conservatively retains `candidateid`; user with in-progress `quiz_attempts` NEVER deletes `quiz_attempts` and conservatively retains `candidateid`; failed deletion (`user.deleted = 0`) and missing `pre_user_delete` snapshot both refuse to release `candidateid`; `release_niduniq_for_deleted_user()` + subsequent `handle_user_deleted()` cleans `niduniq` once with exactly 1 masked audit row (0 duplicates) | PASS |

---

## 2. Static PHP 7.2.24, Lint, i18n & Security Review

### 2.1 PHP Syntax Lint (`php -l`)
- **Files checked**: `97` PHP files (`95` under `local_tm_certification/` + `2` test scripts under `tools/`).
- **Result**: **`97 / 97` PASS, `0` syntax errors**.

### 2.2 PHP 7.2.24 Compatibility Audit
- **Files audited**: `21` PHP files touched/introduced in `0.22.1-AICC` (`version.php`, `lib.php`, `db/upgrade.php`, `db/events.php`, `classes/admin_menu.php`, `classes/enrolment_manager.php`, `classes/observer.php`, `classes/orphan_cleanup_manager.php`, `classes/user_delete_lifecycle.php`, all `7` files under `classes/migration/`, `admin/migration_import.php`, `admin/orphan_cleanup.php`, and all `3` lang files).
- **Checks performed (tokenizer-based)**: typed class properties (7.4+), arrow functions `fn()` (7.4+), null coalescing assignment `??=` (7.4+), `match` expressions (8.0+), nullsafe operator `?->` (8.0+), trailing commas in non-array calls/signatures (7.3+), PHP 7.3+/8.x standard functions (`str_contains`, `str_starts_with`, `str_ends_with`, `array_is_list`, `array_key_first`, `array_key_last`, `fdiv`, `get_debug_type`).
- **Result**: **`0` violations** (3 tokenizer matches on `context_matcher::match()` were confirmed to be a static method name, valid in PHP 7.2.24).

### 2.3 Tri-lingual i18n Parity (`en`, `zh_tw`, `zh_cn`)
- `local_tm_certification/lang/en/local_tm_certification.php`: **1,247 keys**
- `local_tm_certification/lang/zh_tw/local_tm_certification.php`: **1,247 keys**
- `local_tm_certification/lang/zh_cn/local_tm_certification.php`: **1,247 keys**
- **Missing keys across all 3 locales**: **`0`**.

### 2.4 Security Invariants Audit

| Security Invariant | Verified Target(s) | Result |
| --- | --- | --- |
| Site Admin gate (`is_siteadmin()`) + CSRF (`require_sesskey()`) on all POST actions | `local_tm_certification/admin/migration_import.php`, `local_tm_certification/admin/orphan_cleanup.php` | **PASS** |
| Zero raw SQL `DELETE` / `delete_records` on `quiz_attempts` or `question_*` (uses Moodle native `quiz_delete_attempt()` only) | `local_tm_certification/classes/orphan_cleanup_manager.php`, `local_tm_certification/classes/user_delete_lifecycle.php` | **PASS** |
| Zero automatic orphan cleanup calls during plugin upgrade | `local_tm_certification/db/upgrade.php` | **PASS** |
| Zero plaintext National ID or password hash in summaries/audit logs | Verified statically + asserted in `§7.2.6`, `§7.2.7`, `§7.3.5` | **PASS** |
| Zero modifications to Site A (`D:\aicc-moodle-qa\worktree-site-a`), Moodle Core, Theme, or VMs | Workspace boundary strictly enforced | **PASS** |

### 2.5 Defects Found & Fixed During Checkpoint C6
1. **`local_tm_certification/classes/migration/preview_engine.php` (lines 487–488)**: `CANDIDATE_CONFLICT_DELETED_USER_INPROGRESS_ONLY` details string read `$ia['attemptid']` and `$ia['quizid']` instead of the canonical keys `'attempt_id'` and `'quiz_id'` returned by `orphan_cleanup_manager::inspect_user()`, causing `attempt#0(quiz#0,...)` in conflict details. Fixed to `$ia['attempt_id']` and `$ia['quiz_id']` and verified by regression assertion `7.1.5c`.
2. **`local_tm_certification/lang/zh_cn/local_tm_certification.php`**: Added 14 pre-existing `privacy:metadata:niduniq*` / `privacy:metadata:nidaudit*` / `privacy:path:nationalid*` keys to bring tri-lingual parity to `1247 / 1247 / 1247` (`0` missing).

---

## 3. Real Moodle Environment E2E Tests

> **Status: NOT RUN（尚未執行，不得標記為 PASS；待 Owner 於 AICC 站台執行最終驗收）**

The following real-environment checks remain **NOT RUN** and must be executed by the Owner on the live AICC Moodle 3.10.4 / PHP 7.2.24 site before production sign-off:
- [ ] **NOT RUN** — Upgrade plugin to `0.22.1-AICC` (`2026121001`) via Moodle Admin Notifications and verify `local_tm_cert_orphan_log` XMLDB table creation with zero auto-cleanup side effects.
- [ ] **NOT RUN** — Dry-run preview and execute real Site A migration package on AICC site with Grade Item `#1163` authorized skip and verify 4 learners' course records + audit summary.
- [ ] **NOT RUN** — Inspect and clean real orphan record (`userid=6614`, `attempt=11293`, `candidateid=115475`) via `admin/orphan_cleanup.php` using real Moodle 3.10.4 `quiz_delete_attempt()` and verify Question Engine + File API + `\mod_quiz\event\attempt_deleted` + `local_tm_cert_orphan_log`.
- [ ] **NOT RUN** — Verify real Moodle `delete_user()` flow triggers `local_tm_certification_pre_user_delete` + `\core\event\user_deleted` observer with conservative retention on graded/in-progress users and clean release on clean users.
- [ ] **NOT RUN** — Verify Safe Restore on a test import batch on AICC staging/test environment.
