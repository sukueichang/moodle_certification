# auth_tm_instructor

Thin Moodle authentication plugin for the **AICC** site only. Instructor passwords
are verified and changed on the **TM Online Training** parent site; this plugin
forwards Moodle's auth callbacks to `local_tm_certification` and nothing else.

- Moodle 3.10+ / PHP 7.2
- Spec: `docs/p1-instructor-integration/` (`FINAL_APPROVED_SPEC.md` D2, `AUTH_DESIGN.md`,
  `API_CONTRACT.md`, `ARCHITECTURE.md`, `PASSWORD_USERNAME_CONTROL.md`)

## Install (AICC only — never on the TM parent site)

Order matters:

1. Upgrade/install the **AICC-line** `local_tm_certification` whose `version.php`
   `$plugin->version >= 2026121603` (`0.27.2-AICC`) and which ships
   `local_tm_certification\bridge\auth_support` (see CONTRACT below).
2. Install `auth_tm_instructor` (zip; on Windows use `tar.exe`, see `docs/DEV_WORKFLOW.md` §4).
3. Site administration > Plugins > Authentication > Manage authentication: enable
   **TM instructor account** (eye icon). This **appends** `tm_instructor` to the enabled list;
   keep `manual`, `email`, `ldap` (and any other existing method) enabled. Do **not** replace
   `$CFG->auth` (no `$CFG->auth = 'tm_instructor'` in `config.php`, no
   `admin/cli/cfg.php --name=auth --set=tm_instructor`): that would lock out every student,
   site admin and directory user.
4. In `local_tm_certification` settings: set peer URL / shared secret, run the
   connection test and handshake, then switch the single integration switch on.
5. Accounts move to `tm_instructor` **one at a time**, when that instructor is linked (first
   bridge login / Admin approval / seeded verification), or when an Admin edits that single
   account. Never bulk-convert instructors (CSV `auth` column, SQL) to this method.

### Install safety (what installing does NOT do)

- Neither this plugin nor `local_tm_certification` has an install/upgrade step that writes
  `$CFG->auth`, disables `manual` / `email` / `ldap`, or changes any `user.auth`.
  Installing only registers the plugin; it stays disabled until step 3.
- Install ≠ enable: local's `bridge_enabled` defaults to `0` on install/upgrade, and the switch
  only turns on after a successful handshake with TM (it rolls back to off otherwise).
- Links (and therefore auth changes) are created only while the bridge is active. A link made
  while this plugin was missing keeps its old auth and is flagged `FLAG_AUTH_DRIFT`; once this
  plugin is installed, local's 1-minute integrity task moves **those linked accounts only** to
  `tm_instructor` + `not cached`. Follow the order above (install this plugin before the
  switch is first turned on) and there is nothing to move.

Moodle refuses to install this plugin while the dependency
(`local_tm_certification >= 2026121603`) is not met. `2026121603` = AICC `0.27.2-AICC` (adds
`auth_support::password_service_available()` and the 1-minute integrity task); `0.27.0`/`0.27.1` and AICC
`0.26.9` (`2026121502`) do not satisfy it.

Uninstall/disable: turn the integration switch off first (accounts then cannot log
in through this method; students using `manual` are unaffected). Disabling does
**not** restore any local password (none exists: `AUTH_PASSWORD_NOT_CACHED`).

## Behaviour

| Moodle API | Behaviour |
|------------|-----------|
| `user_login` | Only for users with `auth = tm_instructor`; calls `auth_support::verify_password()`. Fail closed (false) if bridge class missing/old, switch off, error, or any non-`success`. **Never** `validate_internal_user_password()`. |
| `user_update_password` | Calls `auth_support::update_password()` (immediate, never queued). On success keeps local `password = not cached`. |
| `prevent_local_passwords` | `true` |
| `is_internal` | `false` (`is_synchronised_with_external` also `false`; no profile sync here) |
| `can_change_password` | `true` only when `auth_support::is_enabled()` (TM-down handling is on the AICC account page) |
| `can_reset_password` | `true` only when `auth_support::password_service_available()` (bridge on **and** TM health OK); falls back to `is_enabled()` with an older local |
| `change_password_url` | AICC account page (`account_settings::url('password')`) when local provides it, else `null` (core form, still TM-only) |
| `user_update($olduser, $newuser)` | Username is locked: a changed username throws `moodle_exception('err_username_locked')`; if core already wrote it, the old username is restored first. Covers `user/editadvanced.php` / `user/edit.php` when the submitted auth is this plugin. |

### TM Online Training down (fail closed, never a local password)

