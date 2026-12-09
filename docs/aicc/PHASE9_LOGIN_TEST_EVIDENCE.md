# Phase 9 — Login test evidence

**Branch:** `feature/aicc-login-phase9`  
**Feature commit:** `54ca18cd3e7d3dbf2fe484d130aacca1b4ac590e`  
**Delivery commit:** `5b1a3a5b14c81790c8d495837f57ac08f54de8e1`  
**Restore tag:** `aicc-pre-phase9-0.20.0`

## Automated / static（本機）

| Check | Result |
|-------|--------|
| `php tools/aicc_phase9_login_static_check.php` | ALL PASS |
| Core auth path (`authenticate_user_login` / `get_login_token` / `complete_user_login`) | PASS |
| `alternateloginurl` managed by `login_page_manager` | PASS |
| Enable flag `aicc_custom_login_enabled` | PASS |
| Emergency CLI present | PASS |
| No hardcoded site host in `login.php` | PASS |
| Release `0.21.0-AICC` | PASS |
| Login-RC ZIP SHA-256 | `6a125d83aecd5dee17babee5f4ab719186a63b5693bd13bdeb955c7c8576a266` |
| Rollback ZIP SHA-256 | `b54d29b13bcfcd1497e35897f2fbe7d9622296e422997c93142ed707a425a673` |
| UI-test-RC unchanged | `d2165026341d0db41e2a0ba3c2b4eb3031bd9ad2ef716b9588b35ce6c23c9f2f` |
| Rollback package `HAS_LOGIN_PHP` | 0（無登入接管檔） |

## Site acceptance（Owner／測站；本交付未操作 VM）

依 `PHASE9_LOGIN_INSTALL_ROLLBACK.md` 與下方清單勾選：

- [ ] 安裝 Login-RC 後仍為原生登入（預設 OFF）
- [ ] Appearance → 登入頁啟用後可登入／登出（各角色）
- [ ] 失敗登入、停用帳號
- [ ] 帳號查詢／CAPTCHA／證書／忘記密碼
- [ ] Session／CSRF／Login Token
- [ ] Admin 一鍵關閉 → 原生登入
- [ ] CLI 緊急復原
- [ ] 模擬自訂登入故障後 CLI 恢復
- [ ] Rollback ZIP 升級相容；儀表板／證書縮圖回歸
- [ ] 原始檢定站不受影響

## Security review pointer

見 `PHASE9_LOGIN_SECURITY.md`（不改核心／Theme、保留 Moodle auth、alternateloginurl、無導向迴圈設計）。
