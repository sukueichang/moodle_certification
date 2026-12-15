# P4 — 雙站整合測試結果（講師帳號橋接）

> 範圍：**隔離 QA 環境**，與正式站無任何連線。不含密鑰；測試密碼／共用密鑰僅存於 QA 機本機 `p4_secrets.json`（未入 git）。
> 日期：2026-12-15。PHP 7.2 全程。未修改 Moodle Core／Theme。

## 1. 受測版本

| 元件 | Branch | Commit（測試時） | 版本 |
|------|--------|------------------|------|
| TM 外掛 `local_tm_certification` | `feature/instructor-bridge-tm` | `6434771` | 0.13.0 |
| AICC 外掛 `local_tm_certification` | `feature/instructor-bridge-aicc` | `b258e47` → **`061fee6`**（P4 修 BOM，見 §5） | 0.27.0-AICC |
| `auth_tm_instructor` | `feature/auth-tm-instructor` | `3737b8a` | — |
| Wire protocol | `worktree-bridge-tm/docs/BRIDGE_TM_WIRE_PROTOCOL.md` | v1 | — |
| QA Moodle | `D:\aicc-moodle-qa\moodle` 3.10.4 複製為兩站 | — | — |

## 2. 測試台（rig）

只有單一 QA Moodle，**無**現成的第二站。因此以同一份 Moodle 3.10.4 原始碼複製出**兩個獨立站台**（各自資料庫前綴／dataroot）：

| 站 | 角色 | 部署 | 位址 |
|----|------|------|------|
| `tm` | TM Online Training（0.13.0） | `php -S 127.0.0.1:8092` | `http://127.0.0.1:8092` |
| `aicc` | AICC（0.27.0-AICC）＋ `auth_tm_instructor` | `php -S 127.0.0.1:8091` ＋ 自製 TLS 終結 proxy | `https://127.0.0.1:8443`（自簽憑證，TM 端 cURL 開啟憑證驗證） |

- AICC 端對 TM：`bridge_peer_url=http://127.0.0.1:8092`；TM 端對 AICC：`peer_wwwroot=https://127.0.0.1:8443`。
- Moodle 3.10 對 `wwwroot` host／proxy 檢查嚴格，proxy 重寫 Host，並設 `reverseproxy`、`X-Forwarded-Proto: https`。
- TM `roles_instruct` 指向系統層級講師角色；AICC 設 `bridge_instructor_roleid`、`auth=manual,tm_instructor`。**角色皆以設定指定，無寫死 shortname。**
- 所有測試腳本與 proxy 皆位於 repo 之外（`D:\aicc-moodle-qa\p4\`），**不入庫**。
- 測試資料：TM 講師 `tm_inst1`／`tm_inst2`／`tm_csv`、角色不對稱使用者 `tm_asym`（僅課程層級 teacher）、學員、`tm_cas`（auth=cas）、停權使用者；AICC 手動帳號 `aicc_manual`。

## 3. 功能矩陣

證據：腳本標示 `T#.#`；每個測項由**獨立的 raw HTTP client**（非外掛 client）或直接查 DB 交叉驗證。

