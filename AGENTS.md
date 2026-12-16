# AGENTS — local_tm_certification

AI coding agents: follow this repo’s existing SOP. Do not invent a parallel process.

## Before any code change

1. Read [`docs/BUGFIX_LOG.md`](docs/BUGFIX_LOG.md) top checklist + recent entries.
2. Confirm scope against [`moodle_certification_plugin_prd.md`](moodle_certification_plugin_prd.md) or [`docs/P8_P10_ADDENDUM.md`](docs/P8_P10_ADDENDUM.md).
3. Append an in-progress entry to [`docs/FEATURE_LOG.md`](docs/FEATURE_LOG.md) (or a BUGFIX entry when fixing a defect).

Full SOP: [`docs/DEV_WORKFLOW.md`](docs/DEV_WORKFLOW.md). RD gates: [`docs/RD_DEVELOPMENT_WORKFLOW.md`](docs/RD_DEVELOPMENT_WORKFLOW.md).

## Acceptance gate

- User replies **`ok`** / **`測試無誤`** / **`測試無誤了`** → then commit → push → open/update PR.
- Until that signal: do **not** commit, push, or open a PR unless the user explicitly asks.

## Package Moodle zip (Windows — hard rule)

Moodle rejects zips whose internal paths use `\`. On Windows:

1. Use **only** `tar.exe` (see `DEV_WORKFLOW.md` §4).
2. Never use `Compress-Archive` or `[System.IO.Compression.ZipFile]::CreateFromDirectory`.
3. Before upload, verify zero zip entries contain `\`.

```powershell
tar.exe -a -c -f local_tm_certification.zip -C "<repo-root>" local_tm_certification
```

If Moodle says it cannot detect the plugin type, check zip path separators first.

## Implementation invariants

- Do not hard-code Moodle role shortnames; use plugin settings / capabilities.
- Bump `local_tm_certification/version.php` when DB or behaviour needs an upgrade.
- Keep `lang/en` + `lang/zh_tw` in sync (and `zh_cn` when that tree is maintained).
- After features/bugs: update FEATURE_LOG / BUGFIX_LOG; keep preventive rules in the BUGFIX checklist.

## Gradebook empty / students missing

Remind: Site admin → Grades → General settings → **Roles that are graded** (`gradebookroles`) must include student roles. See also BUGFIX `attendance_update_users_grade` (0.11.10).

## Instructor account bridge (TM Online Training × AICC)

- **Approved spec:** [`docs/p1-instructor-integration/FINAL_APPROVED_SPEC.md`](docs/p1-instructor-integration/FINAL_APPROVED_SPEC.md)
- **Design index:** [`docs/p1-instructor-integration/README.md`](docs/p1-instructor-integration/README.md)
- **P0 evidence / closure:** [`docs/p0-instructor-integration/P0-CLOSURE.md`](docs/p0-instructor-integration/P0-CLOSURE.md)
- Do **not** merge Site A and AICC product branches. P2–P6 coding is on the three feature branches only.
- **Owner-approved decisions D1–D19** (D15–D19 approved 2026-12-16) live in `FINAL_APPROVED_SPEC.md` §2: D15 asymmetric password rule (AICC down → TM may still change passwords; TM down → AICC instructors must not; no plaintext/hash queue; no AICC local backup password); D16 tiered LDAP/SAML2 (`LDAP_SAML2_SCOPE.md`; LDAP instructors: login + SSO + field-locked profile sync only; bridge password change/reset always refused with “contact company MIS”; no LDAP password-change compatibility work; LDAP runtime for login/SSO/fields = 待實機驗證; saml2 out of bridge scope); D17 uids 170/237/297; D18 Username post-hoc revert exception (cron every minute); D19 ON→OFF revokes bridge-dependent instructor WS tokens only.
- **Three plugins / branches (never merge into each other):** TM `local_tm_certification` ← `feature/instructor-bridge-tm`; AICC `local_tm_certification` ← `feature/instructor-bridge-aicc`; `auth_tm_instructor` (AICC only) ← `feature/auth-tm-instructor`. Docs live on `docs/p1-instructor-integration-spec`. Versions/commits/SHA: `P6_DELIVERY.md`.
- Rebuild zips on Windows with **`tar.exe` only** (see above); zips are gitignored, never commit them.
- Owner docs: [`P7_OWNER_MIN_SOP.md`](docs/p1-instructor-integration/P7_OWNER_MIN_SOP.md), [`GO_LIVE_CHECKLIST.md`](docs/p1-instructor-integration/GO_LIVE_CHECKLIST.md). Never fill runtime results as PASS on the GM's/Owner's behalf.
- Current packages: see [`docs/p1-instructor-integration/P6_DELIVERY.md`](docs/p1-instructor-integration/P6_DELIVERY.md). **NOT READY FOR PRODUCTION ENABLE/DEPLOY**. Owner has authorized **P7 Owner manual install and live acceptance only**; that is not production-enable approval. Integration stays OFF until Owner completes the required checks.
- Read-only production inventory: `tools/instructor_bridge_inventory/` + `docs/p1-instructor-integration/INVENTORY_SOP.md` (Owner runs; PHP 7.2).
