# P5 — UI/UX 驗收（講師帳號橋接，隔離 QA）

> 日期：2026-12-15。範圍：**僅隔離 QA 雙站**（TM Online Training `http://127.0.0.1:8092`、AICC `https://127.0.0.1:8443`，Moodle 3.10.4／PHP 7.2；沿用 P4 環境）。
> 約束：**無 Core／Theme 修改、無正式環境、無 Tag／合併**。誠實揭露缺口見 §5。
> 截圖：`docs/p1-instructor-integration/p5-screenshots/`（真實頁面，Edge + Playwright；QA 帳密、密鑰、ticket **未**入庫）。
> 狀態：**P5 UI 驗收完成（含 §5 已知缺口）；仍 NOT READY FOR PRODUCTION DEPLOY，待 Owner P7。**

## 1. 本輪程式修正（已推送）

| 分支 | Commit | 版本 | 內容 |
|------|--------|------|------|
| `feature/instructor-bridge-aicc` | `ff3a474`、`0429057`（profile 小標題 CSS） | `0.27.1-AICC`（`2026121601`） | 管理後台分流 UI、登入頁 SSO 按鈕樣式／訊息、錯誤顯示修正、TM 斷線密碼頁、語系 en／zh_tw／zh_cn |
| `feature/auth-tm-instructor` | `58ae43e` | `0.1.1-AICC`（`2026121602`） | 核心登入頁 IdP 按鈕、`change_password_url()` 導向 AICC 帳號頁、錯誤文案重寫 |
| `feature/instructor-bridge-tm` | （無變更） | `0.13.0` | TM 側未修改 |

> **P6 zip 已過期**：P6 的 AICC／auth 兩包建於 P5 之前，P7 前須依本輪 commit 重新以 `tar.exe` 打包（見 §6）。

## 2. 驗收清單（PASS／FAIL／BLOCKED）

圖例：**FAIL→FIXED** = 本輪發現缺陷並已修復、重測 PASS。

### 2.1 AICC 管理後台（conflict／pending_admin／ROLE_ASYMMETRIC／dead_letter）

| # | 項目 | 結果 | 說明／證據 |
|---|------|------|-----------|
| A1 | 設定頁列出待處理連結（pending_admin、conflict）與 ROLE_ASYMMETRIC／EMAIL_CONFLICT／AUTH_DRIFT 旗標與處置說明 | **PASS**（原為只有原始狀態碼 → FIXED） | [en](p5-screenshots/admin_bridge_settings_en.png)・[zh_tw](p5-screenshots/admin_bridge_settings_zh_tw.png) |
| A2 | 頂部提醒橫幅（有待處理項目時）＋計數徽章在地化 | **PASS**（FIXED） | 同上 |
| A3 | 核准／拒絕操作含確認；ROLE_ASYMMETRIC 核准被拒時顯示在地化原因（not_entitled、username_mismatch 等） | **PASS** | [en](p5-screenshots/admin_approve_asymmetric_denied_en.png)・[zh_tw](p5-screenshots/admin_approve_asymmetric_denied_zh_tw.png) |
| A4 | dead_letter：佇列／事件紀錄頁、死信說明、`lasterror` 在地化、捨棄（含確認與完成通知） | **PASS**（FIXED：原標題／欄位未在地化） | [en](p5-screenshots/admin_bridge_log_en.png)・[zh_tw](p5-screenshots/admin_bridge_log_zh_tw.png) |
| A5 | 語系 en／zh_tw／zh_cn 皆已補鍵（約 37 個新鍵） | en／zh_tw **PASS**（瀏覽器驗證）；zh_cn **PASS（僅 php -l／鍵集一致，未截圖）** | — |

### 2.2 使用者可見字串