| # | 項目 | 結果 | 證據摘要 |
|---|------|------|----------|
| 1 | health／handshake 往返 | **PASS** | T1.1–T1.17：AICC→TM、TM→AICC health 均 200；`enable` 握手雙向 ack；`active=true`；壞簽章 401、nonce 重放 401、時間戳 −900s 401、未知 route 400、寫入缺 opid 400、畸形 nonce 401；`crypto::sign` 與獨立 HMAC 一致 |
| 2 | 密碼 verify／update（`auth_support`，手動使用者） | **PASS** | T2.1–T2.17：provision→帳號建立＋link；AICC 本機 `password`＝`not cached`；正確／錯誤密碼 → success／`auth_fail`；`authenticate_user_login` 經 `auth_tm_instructor` 成功、錯密碼無本機 fallback；update_password 後 TM 接受新密碼、拒絕舊密碼；AICC 密碼欄仍為 `not cached` |
| 3 | SSO ticket 解析＋兌換、jti 單次使用 | **PASS** | T3.1–T3.19：ticket 欄位（typ／aud／v／sub／usr／exp−iat=60／ret=sha256／jti uuid）；兌換成功並登入；**重放同票 → `ticket_used`**；過期／return 不符／錯簽章／竄改／state 錯誤／無 session state 全拒；偽造簽章正確但未授權者 → `not_entitled`；TM 拒對角色不對稱者發票、拒非 https／非 peer origin return（無 open redirect）、無 TM session → 導向登入 |
| 3b | 首次 SSO 建立並連結 AICC 帳號 | **PASS**（初次執行；log 未重抓） | T9 腳本，首次執行通過 |
| 4 | peer 不通時個資同步 pending | **PASS** | T4.1–T4.11：AICC 改姓 → TM 即時推送；**TM 掛掉時 AICC 改動被本機還原、不排隊**（T4.3/4.4）；**AICC 掛掉時 TM 改名 → `pending_peer`（attempts=1）**，queue 表無 password／username 欄（T4.5/4.6）；AICC 恢復後 `flush()` 提交、AICC 取得新值（T4.8–4.10）；`process_bridge_pending` 排程任務可跑 |
| 4b | 個資衝突（email 已被他人使用） | **PASS**（T4.12：回 `conflict` → `dead_letter`，不重試）；T4.13 見 §4 F2 |
| 5 | username 還原 observer＋對帳排程（CSV 更名） | **PASS（TM）／PASS＋殘留（AICC）** | TM：T5.1 事件路徑還原；T5.2 `reconcile_usernames()` 還原靜默 DB 更名；T5.4 **記錄殘留視窗**（`tool_uploaduser` CSV 更名無事件，排程前 username 已被改）；T5.5 排程任務還原。AICC：T5.6 observer 還原；T5.7 `integrity::scan()` 還原；T5.10 本機寫入密碼雜湊被中和；T5.11 CSV 密碼不被 TM 接受。T5.9 見 §4 F3 |
| 6 | `is_internal()` false；`user_update` username 鎖 | **PASS** | T6.1–T6.6：`is_internal()===false`；`user_update` 改 username 丟 `err_username_locked`，DB 未變；其他欄位可改；非整合帳號不受影響；T10：Admin `user/editadvanced.php` 實際 POST 改名 → 404 錯誤頁「無法變更……」，username 不變 |
| 7 | entitlement 拒絕角色不對稱（非系統講師） | **PASS** | T7.1–T7.24：系統講師 entitled；**僅課程層級 teacher（tm_asym）→ `entitled=false`、verify（密碼正確）／update／link-register／profile 皆拒、TM 密碼雜湊不變**；學員、不存在、auth=cas（422 `auth_unsupported_password`）、停權者均正確；授予系統角色→即時 entitled、移除→即時撤銷；opid 冪等（replay／409 `opid_reuse`）、回應與 opid 表不含密碼；AICC `provision()` 拒 asym／學員／不存在者且不建帳號；`seed_from_mig_map`／`verify_seeded` 對 asym 維持 `pending_admin`＋`ROLE_ASYMMETRIC`、不可登入；T7.17 重指向已啟用 link → 409。T7.18 見 §4 F4（同 409，detail 字串因測試順序不同） |
| 8 | 原生改密／停機／開關 | **PASS** | T8.1–T8.11：TM 原生改密零橋接活動、AICC 即時跟隨（無快取）；**TM 掛掉 → 驗證 fail-closed（`peer_disabled`）、改密被拒（`uncertain`）、不排隊、密碼欄不變、UI 回報 `peerdown`、手動帳號不受影響、既有 session 保持（`skipped`）**；AICC 開關 OFF → 整合帳號登入 fail-closed、`can_change_password=false`；ON → 握手重建、登入恢復 |
| 9 | Moodle PHPUnit（外掛既有測試） | **BLOCKED**（見 §6） | Windows MAX_PATH：TM 22 案、auth 5 案皆在 teardown 因 unlink 路徑 >259 失敗；AICC local 外掛無 	ests/ |

