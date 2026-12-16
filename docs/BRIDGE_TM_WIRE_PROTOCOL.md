# Instructor bridge — TM Online Training wire protocol (v1, as implemented in 0.13.0; D16/D18 additions 0.13.2)

Implements `docs/p1-instructor-integration/API_CONTRACT.md` on the Site A line. AICC must implement the mirror side
with the **same** signing rules.

## URL

`https://<TM>/local/tm_certification/bridge/v1/index.php?route=<route>` (PATH_INFO `index.php/<route>` also accepted).
Use the query form; it does not depend on web-server PATH_INFO support.

## Request (JSON routes)

Headers: `X-TM-Timestamp` (unix s, ±300 s), `X-TM-Nonce` (16–64 `[A-Za-z0-9_-]`, single use), `X-TM-Signature`
(hex), `X-TM-Opid` (UUID; required for write routes).

```
canonical = METHOD "\n" ROUTE "\n" TIMESTAMP "\n" NONCE "\n" OPID "\n" hex(sha256(raw_body))
signature = hex(HMAC-SHA256(shared_secret, canonical))
```

ROUTE is the route string (e.g. `profile/update`), not the URL. Opid is `""` when absent. Body ≤ 32 KB.

## Response

`{"ok":true,...}` or `{"ok":false,"error":"<code>","detail":"<short>"}`. Codes → HTTP: `validation` 400,
`auth_fail` 401, `peer_disabled` 403, `conflict` 409, `auth_unsupported_password` 422, `rate_limited` 429,
`uncertain` 503. Replayed/forged/expired requests always answer a bare `auth_fail`.
Success of write routes is cached by `opid` (24 h); a retry returns the original answer with
`"idempotent_replay":true`; same opid with a different body → `conflict`/`opid_reuse`.

## Routes

| Route | Opid | Needs active bridge | Notes |
|-------|------|---------------------|-------|
| `health` | no | no | `bridge_enabled`, `peer_enabled_ack`, `active`, `release`, `version`, `time` |
| `handshake` | yes | no | `{action: enable\|disable\|status}` sets `peer_enabled_ack` on TM |
| `password/verify` | no | yes | `{username\|parent_userid, password}` → delegates to `get_auth_plugin($user->auth)->user_login` |
| `password/update` | yes | yes | `{username\|parent_userid, new_password}` → `user_update_password`; **never queued**, no peer dependency |
| `profile/get` | no | yes | `{parent_userid\|username}` → `fields`, `versions`, `link_status` |
| `profile/update` | yes | yes | `{parent_userid, aicc_userid, fields{}, changed_at{}, base_versions{}}` |
| `entitlement` | no | yes | system-context `roles_instruct`, status, `password_supported` |
| `link/register` | yes | yes | **Addition to contract** — AICC reports `{parent_userid\|username, aicc_userid, link_source}` after create/link; returns TM profile + versions (D12: TM wins at first link) |
| `sso/ticket` | n/a | yes | **Browser GET**, needs TM session. `?return=<https URL under peer_wwwroot>&state=<opaque>` → 302 to `return?ticket=…&state=…` |

"Active" = local `bridge_enabled` AND `peer_enabled_ack` AND URL+secret configured.

## SSO ticket

`b64url(json claims) "." b64url(HMAC-SHA256(key, b64url(json claims)))`, `key = HMAC-SHA256("tm-bridge/sso-ticket/v1", secret)`
(raw). Claims: `v,typ=tm_sso,aud=aicc,jti,sub(parent_userid),usr,ret=sha256(return URL),iat,exp(iat+60)`.
AICC redeem must: verify signature + exp, compare `ret` to its own redeem return URL, **consume `jti` once**, then call
`entitlement` / `link/register`. Reference parser: `signer::parse_ticket()`.

## Outbound (TM → AICC)

TM calls the same routes on AICC: `profile/update` (immediate push, else S3 pending), `handshake`, `health`.
AICC must also accept `profile/update` with `{parent_userid, aicc_userid, fields, changed_at, base_versions}`.

## S3 pending (names/email only)

Table `local_tm_cert_bridge_pend`: one row per (link, field), newest value wins. States
`pending_peer` → `uncertain` (same opid retried) → deleted on commit; `conflict`/`validation` answers → `dead_letter`
(no blind retry). Backoff 120 s … 3600 s, never needs Admin. Task `process_bridge_pending` every 5 min (lock
`pending_flush`), also drift scan, username reconcile (fallback) and nonce/opid purge. No password/username column
exists; `profile_sync::assert_shared_field()` rejects any field outside `idlink::FIELDS` in `validate_value`,
`enqueue` and `attempt`, and `flush` drops such rows. Observer edits made inside a DB transaction (e.g. WS
`core_user_update_users`) are queued with `nextretry=0` and never pushed from inside the transaction.

