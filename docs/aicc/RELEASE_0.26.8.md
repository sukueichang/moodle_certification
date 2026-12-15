# RELEASE 0.26.8-AICC — Session delete security (scheme B)

## Changes

1. **Shared delete eligibility** — Admin and instructor both use `session_delete_service::get_block_codes()`. Any rollcall / quiz / practical / assess_res / overall / certificate blocks delete. Legacy `admin/sessions.php?action=delete` throws `session_delete_legacy_denied`.
2. **Roster lifecycle retained** — A–D rules unchanged; still driven by `assess_roster_removal`.
3. **Transaction model** — Phase A (delegated txn): `cancel_roster_row_reversible` + `delete_session` + audit. Phase B (after commit): `apply_roster_removal_lifecycle` (delete_user / ID / password / unenrol). Session still present ⇒ no irreversible examinee side effects.
4. **Partial lifecycle** — Session deleted but Phase B errors ⇒ outcome `partial`, UI not treated as full success.

## Tests

```text
php local/tm_certification/cli/aicc_session_delete_ab_test.php          # plan / NOT VERIFIED
php local/tm_certification/cli/aicc_session_delete_ab_test.php --run  # Moodle host
```

## Security Review follow-up (2026121501)

- Phase A audit uses `outcome=pending` (not success) until Phase B finishes.
- Phase B re-validates A–D via `assess_user_lifecycle_live` before delete_user / ID release / password restore.
- `apply_blocks` cannot be disabled by callers; manager logs `captchaok=0`; testhooks CLI/PHPUnit only.

## Limits

- Phase B failures cannot restore a deleted session (by design: prefer this over deleting accounts while session remains).
- Moodle `delete_user` / enrol events are never claimed to roll back inside a DB transaction.