> 彙總：**FAIL（產品缺陷）0 項**；**BLOCKED 1 項（PHPUnit，環境因素）**；INFO／低風險發現 4 項（§4）。

## 4. 發現（INFO／低風險，非阻擋 smoke）

| ID | 發現 | 嚴重度 | 建議 |
|----|------|--------|------|
| F1 | **CSV 更名殘留視窗**：`tool_uploaduser` 以 `$DB->set_field` 直寫、無事件，username 在下一次對帳（TM 排程／AICC 5 分鐘 scan）前已改。與 `REMAINING_BLOCKERS` C1 一致 | 已知（C1） | P6 文件列為合規殘留；對帳頻率可設定 |
| F2 | **dead_letter 不會因「回改 email」自動清除**：T4.13 預期還原後清除，實測仍 `dead_letter`（需 admin 重送／清除）。無資料錯誤，只是 queue 殘留 | 低 | 回改值＝已同步雜湊時刪除該列；或於 admin UI 提供清除 |
| F3 | **CSV 改 `auth` 欄使帳號回本機 auth → 與 AICC link 衝突**：當 TM 端 link 仍 active，AICC 該帳號進 `conflict`，AICC 排程（T5.9）因此不再對該帳號還原 username；密碼欄仍被中和（T5.11 PASS）。fail-safe（不放行登入），但需 admin 處理衝突 | 低～中 | P5 admin 頁需顯示 conflict 清單與處置指引 |
| F4 | `link/register`：「AICC user 已綁他人」與「TM user 已有 active link」兩種衝突，若同時成立，回傳 `link_exists_active`（優先於 `aicc_userid_linked_elsewhere`）。皆 409、無靜默重綁；測項期待字串只對單一情境成立 | 資訊 | 規格補充錯誤碼優先序即可 |

> 重跑說明：初次整套執行後，為蒐集可保存 log，於同一台站重跑腳本。T4.13／T5.0／T5.9／T7.18 在重跑狀態（殘留的 dead_letter、tm_csv 的 conflict link、tm_inst2 已 active）下表現不同，已於上表歸因，**不是新缺陷**。T7.19–T7.24 在清除重跑殘留後重新全數 PASS。

## 5. 本次 P4 修復與提交

| Repo／Branch | Commit | 內容 |
|--------------|--------|------|
| `feature/instructor-bridge-aicc` | `061fee6` | `fix(aicc): strip UTF-8 BOM from privacy provider (fatal: namespace must be first statement)` — `classes/privacy/provider.php` 開頭 BOM（由 `c37610e` 引入）導致 PHP fatal；`php -l` 發現；已推送 origin |
| `docs/p1-instructor-integration-spec` | 本文件 | P4 結果 |

> **同類風險**：AICC 分支基線尚有其他檔案帶 BOM（`b258e47` 提交訊息亦帶 BOM）。僅 `provider.php` 會致命（`namespace` 前輸出）；其餘建議於 P6 打包前統一 `strip BOM` 並以 `php -l` 全量掃描。

## 6. PHPUnit 狀態

- 已用 PHP 7.2 在兩站完成 `admin/tool/phpunit/cli/init.php --disable-composer`。
- 在預設 dataroot 下，TM 套件 **22/22 全錯**，錯誤皆為 `unlink(...\_temp_…\check_password_policy_lib…cache): No such file`——Moodle `remove_dir()` 會逐層把目錄改名為 `_temp_<md5>` 後再刪，Windows 路徑超過 259 字元（MAX_PATH）即失敗；**環境因素，非外掛缺陷**。
- 已改用極短 dataroot（`D:\ptm`、`D:\paicc`）重新初始化。結果見 §6.1。

### 6.1 短路徑重試結果（`D:\ptm`／`D:\paicc`，重新 init 成功）