| Entry | Result |
|-------|--------|
| Login | `user_login()` → `false` (+ "TM unreachable" notice); no `validate_internal_user_password()` |
| Core `/login/change_password.php` | redirected to the AICC account page, which refuses while TM is unreachable; without local, `can_change_password()` is `false` → core `nopasswordchange` |
| Core `/login/forgot_password.php` | Request form (no token) is sent to the AICC forgot page, which never mails LDAP instructors and shows the standing MIS note. Token completion stays native. While TM is down, `can_reset_password()` is `false` → core mails its "cannot reset here" notice; no token |
| Token completion after TM went down | core deletes the token, `user_update_password()` → `false` → `errorpasswordupdate`; nothing written locally, nothing queued |
| Admin editadvanced / WS password | `user_update_password()` → `false`; nothing written locally |

### Web services (`core_user_update_users`)

Core never calls `auth->user_update()` on the WS path, so this plugin cannot veto a WS username/auth
change. `user_update_user()` fires `\core\event\user_updated` (`user/externallib.php:651`); the
`local_tm_certification` observer reverts the username and restores `auth = tm_instructor` +
`not cached` in the same request (local test `test_user_updated_event_reverts_username_and_auth`).
A WS password goes through `user_update_password()` (TM only, fail closed). No `can_edit_profile`
override is needed: it would also block the instructor's own AICC profile page.
| `can_be_manually_set` | `true` |
| `can_signup` | `false` |

No settings of its own (`settings.php` is an info page): peer URL, secret and the
switch are read by local. No REST endpoint, no second secret. Secrets and passwords
are never logged or included in exception messages by this plugin.

## CONTRACT (for local_tm_certification / workstream B)

Class (autoloaded from `local_tm_certification/classes/bridge/auth_support.php`):

```php
namespace local_tm_certification\bridge;

class auth_support {
    /** Contract version implemented by local. This plugin requires >= 1. */
    public static function api_version(): int;

    /** True only if bridge configured AND integration switch on (and peer acked per ARCHITECTURE §4). */
    public static function is_enabled(): bool;

    /**
     * Verify password on TM via POST bridge/v1/password/verify (delegates to user.auth on TM).
     * @param \stdClass $user  id, username, auth, suspended (no password fields)
     * @return array ['success' => bool, 'code' => string]
     */
    public static function verify_password(\stdClass $user, string $password): array;

    /**
     * Update password on TM via POST bridge/v1/password/update. Must NOT queue (S3) or retry later.
     * @return array ['success' => bool, 'code' => string]
     */
    public static function update_password(\stdClass $user, string $newpassword): array;

    /** Optional (local >= 2026121603): bridge on AND TM health OK. Used by can_reset_password(). */
    public static function password_service_available(): bool;
}
```

Rules local must honour:

- `success === true` (strict) only when TM positively confirmed; anything else = failure.
- `code`: `'ok'` on success; on failure one of the `API_CONTRACT.md` machine codes
  `peer_disabled | auth_fail | conflict | uncertain | rate_limited | validation | auth_unsupported_password`
  (unknown/missing code is treated as a generic bridge error and shown as such).
- Local resolves idlink / instructor entitlement and generates `opid`, HMAC headers, nonce;
  it must refuse (return failure) for users that are not linked instructors.
- Methods may throw: the gateway catches `\Throwable` and fails closed (messages are discarded, since
  arguments may contain passwords).
- Never log or return password, hash, ticket or secret.
- Do not make `local_tm_certification` depend on this plugin (dependency is one-way).

Code that wants to show a precise reason can read
`\auth_tm_instructor\bridge_gateway::get_last_code()` after a call within the same request.

## Files

```
auth_tm_instructor/
  version.php
  auth.php                          auth_plugin_tm_instructor
  settings.php                      info-only (no secrets)
  classes/bridge_gateway.php        fail-closed adapter to local auth_support
  classes/privacy/provider.php
  lang/en|zh_tw/auth_tm_instructor.php
  tests/auth_test.php
  README.md
```

## Known gaps

- If local is missing/older/bridge disabled, every login/password change through this plugin fails closed by design.
- Admin CSV (`uploaduser`): because `is_internal()` is `false`, a CSV password column becomes `not cached`
  (`PASSWORD_USERNAME_CONTROL.md` §3, C2). A CSV `auth` column or a rename-only row bypasses this plugin;
  local reverts them at the end of the uploaduser request and in its 1-minute integrity task.
- Username/auth restoration after CSV/WS writes is local's observer + scan, not this plugin.
- Directory-backed instructors on TM: TM verifies **ldap** passwords through its ldap auth plugin against the
  directory (the hash is not in the Moodle DB), so ldap instructors log in normally. LDAP instructors cannot
  change or reset the password through the bridge; AICC shows “please contact company MIS”. TM native LDAP
  management is left unchanged. saml2 instructors: none in scope (N/A).
