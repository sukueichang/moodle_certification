# AICC bridge — implementation notes (workstream B, 0.27.0-AICC)

Branch `feature/instructor-bridge-aicc`, plugin version `2026121600` / `0.27.0-AICC`.
Peer line: TM `feature/instructor-bridge-tm` @ `6434771` (local 0.13.0 / 2026121501), wire protocol v1
(`worktree-bridge-tm/docs/BRIDGE_TM_WIRE_PROTOCOL.md`).

## 1. Wire (identical on both lines)

| Item | Value |
| --- | --- |
| URL | `{peer}/local/tm_certification/bridge/v1/index.php?route=<route>` (PATH_INFO also accepted on AICC inbound) |
| Headers | `X-TM-Timestamp`, `X-TM-Nonce` (16–64 `[A-Za-z0-9_-]`), `X-TM-Signature`, `X-TM-Opid` (UUID, write routes) |
| Canonical | `METHOD "\n" ROUTE "\n" TS "\n" NONCE "\n" OPID "\n" hex(sha256(body))`, `HMAC-SHA256(secret)` |
| Responses | **unsigned** — `{ok:true,...}` / `{ok:false,error,detail}` ; HTTP 400/401/403/409/422/429/503 |
| Cross-check | `crypto.php` and TM `signer.php` produce identical signatures and tickets (tested both directions) |

Outbound (AICC → TM) via `classes/bridge/client.php`: `health`, `handshake`, `password/verify`, `password/update`,
`profile/get`, `profile/update`, `entitlement`, `link/register`, browser `sso/ticket`.

Inbound (TM → AICC) via `bridge/v1/index.php` + `classes/bridge/server.php`: `health`, `handshake`,
`profile/get`, `profile/update` (JSON, HMAC); browser `sso/start`, `sso/redeem`.

## 2. Single switch

`bridge_enabled()` = local switch AND `peer_ack` AND configured. Admin **Enable** calls `handshake {action:enable}`;
TM's own switch is reported back (`bridge_enabled`) and stored as `peer_ack`. Health polling (task) and inbound
handshake keep it current. Disabling is immediate and local, then best-effort `handshake disable`.

Install safety: install/upgrade of `local_tm_certification` (and of `auth_tm_instructor`) never writes `$CFG->auth`,
never disables `manual` / `email` / `ldap`, and never changes `user.auth`. `bridge_enabled` defaults to `0`
(install ≠ enable); Enable stays on only after a successful handshake. `user.auth = tm_instructor` is set per account
when that account is linked (`link_manager::ensure_credentials_policy()` / bridge-created users) or restored for an
already-linked account by the integrity scan (§6). The Admin enables `auth_tm_instructor` separately in Manage
authentication, which appends it to `$CFG->auth` and keeps the existing methods. Never replace `$CFG->auth`.

## 3. Services for `auth_tm_instructor` (workstream C)

Contract class: `local_tm_certification\bridge\auth_support` (API version **1**).

| Method | Returns |
| --- | --- |
| `api_version()` | `1` |
| `is_enabled()` | bool (`bridge_enabled()`) |
| `verify_password(\stdClass $user, string $pw)` | `['success'=>bool,'code'=>string]` |
| `update_password(\stdClass $user, string $new)` | `['success'=>bool,'code'=>string]` (never queued) |
| `user_update_allowed($old,$new)` | bool — **username-change veto** for the auth plugin's `user_update()` |
| `can_change_password($user)`, `can_reset_password($user)` | bool |
| `password_service_available()` | bool — bridge on **and** TM health OK (0.27.2; forgot-password gate) |

Codes: `auth_fail`, `peer_disabled`, `uncertain`, `conflict`, `validation`, `rate_limited`, `auth_unsupported_password`.
TM answers a wrong password with a bare `auth_fail` (indistinguishable from a signature failure); AICC treats it as a
wrong password on `password/verify` only. Connection problems are surfaced by health checks / Admin page.

