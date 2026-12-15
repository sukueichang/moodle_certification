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
   `$plugin->version >= 2026121600` and which ships
   `local_tm_certification\bridge\auth_support` (see CONTRACT below).
2. Install `auth_tm_instructor` (zip; on Windows use `tar.exe`, see `docs/DEV_WORKFLOW.md` §4).
3. Site administration > Plugins > Authentication > Manage authentication: enable
   **TM instructor account**.
4. In `local_tm_certification` settings: set peer URL / shared secret, run the
   connection test and handshake, then switch the single integration switch on.
5. Assign the auth method to instructor accounts (admin, or automatic on first link by local).

Moodle refuses to install this plugin while the dependency
(`local_tm_certification >= 2026121600`) is not met. `2026121600` is a **placeholder**
(`YYYYMMDDXX`) that the AICC bridge release must meet or exceed; current AICC
`0.26.9` (`2026121502`) does not.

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
| `can_change_password` / `can_reset_password` | `true` only when `auth_support::is_enabled()` |
| `change_password_url` | `null` (standard Moodle form / AICC page) |
| `user_update($olduser, $newuser)` | Username is locked: a changed username throws `moodle_exception('err_username_locked')`; if core already wrote it, the old username is restored first. Covers `user/editadvanced.php`. |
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

- `local_tm_certification\bridge\auth_support` ships in AICC `0.27.0-AICC` (`2026121600`). If local is
  missing/older/bridge disabled, every login/password change through this plugin fails closed by design.
- Admin CSV (`uploaduser`) password writes may bypass `user_update_password` (BLOCKED per `PASSWORD_USERNAME_CONTROL.md` §3).
- Username-change restoration is local's observer, not this plugin.
- LDAP/SAML2 instructors: TM returns `auth_unsupported_password` where no password exists.