| # | 字串／情境 | 結果 | 證據 |
|---|-----------|------|------|
| S1 | `err_username_locked`（帳號被鎖：講師帳號名須與 TM 一致） | **PASS** | [en](p5-screenshots/err_username_locked_en.png)・[zh_tw](p5-screenshots/err_username_locked_zh_tw.png) |
| S2 | `ticket_used`（SSO ticket 已使用，真實重放） | **PASS**（登入頁顯示在地化錯誤） | [en](p5-screenshots/sso_err_ticket_used_en.png)・[zh_tw](p5-screenshots/sso_err_ticket_used_zh_tw.png) |
| S3 | `not_entitled`（TM 無講師資格） | **PASS** | [en](p5-screenshots/sso_err_not_entitled_en.png)・[zh_tw](p5-screenshots/sso_err_not_entitled_zh_tw.png) |
| S4 | TM 端拒發 ticket（ROLE_ASYMMETRIC，TM 頁面） | **PASS**（僅 en） | [en](p5-screenshots/tm_refuses_ticket_asymmetric_en.png) |
| S5 | 登入錯誤密碼 | **FAIL→FIXED**：原顯示「未啟用 cookies」（`login.php` 錯誤碼對映錯誤）；現為「帳號或密碼錯誤」 | [en](p5-screenshots/login_wrong_password_en.png)・[zh_tw](p5-screenshots/login_wrong_password_zh_tw.png) |
| S6 | `peerdown`／維運型登入訊息（TM 斷線、橋接關閉） | **FAIL→FIXED**：原被泛用「登入失敗」吞掉；現顯示「目前無法透過 TM Online Training 驗證講師登入…」 | [zh_tw](p5-screenshots/tmdown_login_correct_password_zh_tw.png)・[en](p5-screenshots/tmdown_login_correct_password_en.png) |
| S7 | SSO 成功落地頁 | **PASS** | [zh_tw](p5-screenshots/sso_success_landing_zh_tw.png) |

### 2.3 自訂登入頁：講師 SSO 按鈕與密碼路徑訊息

| # | 項目 | 結果 | 證據 |
|---|------|------|------|
| L1 | 「講師登入（TM Online Training）」按鈕：桌面／手機版型 | **PASS**（原按鈕溢出卡片 → FIXED，CSS） | [en 桌面](p5-screenshots/login_sso_en_desktop.png)・[en 手機](p5-screenshots/login_sso_en_phone.png)・[zh_tw 桌面](p5-screenshots/login_sso_zh_tw_desktop.png)・[zh_tw 手機](p5-screenshots/login_sso_zh_tw_phone.png) |
| L2 | 密碼路徑說明（上方帳密＝TM 帳密、於 TM 驗證；按鈕為替代路徑） | **PASS**（原文案易誤導 → 重寫三語） | 同上 |
| L3 | 核心登入頁（關閉自訂登入）：`loginpage_idp_list` 按鈕與 `NOTIFY_ERROR` 備援訊息 | **BLOCKED（未於瀏覽器驗證）** — 程式已實作、`php -l` 通過；見 §5 | — |

### 2.4 TM 斷線：AICC 密碼變更頁呈現

| # | 項目 | 結果 | 證據 |
|---|------|------|------|
| D1 | TM 正常：帳號頁「變更密碼」（對照組） | **PASS** | [en](p5-screenshots/tmup_account_password_en.png)・[zh_tw](p5-screenshots/tmup_account_password_zh_tw.png) |
| D2 | TM 斷線：帳號頁「變更密碼」顯示暫停說明（不顯示表單、未變更任何資料） | **PASS**（文案重寫：說明原因與後續動作） | [en](p5-screenshots/tmdown_account_password_en.png)・[zh_tw](p5-screenshots/tmdown_account_password_zh_tw.png) |
| D3 | TM 斷線：核心 `/login/change_password.php` | **FAIL→FIXED**：原顯示表單、送出後才「Invalid login」；現由 `auth_tm_instructor::change_password_url()` 導向 AICC 帳號頁（腳本確認最終 URL 為 `account.php?section=password`） | [en](p5-screenshots/tmdown_core_change_password_en.png)・[zh_tw](p5-screenshots/tmdown_core_change_password_zh_tw.png) |
| D4 | TM 斷線：帳號頁「個人資料」（共用欄位拒絕變更提示） | **PASS** | [en](p5-screenshots/tmdown_account_profile_en.png)・[zh_tw](p5-screenshots/tmdown_account_profile_zh_tw.png) |

