# P6 Round-2 — 執行期殘留測試結果（Workstream D）

> 範圍：**隔離 QA 雙站**（本機 `127.0.0.1`），**無**正式 VM／正式 DB／部署。不含密鑰：測試密碼與共用密鑰僅存 QA 機本機
> `p4_secrets.json`／`p6_secrets.json`／`D:\u6\u6_secrets.json`（未入 git）。測試帳號皆為合成帳號（`p6d_*`），無真實 PII。
> 日期：2026-12-16。PHP 7.2.34、Moodle 3.10.4、MariaDB 10.3.39。未修改 Windows 系統設定（MAX_PATH）。

## 0. 統計

| 範圍 | PASS | FAIL | BLOCKED | N/A | 備註 |
|------|-----:|-----:|--------:|----:|------|
| 執行期矩陣 1～10 | **110** | **1** | 0 | **1** | 另有 5 筆 INFO（觀察，不計入判定） |
| PHPUnit（3 套件／66 tests） | **64** | **1** | 0 | — | 1 skipped（`mod_attendance` 未安裝）；FAIL＝測試夾具依賴環境，非產品缺陷（§3） |

- 唯一矩陣 FAIL：**F-P6D-1** AICC 自訂登入頁錯誤碼對應錯置（§4，既有缺陷，非本輪引入；fail-closed 不受影響）。
- N/A：8.9 LDAP 管理員／講師回歸（QA 無 LDAP 目錄；依 GM：QA 無 LDAP → N/A，留待 P7）。
- PHPUnit 在**未修改的 Windows Core** 上為 **BLOCKED（MAX_PATH）**；以 QA 一次性 Core 副本上的暫時 shim 取得實際結果後已還原（§3）。

## 1. 受測版本（全部為 origin 最新，撰寫時 `git fetch` 確認無更新 commit）

| 元件 | Branch | Commit | 版本 |
|------|--------|--------|------|
| TM `local_tm_certification` | `feature/instructor-bridge-tm` | `611fded` | 0.13.1／`2026121603` |
| AICC `local_tm_certification` | `feature/instructor-bridge-aicc` | `b3ecac3` | 0.27.2-AICC／`2026121603` |
| `auth_tm_instructor` | `feature/auth-tm-instructor` | `0eb105e` | 0.1.2-AICC／`2026121603`（依賴 local ≥ `2026121603`） |

- 所有結果檔時間皆晚於三元件同步至 P4（08:26／08:30／08:33），**無**因 sibling 新 commit 而需重跑的項目。
- 重跑紀錄：項目 5、6 因**測試工具**缺陷重跑（表單抓取把空的多選 `interests[]` 送成 `['']`，Core tag 程式擲 `get_in_or_equal()` coding_exception → `user_updated` 事件未觸發）。修正後重跑之結果為準；項目 4 的 Admin 改密（TM 斷線）在密碼步驟即被拒，早於 interests，故不受影響。

## 2. 測試台

| Rig | 用途 | 位址 |
|-----|------|------|
| **P4**（既有） | 項目 1～8 | TM `http://127.0.0.1:8092`；AICC `https://127.0.0.1:8443`（TLS proxy → 8091） |
| **u6**（新建） | 項目 9、10＋PHPUnit：正式基準 TM 0.12.12／AICC 0.26.9-AICC 全新安裝後**依序升級** | TM `http://127.0.0.1:8192`；AICC `https://127.0.0.1:8543`（→ 8191）；前綴 `u6_`；PHPUnit 前綴 `v6_`、dataroot `D:\x`／`D:\y` |

