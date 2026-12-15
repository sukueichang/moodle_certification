# RELEASE 0.26.7-AICC — R18 roster lifecycle alignment

## Summary

Whole-session delete now runs the same examinee lifecycle as per-student roster removal (`assess_roster_removal` / `remove_from_roster`) **before** `session_manager::delete_session`.

## Behaviour

1. Confirm dialog shows predicted counts (remove enrols / delete accounts / keep / release IDs / restore passwords).
2. Instructor: confirm → CAPTCHA → re-check fingerprint + cert gates → cleanup → delete session.
3. Manager: confirm → final confirm (same impact) → fingerprint → cleanup → delete session (no instructor cert gates; history note if present).
4. Cancelled enrol rows are skipped during cleanup; `delete_session` still removes remaining rows + session.
5. Audit `detailjson` includes `planned` + `stats` (no passwords).

## Owner note (Admin + cert history)

Admin may still delete sessions that have certification-related records. Cleanup matches path A (per-student remove then delete): rollcall for those enrols is cleared; quiz attempts / certificates are not deleted. UI shows a warning.

## Security Review follow-up (2026121416)

- Require non-empty impact fingerprint (fail-closed).
- Cleanup uses fingerprinted enrol id list only (no second active-enrol query).
- Abort without `delete_session` if any active enrol remains after cleanup.
- Mid-cleanup failure still does not delete the session (residual partial roster side effects same as interrupted path A — accepted).

## Not in scope

Merge to `aicc/main`, tags, VM deploy.