## Password rules (PASSWORD_USERNAME_CONTROL §7.2 R1–R4, `bridge\password_control`)

* R1 Native TM password changes (login/change_password, forgot, Admin, CSV, WS) have **no bridge hook**: no observer
  on password events, no `check_password_policy` / `print_password_policy` callback, zero calls to AICC.
* R2 Plaintext / hash never enter the pending queue (allowlist above).
* R3 No AICC health or bridge-state check on any password path (`password_service` has no `client::` / `config::`).
* R4 Every observer callback catches `\Throwable` and logs via `password_control::log_observer_failure()`
  (`error_log` + `debugging`, class and location only).
* `password_control::audit_sources()` / `assert_no_peer_dependency_on_password_paths()` is the executable source
  audit; PHPUnit `bridge_service_test` runs it and proves it detects each violation.
* `password/*` always resolves the user's own auth plugin; SSO-style auth (`saml2, shibboleth, cas, oauth2, mnet, lti,
  nologin, none, webservice`) or `can_change_password()==false` → `auth_unsupported_password`.
* Stable `detail` values of `auth_unsupported_password` (0.13.2, independent of the auth plugin name):
  `passwordless_auth` (SSO-style auth), `auth_disabled` (update only), `directory_password_readonly`
  (`can_change_password()==false`, e.g. LDAP without "Use standard page for changing password"),
  `directory_password_change_url` (auth has a `change_password_url()`: changes go through the company page, exactly
  like core `login/change_password.php`; TM never writes the directory password in that case).

## Directory accounts / field locks (D16, 0.13.2)

* LDAP instructors stay `auth=ldap`: verify/update only through the auth plugin; never converted to manual; no local
  hash written. SAML2 is **not** supported by the bridge (answers `passwordless_auth`); no global auth change.
* `profile/update` (AICC → TM) never writes a field that the user's auth plugin locks — `field_lock_<field>` =
  `locked`, or `unlockedifempty` with a non-empty TM value (same rule as core `user/edit_form.php`), helper
  `bridge\field_lock`. An auth plugin that cannot be loaded counts as all fields locked (fail closed).
  * every requested field locked (and different from TM) → `conflict` / `field_locked` (single-field pushes);
  * mixed request → unlocked fields apply; `{"ok":true,..., "refused":{"<field>":"field_locked"}}`; refused fields
    are not marked synced. A locked field whose value already equals TM is accepted as a no-op.
* `profile/get` and `link/register` payloads add `locked_fields` (array) so AICC can show those fields read-only.
* TM → AICC pushes only read TM values; nothing on the outbound path writes a TM user field.

## Username control (post-write, not a pre-write block)

`user_updated` observer (wrapped in `catch \Throwable`) restores `username_at_link` for `active` links; scheduled
`reconcile_usernames()` does the same for renames that fire no event (CSV rename-only, direct DB). The dedicated task
`reconcile_bridge_usernames` runs **every minute** (lock `username_reconcile`, no peer calls, independent of the
bridge switch); `process_bridge_pending` keeps calling it every 5 minutes as a fallback. Residual window for CSV
rename-only: **about 1 minute** when cron runs every minute (`reconcile_bridge_usernames::RESIDUAL_WINDOW_MINUTES`).
This is **not an absolute SLA**: cron every minute is a production precondition and a stopped/late cron extends it.
A thrown reconcile is logged (`username_reconcile` / `error`) and not rethrown (no cron fail-delay backoff).

D18 (0.13.2):

* Before a revert, if `username_at_link` is held by another non-deleted user (same `mnethostid`) that account is
  **never overwritten**: the drifted username stays, outcome `username_reverted` / `conflict` (user id only).
  A DML failure gives `revert_failed`. Neither is ever reported as success. The case is kept in plugin config
  `bridge_username_alerts` (user ids) and listed on the bridge connection test page until a run restores it;
  the audit event is written once per new state (not every minute).
* Identity is the id pair. While a linked username is drifted, `password/verify`, `password/update` and
  `link/register` answer `uncertain` / `username_drift` (auth plugins resolve the account by its *current* username,
  e.g. an LDAP entry), and a lookup by `username` that equals another active link's `username_at_link` is refused the
  same way. `sso/ticket` refuses (temporary message) so `usr` never carries a temporary name.

## Role asymmetry

TM users 170 / 237 / 297 exist on TM but have no system-context `roles_instruct`; `entitlement` returns
`entitled:false` for them. Course-level instructor roles never entitle. Owner decision needed before enabling them.