- 角色以設定指定（`roles_instruct`／`bridge_instructor_roleid`），無寫死 shortname；AICC `auth=manual,tm_instructor`。
- P4 為多個 agent 共用：sibling 曾重設 `tm_inst1/2` 密碼並改動共用工具目錄 → 本輪改用專屬帳號 `p6d_i1/i2/i3/stu/admin` 與私有工具目錄（repo 外 `D:\aicc-moodle-qa\p4\tools\wsd_fdceb5\`）。
- 工具：raw HTTP（cURL，不跟隨 redirect，手動追 hop）＋ CLI 輔助（`p6cli.php` 直接查 DB／執行 task）。Windows `escapeshellarg()` 會把 `!`、`%` 換成空白 → 參數一律 base64 傳遞。

## 3. PHPUnit

| 套件（u6 副本） | 結果 | 證據 |
|-----------------|------|------|
| AICC `local_tm_certification_testsuite`（含 `bridge_integrity_test`、`bridge_password_policy_test`） | **PASS** 28／28（65 assertions） | `OK (28 tests, 65 assertions)` |
| AICC `auth_tm_instructor_testsuite` | **PASS** 6／6（16 assertions） | `OK (6 tests, 16 assertions)`；另於未改 Core、乾淨 dataroot 單獨執行亦 `OK` |
| TM `local_tm_certification_testsuite`（含 `bridge_service_test`、`bridge_signer_test`） | **30 PASS／1 FAIL／1 SKIP** | 見下 |

**MAX_PATH（未改 Core 時 BLOCKED）：** 短路徑 `phpunit_dataroot`（`D:\x`／`D:\y`）＋ `init.php --disable-composer` 成功；但每個測試結束的 dataroot 重設
`remove_dir()` 會把每層目錄先改名為 `_temp_<32hex>`，`cache/cachestore_file/default_application/<def>/<x>-cache/<file>` 共 5 層 →
`3 + 5×39 + 73 ≈ 271 > 260`，即使 1 字元 dataroot 亦超過：

```
unlink(D:\y/_temp_7f3d…/_temp_581c…/_temp_76d8…/_temp_b6ec…/_temp_558f…/pre_processor_message_send_libphp-1c83….cache): No such file or directory
lib/moodlelib.php:9941 … lib/testing/classes/util.php:792 … advanced_testcase.php:114
Tests: 28, Assertions: 65, Errors: 28.
```

- `$CFG->cachedir` 無效：PHPUnit bootstrap 以白名單重建 `$CFG`（`cachedir` 不在內）；QA PHP 無 APCu 可替換 application store。
- **取得實際結果的方法（QA 限定、已還原）：** 僅在一次性 u6 Core 副本 `lib/moodlelib.php` `remove_dir()` 加條件「PHPUnit 時不做 rename」；外掛與產品 repo 未動；跑完即還原，
  檔案 hash 與 P4 Core 一致（已驗證）。未改 shim 前的錯誤堆疊皆落在 reset 成功路徑（`advanced_testcase.php:114/132`、`basic_testcase.php:84`），與 shim 後結果一致。
- **TM FAIL（測試夾具，非產品）：** `bridge_service_test::test_password_verify_and_update_report_unsupported_for_saml2_like_auth`
  期望 `auth_unsupported_password`、實得 `auth_fail`。根因（暫時 probe 測試已刪除）：QA 未安裝 `auth_saml2`，Core `create_user()` 以 `PARAM_AUTH`
  清掉未安裝的 auth → `The property 'auth' has invalid data and has been cleaned.`、`auth=''` → 不在 PASSWORDLESS 清單 → `is_enabled_auth('')` 失敗 → `auth_fail`。
  產品邏輯在 `auth=saml2` 真實存在時正確。**建議（TM 線）：** 改用已安裝之無密碼 Core auth（如 `cas`／`shibboleth`／`nologin`）或 `exists_auth_plugin('saml2')` 為否時 skip。
- SKIP：`attendance_binary_grade_test`（`mod_attendance` 未安裝，既有）。

## 4. 執行期矩陣

### 項目 1 — 自訂登入關閉／緊急還原 → 講師仍可登入：**11 PASS**

| # | 結果 | 證據 |
|---|------|------|
| 1.1～1.2 | PASS | 自訂登入 ON：`alternateloginurl=…/local/tm_certification/login.php`；GET `/login/index.php` → 303 至外掛頁 |
| 1.3～1.4 | PASS | 外掛頁講師登入（TM 驗證）`session_user=17`；錯誤密碼被拒、無本機備援 |
| 1.5 | PASS | `cli/emergency_restore_login.php` → `result=emergency_native;alternateloginurl_cleared_if_ours`、`enabled=0` |
| 1.6～1.9 | PASS | 原生 `/login/index.php` 200；講師經 `auth_tm_instructor` 登入成功；AICC 密碼欄仍 `not cached`；錯誤密碼被拒 |
| 1.10 | PASS | `login_page_manager::disable()` 後原生 URL 恢復、講師可登入 |
| 1.11 | PASS | 自訂登入 OFF＋橋接 OFF：手動管理員可登入；講師 fail-closed，訊息「Instructor sign-in through TM Online Training is currently switched off…」（UI 小瑕疵：訊息重複兩次） |

### 項目 2 — Core 登入頁 IdP 按鈕＋密碼登入：**5 PASS／1 FAIL**

| # | 結果 | 證據 |
|---|------|------|
| 2.1～2.2 | PASS | 橋接 OFF 無按鈕；ON 時 `loginpage_idp_list` → `…/bridge/v1/index.php?route=sso%2Fstart`，標籤「Instructor sign-in (TM Online Training)」 |
| 2.3 | PASS | 按鈕 → TM `sso/ticket` → AICC `sso/redeem` → `/my/`，`session_user=17` |
| 2.4～2.5 | PASS | 無 TM session → 停在 TM 登入頁；TM **學員** session → 拒絕，無 AICC session |
| 2.6 | **FAIL** | **F-P6D-1**：自訂登入 ON 時對 Core `/login/index.php` POST 錯誤密碼 → `login.php?errorcode=3` → 顯示「不幸地，您所使用的瀏灠器的cookies功能目前未啟動」（未知帳號同）。Core 3.10：`1=cookiesnotenabled`、`2=invalidusername`、`3=invalidlogin`、`4=sessionerroruser`；外掛 `login.php` switch 把 1／3 對調。由 `54ca18c`（0.21.0-AICC，2026-12-09）引入，**非**本輪 regression；但會蓋掉橋接營運訊息（見 4.1b）。仍 fail-closed。修正：依 Core 對應並補 case 4。 |

### 項目 3 — Web Service token（已連結講師）：**5 PASS**（＋1 INFO）

| # | 結果 | 證據 |
|---|------|------|
| 3.1～3.2 | PASS | `login/token.php?service=moodle_mobile_app` 以 TM 密碼取得 token（len 32）；REST `core_webservice_get_site_info` → `userid=17` |
| 3.3～3.5 | PASS | 錯誤密碼 `invalidlogin`；發 token 後仍 `not cached`；橋接 OFF 時正確密碼亦拒 |
| 3.6 | INFO | 橋接 OFF 後**先前**已發 token 仍可用（Moodle token 不綁 auth 狀態）→ 殘留，見 §5 |

### 項目 4 — TM 斷線 → AICC 忘記密碼 fail-closed、不產生本機密碼：**19 PASS**（＋2 INFO）

| # | 結果 | 證據 |
|---|------|------|
| 4.0a～c | PASS | 講師 session 建立；TM 正常時先取得一枚 reset token（供 4.5）；停 TM（`errno=7`） |
| 4.1／4.1c | PASS | Core 登入正確 TM 密碼 → 拒絕（2.55 s）；`authenticate_user_login` false（reason 3），欄位 `not cached` |
| 4.2～4.4 | PASS | AICC 忘記密碼頁（username／email）通用回覆、`resets=0`；原生 `forgot_password.php` 亦 `resets=0`（`can_reset_password` 依 TM 健康） |
| 4.5 | PASS | 斷線前的 token → 設密碼失敗：「The result from TM Online Training is uncertain. The password was not changed…」；欄位 `not cached`、未登入 |
| 4.6～4.8 | PASS | 既有 session 保留；`change_password.php` → `account.php?section=password`；無表單，鎖定面板「目前無法連線至 TM Online Training…未做任何變更」 |
| 6.4（TM 斷線） | PASS | Admin editadvanced 設講師新密碼 → 「Failed to update password on external auth: tm_instructor」；欄位 `not cached` |
| 4.9～4.11 | PASS | AICC pending 無 password／username／auth 列、無 password 欄；學員、手動管理員可登入 |
| 4.12～4.14 | PASS | TM 回復；TM 仍為原密碼（斷線期間未套用任何變更）；AICC 立即恢復登入（0.62 s） |
| 4.1b | INFO | 斷線時 Core POST 顯示 cookies 訊息而非「TM unreachable」＝F-P6D-1 |
| 4.15 | INFO | 斷線期間 bridge 稽核事件無密碼內容（設計上） |

### 項目 5 — AICC 斷線／掛住 → TM 改密仍成功（R1～R4，不排隊）：**16 PASS**

| # | 結果 | 證據 |
|---|------|------|
| 5.0a～b | PASS | TM session；AICC 停止（`errno=7`） |
| 5.1 | PASS | TM 講師自改密 `login/change_password.php` 成功（0.98～1.0 s） |
| 5.2 | PASS | TM Admin editadvanced 設密碼成功（303，0.7 s） |
| 5.3 | PASS | TM 忘記密碼 token＋設新密碼完成 |
| 5.4 | PASS | TM `admin/cli/reset_password.php` → `Password changed` |
| 5.5～5.7 | PASS | AICC **掛住**（blackhole 只 accept 不回應）：自改密 0.88 s、Admin 改密（`user_updated` observer 路徑）0.65 s；TM 對 AICC **0 次連線** |
| 5.8 | PASS | TM pending 無 password／username／auth 列；無 password 欄；測試帳號列數 0 → 0 |
| 5.9 | PASS | `password_control::audit_sources()` 0 violations；allowed_fields＝`firstname,lastname,email` |
| 5.10 | PASS | TM `profile_sync` 拒 password／newpassword／username／auth（`bridge_exception`），email 接受，0 列寫入 |
| 5.11～5.13 | PASS | AICC 回復；三位講師以斷線期間在 TM 改的新密碼登入、舊密碼拒（無快取）；欄位皆 `not cached` |
| 5.14 | PASS | AICC `pending::enqueue` 拒 password／newpassword／username／auth（`coding_exception`），0 列寫入 |

### 項目 6 — Admin 重設講師密碼＋GM#4 auth 切換：**14 PASS**（＋1 INFO）

| # | 結果 | 證據 |
|---|------|------|
| 6.0 | PASS | 前置：橋接 ON；`p6d_i3` auth=tm_instructor、not cached、link active |
| 6.1a／6.1／6.1b | PASS | AICC Admin editadvanced 設密碼（303）→ TM hash 吻合；AICC 仍 not cached；新密碼可登入、舊密碼拒 |
| 6.2 | PASS | TM Admin 設密碼 → AICC 立即跟隨，舊密碼拒 |
| 6.3a～c | PASS | AICC `reset_password.php` 對整合帳號 → `Can not find user`（Core 只查 `auth=manual`）＝no-op；該密碼無法登入、TM 不變；`bridge_integrity` 後仍 not cached |
| 6.4／6.4b | PASS | editadvanced **auth=manual＋密碼**同次儲存 → 同一請求內還原為 tm_instructor、not cached、link active；所填密碼無法登入、TM 未變 |
| 6.5／6.5b | PASS | editadvanced **只改 auth=manual** → 同一請求內還原（`user_updated` → `integrity::enforce`）；講師仍可經 TM 登入 |
| 6.6 | PASS | editadvanced 改 username → 拒：「The username of an instructor account linked to TM Online Training cannot be changed.」 |
| 6.7 | PASS | AICC pending 無 password／username／auth 列 |
| 6.8 | INFO | bridge 事件：`password_update:ok×1`、`password_verify ok×4／fail×4`、`auth_convert:ok×2`、`auth_conflict:conflict×2`（觸發管理員通知，1 h 節流） |

### 項目 7 — CSV 批次密碼＋CSV 更名殘留（量測視窗）：**11 PASS**（＋1 INFO）

模擬 crontab `* * * * * php admin/cli/cron.php`（對齊整分鐘），更名時間點於該分鐘內隨機，每 0.5 s 輪詢。

| # | 結果 | 證據 |
|---|------|------|
| 7.0 | PASS | 前置：`p6d_i2` 已連結 |
| 7.1 | PASS | **AICC CSV 只更名**（`uploaduser.php --uutype=3 --uuupdatetype=1 --uuallowrenames=1`）：CLI 輸出 `Username: p6d_i2-->p6d_i2zz`、`Users updated: 1`；CLI 結束時已還原（`after_config` shutdown scan，`username_revert` 事件 1）＝**同一請求** |
| 7.2 | PASS | AICC CSV password 欄（`--uupasswordold=1`）→ `Users updated: 0`；仍 not cached；CSV 密碼無法登入、TM 密碼可 |
| 7.3 | PASS | AICC CSV `auth=manual` → 同一請求還原 tm_instructor＋not cached、link active |
| 7.4～7.5 | PASS | **TM CSV 批次密碼** → TM hash 更新；AICC 立即跟隨、舊密碼拒；AICC not cached；TM pending 無禁止欄位 |
| 7.6 | PASS | 排程：TM `reconcile_bridge_usernames` `*`；AICC `bridge_integrity` `*/1`；皆啟用 |
| 7.7 | PASS | **TM CSV 只更名** → 可見後由 reconcile 還原：**視窗 55.5 s**（於該分鐘第 9 秒更名） |
| 7.8 | PASS | TM raw DB 更名 → **17.2 s** 還原（第 47 秒） |
| 7.9 | PASS | AICC raw DB 更名（非 uploaduser）→ `bridge_integrity` **46.6 s** 還原（第 17 秒） |
| 7.10 | INFO | cron.php 執行時間：TM `[40.9, 3, 6.8, 3.7, 3.5]` s；AICC `[43, 3.1, 8, 3.8]` s（首輪為閒置後補跑） |
| 7.11 | PASS | 全部更名後兩站 username 皆原值、link active、講師可登入 |

### 項目 8 — 學員＋LDAP 管理員回歸：**8 PASS／1 N/A**

| # | 結果 | 證據 |
|---|------|------|
| 8.1～8.6 | PASS | AICC 學員 Core／自訂頁登入、錯誤密碼拒；非整合手動帳號、手動管理員可登入；學員保持 `auth=manual`＋本機 hash（橋接不碰非講師） |
| 8.7～8.8 | PASS | TM 學員、TM 手動管理員可登入 |
| 8.9 | **N/A** | QA 無 LDAP 目錄（QA auth＝`manual,tm_instructor`；正式＝`email,ldap`）。需 Owner P7 測試帳號，見 `LDAP_SAML2_SCOPE.md` |

另：u6 升級後 10.12／10.14 再驗學員／管理員（計入項目 10）。

### 項目 9 — auth 外掛安裝＋相依：**4 PASS**（u6）

| # | 結果 | 證據 |
|---|------|------|
| 9.1 | PASS | AICC local 仍 0.26.9（`2026121502`）時放入 auth 0.1.2 → `admin/cli/upgrade.php` exit 1：`Dependencies check failed for auth_tm_instructor` / `You must solve all the plugin requirements…` |
| 9.1b | PASS | 拒絕後 DB 未變：auth `db=null`、local `db=2026121502` |
| 9.2 | PASS | 全部升級後 `uninstall_plugins.php --plugins=local_tm_certification` → `Can not be uninstalled`（auth 相依） |
| 9.3 | PASS | 依正確順序（先 local 後 auth）安裝 auth → exit 0，`db=disk=2026121603` |

附註：若 local 與 auth **同時**放上磁碟，Moodle 以磁碟版本檢查相依，同一次 upgrade 可能先處理 auth 亦可通過（P4 觀察）；交付 SOP 仍應維持「先 local 後 auth」。

### 項目 10 — 三外掛依序升級後完整雙站流程：**17 PASS**（u6）

| # | 結果 | 證據 |
|---|------|------|
| U1 | PASS | TM 0.12.12 → 0.13.1：exit 0，`++ Success ++`，新增設定 `bridge_peer_wwwroot`／`bridge_shared_secret`／`bridge_enabled`，`db=disk=2026121603` |
| U2 | PASS | AICC local 0.26.9 → 0.27.2：exit 0，`db=disk=2026121603` |
| U3 | PASS | auth 0.1.2 安裝：exit 0，`db=disk=2026121603` |
| 10.1～10.2 | PASS | AICC `enable()` 握手 TM ack（`peer_on:true`）；升級註冊新 1 分鐘 task（TM `*`、AICC `*/1`） |
| 10.3 | PASS | TM 登入 → AICC IdP 按鈕 → **SSO 首次連結**：建立 AICC 帳號 auth=tm_instructor、not cached、session 建立、link active |
| 10.4～10.6 | PASS | AICC Core 登入（TM 即時驗證）；TM 改密 → AICC 跟隨、舊拒；AICC Admin 設密碼 → TM 更新（303） |
| 10.7～10.8 | PASS | Admin auth 改 manual → 同請求還原；AICC CSV 只更名 → 同請求還原 |
| 10.9～10.10 | PASS | AICC pending 拒 password／username／auth；TM audit 0 violations |
| 10.11～10.13 | PASS | 停 TM：講師登入 fail-closed（2.35 s）、not cached；學員＋手動管理員可登入；TM 回復後講師恢復 |
| 10.14 | PASS | TM 學員可登入 |

## 5. GM Update 3 行為對照

| # | 行為 | 結果 | 對應 |
|---|------|------|------|
| 1 | AICC CSV 只更名同一請求還原（uploaduser `after_config`） | PASS | 7.1、10.8 |
| 2 | 其他 raw DB username 寫入 1 分鐘內修正（cron `*/1`） | PASS | 7.8（TM 17.2 s）、7.9（AICC 46.6 s）；TM CSV 55.5 s（7.7） |
| 3 | TM 斷線：登入／改密／忘記密碼 fail-closed，無本機密碼、無排隊 | PASS | 4.1～4.11、10.11 |
| 4 | Admin auth 切離 tm_instructor → 還原、不快取、link active | PASS | 6.4、6.5、7.3、10.7 |
| 5 | pending enqueue 拒 password／username／auth | PASS | 5.10、5.14、10.9 |
| 6 | 依序升級 TM → AICC local → auth，再雙站 smoke | PASS | 9.x、U1～U3、10.x |
| 7 | Core 登入入口＋自訂登入關閉路徑 | PASS（訊息 FAIL） | 1.x、2.1～2.5；2.6 FAIL（F-P6D-1） |
| 8 | 學員回歸；LDAP 管理員 QA 無 LDAP → N/A | PASS／N/A | 8.x、10.12、10.14；8.9 |

## 6. 殘留與建議

| ID | 嚴重度 | 內容 | 建議／負責 |
|----|--------|------|-----------|
| F-P6D-1 | 低（UX；安全性不受影響） | AICC `login.php` errorcode 1／3 對調；自訂登入 ON 時 Core POST 顯示 cookies 訊息、蓋掉「TM unreachable／橋接關閉」訊息 | AICC 線：依 Core 3.10 對應（1 cookies／2 invalidusername／3 invalidlogin／4 sessionerroruser） |
| T-P6D-1 | 低（測試） | TM PHPUnit saml2 測試依賴 `auth_saml2` 已安裝 | TM 線：改用已安裝無密碼 auth 或條件 skip |
| R-3.6 | 中（營運） | 橋接 OFF 後既有 WS token 仍有效 | 文件化「關閉橋接時至 Admin > Manage tokens 撤銷」或於 disable 時撤銷整合講師 token（需 Owner 決策） |
| R-7 | 已知殘留 | TM CSV 只更名可見 ≤ 1 cron 分鐘＋cron 執行時間（實測 55.5 s）；cron 停止則持續到下次執行 | 維持設定頁說明；正式 cron 必須每分鐘 |
| R-UI | 極低 | 1.11 自訂登入頁「switched off」訊息重複顯示兩次 | AICC 線順手修 |
| R-LDAP | — | LDAP 講師／管理員執行期未驗 | P7 以 Owner 提供之 LDAP 測試帳號驗證 |
| R-PU | 環境 | Windows 上 PHPUnit 需 LongPaths 或 Linux CI 才能在未改 Core 下全綠 | 建議以 Linux CI（或 Owner 決定是否開 LongPathsEnabled）作為正式 PHPUnit 證據 |

## 7. F-P6D-1 修正後重測（2026-12-16，AICC `2fecb48`／0.27.3-AICC）

P4 隔離站；自訂登入 ON。腳本（QA 機、不入庫）：`p6_fp6d1_retest.php`。

| # | 結果 | 證據 |
|---|------|------|
| 2.6 | **PASS** | Core POST 錯誤密碼 → `login.php?errorcode=3` →「登入無效，請重試」（非 cookies） |
| 2.6b | **PASS** | 未知帳號同「登入無效，請重試」 |
| map.1／3／4 | **PASS** | `errorcode=1` cookies；`3` 登入無效；`4`「您的連線逾時，請重新登入。」 |
| 4.1／4.1b | **PASS** | TM 停機＋正確密碼 fail-closed；訊息為 TM 整合無法使用／無法連線，**不是** cookies |

矩陣重計（僅 2.6 FAIL→PASS）：**PASS 111／FAIL 0／BLOCKED 0／N/A 1**。

TM PHPUnit（夾具 `ce419a8`，u6）：**32 PASS／0 FAIL／1 skip**（`mod_attendance`）。未改 Core 時 MAX_PATH 仍 BLOCKED；一次性 shim 後全綠，Core 已還原（hash 與 P4 一致）。

1.11「switched off」重複：Core `loginform.mustache` 螢幕閱讀器副本＋可見 alert；不改 Theme／Core，畫面實際只顯示一次。

## 8. 環境阻擋／注意

- **MAX_PATH：** 見 §3；未改 Windows 設定。QA shim 僅存在於 u6 一次性 Core 副本執行期間，已還原並以 hash 驗證。
- **無 LDAP／`auth_saml2`／`mod_attendance`：** 8.9 N/A；T-P6D-1；1 skip。
- **共用 P4 rig：** sibling agent 同時改密／改工具 → 專屬帳號與私有工具目錄；另一個重複的 Workstream-D agent 已於 `D:\u6\NOTE_FROM_D1_AGENT.txt` 留言退出，並修正 robocopy `/XF config.php` 誤排除 Core `cache/classes/config.php` 造成的 u6 安裝失敗（已重新安裝）。
- **短暫干擾：** 項目 4／5 停啟 P4 伺服器、切換橋接與自訂登入頁，結束時皆已還原（自訂登入頁 ON、橋接 ON、三站服務在線）。
