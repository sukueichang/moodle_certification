# Phase 9 — Login security review

## Architecture

| Layer | Choice |
|-------|--------|
| Entry | `$CFG->alternateloginurl` → `/local/tm_certification/login.php`（僅啟用時） |
| Password verify | Moodle `authenticate_user_login(..., $logintoken)` |
| Session | `complete_user_login` |
| Account lookup | Existing `api/v1/*` + sesskey + CAPTCHA + rate limits + privacy ack |
| Reset | `resetToken` → `core_login_process_password_reset` |

## Controls

- Default **OFF** after upgrade（不寫入 alternateloginurl）。
- Admin one-click disable restores previous alternate URL.
- CLI `emergency_restore_login.php` clears takeover without browser session.
- No hardcoded site URLs；paths via `moodle_url` / status endpoints.
- No core/Theme file edits.
- No irreversible XMLDB for Phase 9（僅 plugin config keys）。

## Login token

Moodle 3.10 requires login CSRF token. Form includes `\core\session\manager::get_login_token()` and passes it to `authenticate_user_login`. Failed attempts mint a new token.

## Loop prevention

- Logged-in users hitting `login.php` redirect to site home.
- On success, `wantsurl` pointing at custom login is cleared.
- Disabled mode does not set `alternateloginurl`.

## Residual risks

| Risk | Mitigation |
|------|------------|
| GS/Theme still has parallel login UI | Owner enables only one path; Theme file untouched |
| Operator enables without privacy review | Public lookup still gated by privacy ack + switches |
| GS 9.25 etc. unrelated | N/A to login auth path |