## 3. 發現與修正摘要

1. 管理後台只顯示原始狀態碼／英文欄位 → 在地化徽章、提醒橫幅、待辦表（含旗標與處置說明）、死信說明與捨棄確認。
2. `login.php`：錯誤碼對映（`AUTH_LOGIN_*` ≠ URL `errorcode`）造成「錯誤密碼 → cookies 未啟用」；已改為依實際 auth 錯誤顯示，並優先顯示 `$SESSION->loginerrormsg`（維運型訊息）。**此為既有缺陷（非橋接新增），一併修正。**
3. SSO 按鈕樣式（溢出卡片）與 `bridge_login_instructor_hint`／`bridge_password_peerdown`／`err_peer_disabled`／`err_auth_unsupported_password` 文案重寫（en／zh_tw／zh_cn；auth 無 zh_cn 樹）。
4. `sso::redirect_login_error()`：自訂登入關閉時改以核心登入頁通知呈現 `bridge_login_err_*`（未瀏覽器驗證，見 L3）。
5. 核心改密碼頁導向 AICC 帳號頁；`account_settings::external_password_url_for()` 避免對擁有橋接憑證的使用者導向無效外部 URL。
6. 帳號頁共用資料小標題缺樣式（顯示為過大文字）→ 新增 `.aicc-panel__subtitle`。

## 4. 環境與方法（可重現）

- 雙站：`D:\aicc-moodle-qa\p4\{aicc,tm}`（P4 沿用）。QA 專用：各站不同 `$CFG->sessioncookie`（兩站同為 127.0.0.1，Cookie 不依埠隔離）、zh_tw 語言包。
- 瀏覽器：Playwright 1.49 + Edge（`ignoreHTTPSErrors`；Cursor 瀏覽器 MCP 拒絕自簽憑證）。
- TM 斷線：停止 TM 埠 8092 後等待 25 s（健康快取 TTL 20 s）再截圖；結束後已還原。
- 截圖腳本與 QA 密碼檔位於 repo 外（`D:\aicc-moodle-qa\p4\tools\p5_*.js`、`p5_secrets.json`），**不入庫**。

## 5. 誠實缺口（Honest gaps）

1. **L3 未驗證**：核心登入頁（自訂登入關閉）的 IdP 按鈕與通知備援僅程式審查＋語法檢查。
2. **忘記密碼（TM 斷線）未測**。
3. **zh_cn** 僅鍵集與語法檢查，未截圖；`auth_tm_instructor` 無 zh_cn 語系樹。
4. **PHPUnit 仍 BLOCKED**（Windows MAX_PATH，同 P4）。
5. TM 端拒發 ticket 頁僅 en 截圖，且 TM 端文案用「快速登入」，AICC 端用「講師登入」— 用詞不一致（不影響功能，建議 P7 前統一）。
6. AICC 外殼版面在 1280 px 左側有空白帶（既有版面問題，非橋接；本輪不動 Theme）。
7. 管理事件紀錄表的事件碼為技術原始碼（刻意保留為稽核用）。
8. QA 為單機 PHP 內建伺服器；未做效能／併發驗證，也未測 Moodle 3.10 以外版本。

## 6. P6 剩餘阻擋項

1. **重新打包**：AICC `0.27.1-AICC`（`2026121601`）與 auth `0.1.1-AICC`（`2026121602`）；用 `tar.exe`，驗證 0 筆 `\`、0 BOM，更新 `P6_DELIVERY.md` 的 SHA-256／commit。auth 依賴 local ≥ `2026121600`，滿足。
2. TM zip 不需重打（TM 無變更）。
3. 上述 §5 的 1、2 在 P7 人工驗收時補測。
4. P6／P4 既有殘留（F1／C1 CSV 欄位更名殘餘等）請見 `P4_INTEGRATION_TEST_RESULTS.md`、`REMAINING_BLOCKERS.md`。
5. 仍維持：無 Tag、無合併、無正式部署，**NOT READY FOR PRODUCTION DEPLOY**。

