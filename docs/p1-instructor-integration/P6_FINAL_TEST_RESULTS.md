# P6 最終修正 — 本機測試結果

> 範圍：**隔離 QA**（本機 `127.0.0.1`），**無**正式 VM／正式 DB／部署。不含密鑰。測試帳號為合成帳號。
> 日期：2026-12-16。PHP 7.2.34、Moodle 3.10.4。未修改 Windows 系統設定（MAX_PATH）。
> 本文件記錄 Agent 本機證據；**不是** GM／Owner 簽核。`GO_LIVE_CHECKLIST.md`／`P7_OWNER_MIN_SOP.md` 結果欄仍由 GM／Owner 填寫。
> LDAP 真實目錄登入／SSO／欄位鎖定＝**待實機驗證**。LDAP 改密／忘記密碼實機＝**取消**。

## 0. 受測版本

| 元件 | 版本 |
|------|------|
| TM `local_tm_certification` | 0.13.2／`2026121605` |
| AICC `local_tm_certification` | 0.27.5-AICC／`2026121606` |
| `auth_tm_instructor` | 0.1.2-AICC／`2026121603` |

P4 升級：AICC local DB＝disk＝`2026121606`。ALPHA 外掛 CLI 升級須 `--allow-unstable`；若 `allversionshash` 已先被寫入而外掛 version 未升，須先讓 Moodle 重新偵測升級。

## 1. PHPUnit（u6 一次性副本）

取得方式：一次性 u6 Core `lib/moodlelib.php` 暫時略過 PHPUnit `remove_dir()` rename；**跑完已還原**。還原後 hash 與 P4 Core 相同：`8EA1573003D5D5F5235FB18AC8DAFCBD61FF20B205FAFCB6C6FED54F42A48E5C`。未改 Windows LongPaths。未改產品 Core。

| 套件 | 結果 |
|------|------|
| TM `bridge_service_test` | **OK** 32 tests, 197 assertions |
| TM `bridge_signer_test`＋`attendance_binary_grade_test` | **OK** 10 tests, 41 assertions, **1 skip**（`mod_attendance` 未安裝，既有） |
| AICC `bridge_password_policy_test` | **OK** 21 tests, 51 assertions |
| AICC `bridge_integrity_test` | **OK** 10 tests, 29 assertions |
| AICC `auth_tm_instructor` `auth_test` | **OK** 6 tests, 16 assertions |

未改 Core 的 Windows PHPUnit 仍 **BLOCKED（MAX_PATH）**。

TM 測試輸出中的 `TypeError`／`RuntimeException` 字樣來自既有「observer 失敗紀錄／對帳失敗可存活」案例的預期日誌，套件整體 OK。

## 2. D16 隔離執行期（P4）

QA 無真實 LDAP 目錄。本節只驗證**橋接拒絕改密**與 UI 提示，**不是** LDAP 登入實測。

| # | 項目 | 結果 |
|---|------|------|
| 1 | 原生忘記密碼申請頁（無 token）轉到 AICC 忘記密碼頁 | PASS |
| 2 | 帶 token 的重設完成仍留在原生頁 | PASS |
| 3 | AICC 忘記密碼頁常駐「聯繫公司 MIS」說明；公開送出回覆仍為通用句 | PASS（頁面）；公開回覆見 D15 4.2 |
| 4 | manual 講師仍可自訂登入頁登入 | PASS |
| 5 | manual 講師密碼面板仍有改密表單 | PASS |
| 6 | QA `auth=ldap` 講師夾具維持 ldap，entitlement 拒絕改密，reason＝`ldap_password_contact_mis` | PASS |
| 7 | `password/update` 對 ldap 講師回 422／`auth_unsupported_password`／`ldap_password_contact_mis`；不寫本機 hash；LDAP 外掛 `stdchangepassword`／`changepasswordurl` 未改 | PASS |
| 8 | 欄位鎖定規則：注入 `field_lock_email=locked` 時鎖定 email（不連目錄） | PASS（碼路徑）。真實 LDAP 欄位鎖定＝**待實機驗證** |
| 9 | LDAP 登入／錯密／SSO／目錄不可達 | **待實機驗證** |
| 10 | AICC 講師個人資料讀取 TM `locked_fields`；鎖定 email 唯讀；竄改 POST 不寫入；測試後還原欄位鎖定 | PASS 6／6（隔離 QA；鎖定設定暫掛在該講師母站 auth。真實 LDAP 欄位＝**待實機驗證**） |

P4 QA 的 `auth_enabled` 未開 ldap（與正式站 `email,ldap` 不同）。LDAP 改密拒絕不依賴該開關。正式啟用前仍須真實 LDAP 登入驗證。

## 3. D15 隔離執行期重測（P4）

| 套件 | 結果 |
|------|------|
| AICC 掛站：TM 改密（自改／Admin／忘記／CLI／掛起） | **PASS 16／16** |
| TM 掛站：AICC 講師登入／忘記／改密／Admin 改密 fail-closed；學員與手動管理員仍可登入 | **PASS 20**＋INFO 1 |

## 4. D17

隔離 TM `tm_asym`（無系統講師角色）：entitlement `entitled=false`；`password/update` 401。碼路徑：AICC `verify_seeded` 對無系統角色保持 `pending_admin`＋`FLAG_ROLE_ASYMMETRIC`，不自動啟用。AICC 僅在 TM 確認系統講師後授予 **AICC** 講師角色，不寫 TM 角色。

## 5. D18

TM PHPUnit 含 Username 衝突不覆蓋、失敗有日誌、1 分鐘對帳工作。AICC integrity 套件 OK。正式 cron 每分鐘與停止可追蹤＝P7／正式環境，結果待填。

## 6. D19／AICC Web Service 依賴（查證，未改正式設定）

| 問題 | 本機結論 |
|------|----------|
| 實作點名是否依賴 Attendance Web Service | **否**。外掛寫入既有 `mod_attendance` 資料表並呼叫本機 `attendance_update_users_grade`。無 WS client。 |
| 郵件通知是否依賴 Quickmail Web Service | **否**。`notification_helper` 使用 Moodle `email_to_user`；完整性通知用 `message_send`。無 Quickmail 呼叫。 |
| 關閉 Moodle Web Service 總開關 | Moodle 3.10：`enablewebservices` 關閉後 `login/token.php` 與 REST 失敗；既有 token 仍留在 `external_tokens`，若重新開啟則可能再有效。隔離 QA 曾關閉總開關：自訂登入、講師登入、外掛頁、郵件 helper、HMAC 橋接 health 仍可用。QA 未安裝 Attendance／Quickmail 外掛，出席寫入以碼證為準。 |
| 建議 | 若 Owner 確認正式 AICC **沒有**仍需 REST 的外部消費者，建議關閉 **AICC** Web Service 總開關，使既有 token 無法再被呼叫，從而結案 D19，**不必**做 token 自動撤銷。關閉總開關會一併停止 Attendance／Quickmail／skc-auto-assign-role 的 REST 使用。Owner 盤點未列出 Attendance／Quickmail token。Agent 未改正式設定。 |

## 7. 獨立覆核（重建 zip 不需對話紀錄）

1. 三分支不得互合；文件以 docs 分支為準。
2. 重打 zip 只用 `tar.exe`（`DEV_WORKFLOW.md` §4）；對照本文件 SHA-256。
3. D16 範圍只讀 `LDAP_SAML2_SCOPE.md`；勿恢復 LDAP 改密相容。
4. 安裝不寫 `$CFG->auth`、不批次轉換講師 auth；橋接預設 OFF。
5. 執行期結果欄不得由 Agent 代填 PASS。
