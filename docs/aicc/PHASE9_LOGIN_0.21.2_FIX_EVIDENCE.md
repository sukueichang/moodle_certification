# Phase 9 — 0.21.2 fix evidence（未結案）

## 根因

### 1. Admin 登入即時預覽空白
`#aicc-appearance-login-preview-wrap`（與裝置切換）使用 **inline `style="display:none"`**。  
切換至「登入頁」時 JS 只加 CSS class `is-login`，而對應的 `display:block` **沒有 `!important`**，無法蓋過 inline → 右側只剩說明文字。

**修正：** 移除 inline hide；CSS 以 `display: … !important` 控制 dash/login；`setPreviewMode` 清掉殘留 inline `display`。

### 2. 預設語言
訪客登入頁以 `$SESSION->aicc_login_lang` 記住選擇；首次預設 `zh_tw`；`?lang=en|zh_tw` 寫入 session；GET 必要時 redirect 一次套用。不影響已登入使用者（先 redirect 離登入頁）。

### 3. 帳號查詢入口
先前一律渲染「查詢我的帳號」，點擊後才打 `status.php` 顯示未啟用。  
**修正：** `account_query_service::status()`／`is_enabled()`（U22 總開關 + 隱私確認）決定 `showqueryentry`；未啟用不渲染入口；開啟 Modal 時重抓 status；CAPTCHA 關閉時不呼叫 captcha API。

## 瀏覽器執行期證據

| Test | Result |
|------|--------|
| `tools/aicc_phase9_preview_runtime_test.html` | **PASS**（tab 切換顯示預覽、live brand、phone device） |
| `tools/aicc_phase9_acctquery_gate_runtime_test.html` | **PASS**（disabled 隱藏；enabled 開 Modal；僅 email；無 captcha） |
| `php tools/aicc_phase9_login_static_check.php` | ALL PASS |

截圖：
- `dist/aicc/evidence/phase9-0212-preview-runtime.png`
- `dist/aicc/evidence/phase9-0212-acctquery-gate.png`

## 緊急復原（不變）

```bash
php local/tm_certification/cli/emergency_restore_login.php
php admin/cli/purge_caches.php
```
