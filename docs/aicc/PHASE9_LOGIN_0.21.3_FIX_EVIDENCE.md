# Phase 9 — 0.21.3 fix evidence（未結案）

## 根因

### 1. 忘記密碼與帳號查詢綁在一起
0.21.2 以 `showqueryentry` 同時控制兩個按鈕；U22 關閉時兩者皆隱藏。

**正確：**「查詢我的帳號」← U22（總開關 + 隱私確認）；「忘記密碼」← Moodle `/login/forgot_password.php`（獨立）。

### 2. 登入後語系未套用
Moodle `login/index.php` 在 `$user->lang` 非空時會 `unset($SESSION->lang)`，改走使用者資料庫語系。  
先前僅用輔助 `$SESSION->aicc_login_lang`／未在 `complete_user_login` 後重套 `$SESSION->lang`，故登入頁切換無法穩定帶到 Dashboard。

**正確：**訪客語系以 Moodle 原生 `$SESSION->lang`（`?lang=`）；登入成功後 **重新設定** `$SESSION->lang = $loginlang`（session 覆寫，**不**寫 `user.lang`／preference）。

## 修改摘要

- `login_view`：query 按鈕與 forgot **連結**分離；forgot → `forgot_password.php`
- `login.php`：SESSION lang 預設 `zh_tw`；登入後重套用；失敗仍保留
- `aicc_login.js`：不再把 forgot 綁到查詢 Modal；hide 只藏 query
- Appearance 預覽：依即時 U22 status 顯示 query；forgot 一律顯示

## 瀏覽器執行期

| Harness | Result |
|---------|--------|
| `tools/aicc_phase9_buttons_lang_runtime_test.html` | **PASS**（U22 off：只剩 forgot 連結；on：query Modal + forgot 連結） |
| `tools/aicc_phase9_preview_runtime_test.html` | **PASS** |
| `php tools/aicc_phase9_login_static_check.php` | ALL PASS |

測站實機登入語系／Dashboard 需 Owner 以真實帳號再驗（本環境未操作 VM）。

## 緊急復原（不變）

```bash
php local/tm_certification/cli/emergency_restore_login.php
php admin/cli/purge_caches.php
```