| 套件 | 站 | 結果 |
|------|----|------|
| `local_tm_certification_testsuite`（TM 0.13.0；含 `attendance_binary_grade_test`、`bridge_signer_test` 等 22 案） | tm | `Tests: 22, Assertions: 95, Errors: 22`；**0 Failures**；22 筆錯誤全為 `unlink(D:\ptm/_temp_…×5/…libphp-….cache): No such file`（`tearDown`→`reset_all_data`→`remove_dir`），路徑仍 >259 字元（5 層 `_temp_`＝195 字元）。 |
| `auth_tm_instructor_testsuite`（5 案） | aicc | `Tests: 5, Assertions: 12, Errors: 5`；5 筆皆為同一 unlink／MAX_PATH 錯誤，0 Failures。 |
| `local_tm_certification_testsuite`（AICC 0.27.0-AICC） | aicc | **無測試可執行**：AICC 分支 `local/tm_certification/` 目前**沒有 `tests/` 目錄**（缺口，見 §7 P6 第 6 項）。 |

判定：**BLOCKED（環境）**。縮短 dataroot 仍不夠（`remove_dir` 巢狀改名使路徑長度＝根路徑＋5×39＋檔名）。因所有錯誤都出現在 teardown，**不能**宣稱測試通過；0 Failures 僅為參考。解法（P6 前於 CI／Linux 執行）：在 Linux 或啟用長路徑的環境跑 `phpunit`；本 P4 以 §3 的 CLI／raw-HTTP 整合 smoke 取代，覆蓋 signer／entitlement／auth 邏輯，且為雙站真實往返。
## 7. 剩餘 P5／P6 阻擋

**P5（UI／文案／i18n）**
1. AICC admin：conflict／`pending_admin`／`ROLE_ASYMMETRIC`／`dead_letter` 清單與處置按鈕（F2、F3）。
2. 對使用者的訊息：`err_username_locked`、`peerdown`（改密被擋）、`not_entitled`、`ticket_used` 等 en＋zh_tw 文案驗收；錯誤頁不洩漏細節。
3. 改密／忘記密碼頁在 TM 停機時的呈現（目前 `password_change_state` = `peerdown`）。

**P6（版號／打包／交付）**
1. 全量 `php -l` 與 BOM 掃描（§5）；`version.php`／`dependencies`（`auth_tm_instructor` → `local_tm_certification` ≥ 0.27.0）。
2. 僅用 `tar.exe` 打包並驗證 zip 內 0 筆含 `\`。
3. 對帳排程頻率與 CSV 更名殘留（F1）之正式文件化；**不可稱完全符合「禁止變更 username」**（C1）。
4. 部署前置：TM `bridge_enabled`／secret／peer URL、AICC 設定；正式站為 **HTTPS**（QA 以自簽憑證驗證憑證驗證路徑）；`gradebookroles` 無關。
5. Owner 於正式站執行 P7 前，需重做**真實 LDAP／SAML2 講師**的驗收範圍判定（`T3`）；本 P4 僅涵蓋 manual 與 cas（不支援，422）。
6. 於 Linux／CI 補跑 PHPUnit（§6），並補 AICC `local_tm_certification` 的 `tests/`（bridge crypto／integrity／idlink；目前 AICC 分支無此目錄）。
7. 未涵蓋：真實瀏覽器 UI（僅 HTTP 層）、多台 web／Redis session、clock skew 大於 ±300s 的部署、效能／並發。

## 8. 復現方式（摘要）

1. 準備兩份 Moodle 3.10.4＋MariaDB／各自 dataroot，`php 7.2`；安裝各分支外掛。
2. TM：`peer_wwwroot`、`shared_secret`、`bridge_enabled=1`、`roles_instruct`；AICC：`bridge_peer_url`、`bridge_secret`、`bridge_instructor_roleid`、啟用 `tm_instructor` auth。
3. AICC 必須走 HTTPS（SSO return 僅接受 https）；QA 以 TLS 終結 proxy＋自簽憑證，TM 端 `curl.cainfo` 指向該憑證。
4. 以 `admin::enable()` 完成雙向握手後執行各腳本。腳本與密鑰不入庫。