Lower level: `service::{verify_password,update_password,password_change_state,check_entitlement,provision,
reset_allowed_for,revalidate_session}`.

## 4. Linking

- First link: `link_manager::resolve(['parent_userid'=>…])` fetches `entitlement` + `profile/get` from TM
  (only the id is trusted from the caller), creates/links the AICC user (`mig_map` first, never auto-merge on username/email),
  then calls `link/register {parent_userid, aicc_userid, username, link_source}`. TM wins at first link (D12):
  the register response profile + per-field versions are adopted locally.
- Link starts `active` + `FLAG_UNREGISTERED` until register succeeds; login proceeds (TM just authenticated the person),
  the 5-minute task retries registration. Register conflicts (`link_exists_*`, `aicc_userid_linked_elsewhere`,
  `username_mismatch`) → link `conflict`.
- Seeded links (`FLAG_MIG_SEEDED`) are only promoted after TM confirms identity + entitlement **and** `link/register`
  succeeds. Role-asymmetric rows (AICC instructor role, no TM role: 170/237/297 class) stay `pending_admin`.

## 5. Profile sync (firstname, lastname, email)

TM model: integer version per field, `base_versions`, `changed_at`. AICC stores `sync_*` (last agreed value) and `ver_*`.
AICC → TM immediate (TM down ⇒ refused, never queued); TM → AICC through inbound `profile/update`
(conflicts `aicc_unsynced_change`, `stale_base_version`, `stale_change`, `email_in_use`).
Writes that slip in outside the bridge are reverted to the last synced values by the user_updated observer.

## 6. Username / password / auth integrity (workstream D)

- Observers `user_updated`, `user_password_updated` (0.27.2) and `user_deleted`: every segment `catch (\Throwable)`.
  `user_password_updated` exists because `user/editadvanced.php` writes the new password **after** `user_updated` fired
  (auth switch + password in one save).
- `integrity::scan()` runs from (0.27.2):
  - `lib.php` `local_tm_certification_after_config()` → shutdown function on every `admin/tool/uploaduser/` request
    (web `index.php` and `cli/uploaduser.php`): the CSV rename-only row is reverted at the end of the same request;
  - scheduled task `bridge_integrity` (`minute */1`, local only, runs with bridge off / TM down);
  - `bridge_sync` (`*/5`) before the bridge gate (kept as a backstop), Admin button, CLI `--integrity`.
- Rules: username != `username_at_link` → reverted; active + auth `tm_instructor` + password != `not cached` → forced
  `not cached` + alert; active + auth moved away (CSV `auth` column, overwrite-with-defaults, editadvanced/WS) →
  **auth restored to `tm_instructor` + `not cached` + password backup discarded** + alert (0.27.2; before: link `conflict`).
  Leaving the integration is an Admin bridge action (revoke/unlink), never an auth edit. Core `user_password_history`
  rows of active integrated users are deleted (core writes one after a successful reset when `passwordreuselimit > 0`;
  also purged by a shutdown function after each successful `auth_support::update_password`).
- Residual CSV window (no Core hook exists): uploaduser web/CLI → same request; any other raw DB write → ≤ 1 minute
  **only if** the server cron runs `admin/cli/cron.php` every minute (window = max(1 min, cron interval)).
- Preferred prevention (needs `auth_tm_instructor`): `user_update($old,$new)` returning `auth_support::user_update_allowed()`.
- CSV caveat: uploaduser bypasses `user_update_password` for `is_internal() === true` auths. The auth plugin
  reports `is_internal() === false`, so CSV password columns become `not cached`.
- WS `core_user_update_users`: never calls `auth->user_update()`; `user_update_user()` fires `user_updated`
  (`externallib.php:651`) and the observer reverts username/auth in the same request. A WS password goes through
  `auth_tm_instructor::user_update_password()` (TM, fail closed).
