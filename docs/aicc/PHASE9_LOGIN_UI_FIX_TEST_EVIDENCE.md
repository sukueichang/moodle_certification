# Phase 9 — Login UI fix test evidence (0.21.1-AICC)

**Status:** Owner re-acceptance required — Phase 9 **not** closed.

## Static

| Check | Result |
|-------|--------|
| `php tools/aicc_phase9_login_static_check.php` | ALL PASS |
| Core auth / logintoken / complete_user_login | PASS |
| Full-viewport CSS (`position:fixed; inset:0`) | PASS |
| Login preview mode switch in Appearance JS | PASS |
| Login-RC zip backslash entries | 0 |
| UI-test-RC SHA unchanged | `d2165026…` |
| Rollback version `2026120990` > Login-RC `2026120911` | PASS |

## Browser（fixture using production CSS）

| View | File | Notes |
|------|------|-------|
| Desktop 1280×800 | `dist/aicc/evidence/phase9-login-desktop.png` | Full-bleed gradient; brand + card; 繁體中文/English; show-password; query + forgot |
| Phone 440×956 | `dist/aicc/evidence/phase9-login-phone-440x956.png` | `loginH === innerHeight` (956); no white band |
| Admin login tab | `dist/aicc/evidence/phase9-admin-login-preview.png` | Login tab active; device switch; sandbox preview (no auth) |

Fixture URLs (local harness only):

- `tools/aicc_login_ui_fixture.html`
- `tools/aicc_login_admin_preview_fixture.html`

## Site acceptance（Owner）

- [ ] Upgrade Login-RC 0.21.1 on AICC test site
- [ ] Appearance → 登入頁：預覽切換正確；套用後正式頁一致
- [ ] 啟用自訂登入後桌面／手機實機
- [ ] Dashboard／證書縮圖回歸
- [ ] Admin 關閉＋CLI 緊急復原
