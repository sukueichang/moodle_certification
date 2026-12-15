# Instructor bridge — TM Online Training wire protocol (v1, as implemented in 0.13.0)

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
`pending_flush`), also drift scan, username reconcile and nonce/opid purge. No password/username column exists.

## Password rules

* Native TM password changes (login/change_password, forgot, Admin, CSV) have **no bridge hook**: no observer on
  password events, zero calls to AICC. Covered by `bridge_service_test::test_profile_sync_and_observer_never_handle_passwords`.
* `password/*` always resolves the user's own auth plugin; SSO-style auth (`saml2, shibboleth, cas, oauth2, mnet, lti,
  nologin, none, webservice`) or `can_change_password()==false` → `auth_unsupported_password`.

## Username control (post-write, not a pre-write block)

`user_updated` observer (wrapped in `catch \Throwable`) restores `username_at_link` for `active` links; scheduled
`reconcile_usernames()` does the same for renames that fire no event (CSV rename-only, direct DB). Residual window:
the new username is visible until the observer / next 5-minute run.

## Role asymmetry

TM users 170 / 237 / 297 exist on TM but have no system-context `roles_instruct`; `entitlement` returns
`entitled:false` for them. Course-level instructor roles never entitle. Owner decision needed before enabling them.