- Pending queue: `pending::enqueue()` / `dead_letter()` throw `coding_exception` for password/username/auth-style fields;
  the worker rolls back and `purge_forbidden()` deletes any non-profile row.
- Plugin-missing transition: if `auth_tm_instructor` is not installed, rule 3 only flags `FLAG_AUTH_DRIFT` (unchanged).
  Install the auth plugin before switching the bridge on.
- `enrolment_manager::apply_default_password` / `backup_password_hash_once` / `restore_password_hash` refuse for linked users.

### 6.1 TM down / bridge off (0.27.2 evidence by code path)

| Path | Behaviour |
| --- | --- |
| Login (`auth_tm_instructor::user_login`) | `service::verify_password` → TM call fails → `false`; never `validate_internal_user_password()` |
| AICC account page change | `password_change_state()` → `peerdown` / `bridge_disabled` before any call; a TM failure during the current-password check now shows the TM reason, not "wrong current password" |
| Core `/login/change_password.php` | redirected to the AICC account page (`change_password_url`); without local: `can_change_password()` false → core `nopasswordchange` |
| AICC `forgot_password.php` / account-query reset | `reset_allowed_for()` (bridge + auth enabled + live entitlement) → no mail |
| Core `/login/forgot_password.php` | `auth_tm_instructor::can_reset_password()` = `auth_support::password_service_available()` (bridge on + TM health OK) → false ⇒ core sends the "cannot reset here" info mail, no token |
| Reset token completion (TM went down after the mail) | token deleted, `user_update_password()` → TM fails → `print_error('errorpasswordupdate')`; no local hash, no queue |
| Admin editadvanced / WS password | `user_update_password()` → TM fails → refused; no local hash |

`auth_unsupported_password` from TM = the TM-side auth cannot check/change the password (e.g. ldap with
`can_change_password()` false). TM **does** verify ldap passwords through the ldap auth plugin against the directory;
the hash is not in the Moodle DB. saml2 instructors = 0 (N/A).

## 7. Operations

- Admin: `admin/settings_bridge.php` (connection, switch, seed, verify, integrity, approve/reject), `admin/bridge_log.php`.
- CLI: `php local/tm_certification/cli/bridge_tools.php --status|--health|--seed [--dry-run]|--verify-seeded|--integrity|--process|--selftest`.
- Messages: provider `bridge_alert` (throttled 1 h per type).

## 8. Known gaps / risks

1. **No runtime test on a Moodle 3.10 instance.** Only `php -l` and the cross-line crypto vectors. 0.27.2 adds PHPUnit
   tests (`tests/bridge_integrity_test.php`, `tests/bridge_password_policy_test.php`), not yet executed (QA has no
   initialised PHPUnit: `vendor/bin/phpunit` missing).
2. TM responses are not signed (protocol v1): HTTPS is the only integrity protection on the return path.
   Peer URL must be `https` (`$CFG->local_tm_certification_bridge_allow_http` for test rigs only).
3. SSO ticket travels in a GET URL (60 s, single use by jti, bound to the exact return URL). TM must be configured with
   this site's `wwwroot` as `peer_wwwroot` (return URL = `{wwwroot}/local/tm_certification/bridge/v1/index.php?route=sso/redeem`, https).
4. "講師登入" is shown on the custom AICC login page only (core `/login/index.php` has no button; `…?route=sso/start` works anywhere).
5. Wrong-password vs signature failure are both `auth_fail` from TM (see §3).
6. `auth_tm_instructor` must implement `user_update()` veto, `is_internal() === false`, and call `auth_support`.
7. Moodle `curl` security helper may block internal peer hosts (`curlsecurityblockedhosts`/`allowedports`): whitelist the TM host.
8. Role asymmetry (170/237/297) needs an Admin decision; nothing is granted automatically.
9. Pending queue on AICC only holds "apply a value TM already committed"; passwords are never queued.
10. Privacy provider declares the bridge tables but no export/delete implementation for them (links are identity keys).
