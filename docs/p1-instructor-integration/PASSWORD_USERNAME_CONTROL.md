# P1-4 密碼與 Username 原生寫入控制驗證

| 環境 | Moodle 3.10.4 核心＋規格 D1／D3／D14／§3.2／§5 |
|------|-----------------------------------------------|
| 證據來源 | 靜態：QA 核心 `D:\aicc-moodle-qa\moodle`（`version.php` 2020110904 ＝ 3.10.4）逐行引用；執行期：QA（PHP 7.2.34、MariaDB、拋棄式帳號，已清除）。腳本：`tools/p1_password_username_probe.php`、`tools/p1_editadvanced_http_probe.php`；原始輸出：`evidence/D_*_20261215.txt` |
| 狀態 | **尚不能視為已完全符合核准規格**（見 §7 合規落差）。本輪（工作流 D）把原 CSV **BLOCKED** 改為**已實測**：結論為「**存在繞過**」，非「安全」 |

> QA 的 LDAP 未設定；PHP 7.2.34（正式 7.2.24，同 minor）。`user_password_updated`／`user_updated` 事件以 `logstore_standard_log` 查證。

---

## 1. 入口矩陣（Moodle 3.10.4，已逐行核對）

| 入口 | 站 | 核心路徑（QA 檔:行） | 呼叫 `auth->user_update_password`？ | 寫入前可攔？ | 事後事件 |
|------|----|----------------------|--------------------------------------|--------------|----------|
| 自行改密 | TM | `login/change_password.php:114` | **是** | 僅 `auth` 外掛自身 | `user_password_updated`（`lib/moodlelib.php:4908`） |
| 忘記密碼完成 | TM | `login/lib.php:286` | **是** | 同上 | 同上 |
| Admin 進階編輯密碼 | 兩站 | `user/editadvanced.php:205/223`（執行期 E4 實測） | **是** | 同上 | 同上 |
| Admin／CLI CSV 密碼（內建 auth，`is_internal()=true`） | 兩站 | `admin/tool/uploaduser/classes/process.php:838`、`976` → `user_update_user($existinguser, false, false)` `process.php:848` → `user/lib.php:193` | **否**（直寫雜湊） | **否** | 僅 `user_updated`（`process.php:867`）；**無** `user_password_updated` |
| Admin／CLI CSV 密碼（`is_internal()=false`） | 兩站 | `process.php:809-811`（更新）、`978-980`（新建） | 否；**改寫 `not cached`** | — | `user_updated` |
| CSV 更改 `auth` 欄 | 兩站 | `process.php:697-701`；同次再寫密碼 `process.php:816-839` | 否 | **否** | `user_updated` |
| CSV「覆寫＋預設值」且檔無 auth 欄 | 兩站 | `process.php:518-531`（表單預設 `auth` 寫入 `$user`）→ `697-701` | 否 | **否** | `user_updated` |
| WebService `core_user_update_users` | 兩站 | `user/externallib.php:613` → `user_update_user($user, true, false)` → `user/lib.php:195-205`（**經 auth**） | **是**（`can_change_password()` 為真時） | 否 | `externallib.php:651` 觸發 `user_updated` |
| Admin 改 Username（進階編輯） | 兩站 | `user/editadvanced.php:218` `user_update_user` | — | **僅** `auth->user_update()`（`editadvanced.php:214`，§6） | `user_updated` |
| CSV 改 Username（`oldusername`＋「允許更名」） | 兩站 | `process.php:585-631`，**`process.php:619` 為 `$DB->set_field`** | — | **否** | **更名單獨成行 → 不觸發任何事件**（C6） |
| WS 改 Username | 兩站 | `externallib.php:469`、`613` | — | 否 | `user_updated`（`651`） |
| 自行改 Username | — | `user/edit.php`／`edit_form.php`／`editlib.php` **無 username 欄位** | — | — | 核心 UI 不提供 |
| 名冊預設密 | AICC | `apply_default_password` | 程式閘門 | idlink 使用者跳過 | — |

**不得**將事後 observer 描述為寫入前阻擋。

---

## 2. 程式證據（引用，QA 核心）

- `login/change_password.php:114`：`$userauth->user_update_password($USER, $data->newpassword1)`。
- `login/lib.php:286`：`$userauth->user_update_password($user, $data->password)`（`get_auth_plugin($user->auth)`，`:285`）。
- `user/editadvanced.php:176-180`：`$authplugin` ＝ 表單**送出**的 `auth`（無則為使用者現有 auth）；`:205`、`:223` 改密經 `user_update_password`；`:214` `$authplugin->user_update($user,$usernew)` **早於** `:218` `user_update_user`。
- `user/edit.php:224`：自編 `auth->user_update` 後才 `user_update_user`（無 username 欄位）。
- `user/lib.php:145-211`：`user_update_user()` 在 `:193` `$DB->update_record` 前**無**外掛／auth／事件 hook（探針 B1：靜態掃描 PASS）；密碼僅在 `$updatepassword=true` 才委派 auth（`:195-205`）。
- `lib/moodlelib.php:4870-4915`：`update_internal_user_password()` 只做 DB＋`user_password_updated` 事件＋可選 WS token 清除；**無任何網路呼叫**。
- `auth/manual/auth.php:100-107`：本機寫入並設偏好 `auth_manual_passwordupdatetime`（用來判別「是否走了 auth」）。
- `lib/authlib.php:198-201`、`216-218`、`243-246`、`258-261`：預設 `is_internal()=true`、`prevent_local_passwords()=!is_internal()`、`user_update_password()` 預設 `true`、`user_update()` 預設 `true`。
- `auth/nologin/auth.php:77-80`：`is_internal()=true`；`auth/ldap/auth.php:1636-1638`：`false`。
- `admin/tool/uploaduser/classes/process.php:256-261`：**必須**「覆寫」（`uuupdatetype` 1 或 2）＋「更新現有使用者密碼」才會寫密碼。
- `lib/classes/event/manager.php:154-162`：observer 的 `\Exception` 被吞掉並 `debugging()`；**`\Error`／TypeError 不會被接住**；預設 `internal=true`（同步、在交易內，`:129-147`、`:274-278`）。

---

## 3. admin/tool/uploaduser（U5）— 已實測，不再 BLOCKED

結論：**CSV 密碼路徑不經 `auth->user_update_password()`**，內建 auth 時直接把 bcrypt 雜湊寫進 `mdl_user.password`。

| 探針 | 情境 | 結果 |
|------|------|------|
| C1 | manual 帳號，CSV 覆寫＋更新密碼 | 雜湊已改；`auth_manual_passwordupdatetime` **未設**（auth 未被呼叫）；`user_password_updated` **0**；`user_updated` 1 → **BYPASS** |
| C2 | `ldap`（`is_internal()=false`）帳號同一 CSV | 密碼被改寫為 `not cached`（`process.php:809-811`）→ **SAFE** |
| C3 | `nologin`（`is_internal()=true`）帳號 | 本機雜湊被寫入 → **BYPASS**；等同「自訂 auth 若沿用 `authlib` 預設 `is_internal()=true`」 |
| C4 | `ldap` 帳號，CSV 含 `auth=manual` 與密碼 | 同一行把 `auth` 改成 `manual` **並**寫入本機雜湊 → **BYPASS**（重新本機化） |
| C5 | `ldap` 帳號，CSV「覆寫＋預設值」且**無** auth 欄 | `auth` 變 `manual`（表單預設）→ **BYPASS** |
| C6 | CSV 單純更名（`oldusername`） | 更名成功；**`user_updated` 0 筆** → observer 看不到 |
| C7 | 更名＋同行改 city | `user_updated` 1 筆 |

對整合講師的影響（`user.auth` 在 AICC 為 `auth_tm_instructor` 的帳號）：

| 條件 | 結果 |
|------|------|
| `auth_tm_instructor::is_internal()===false` | 僅 CSV 密碼欄 → `not cached`（C2）：**不會**產生 AICC 本機有效密 |
| 該外掛未覆寫 `is_internal()`（預設 true） | CSV 直接寫本機雜湊（C3）：**違反 D3「AICC 無本機備援」** |
| CSV 帶 `auth` 欄或覆寫＋預設（C4／C5） | 可把整合講師改回內建 auth＋本機密 → **需事後偵測並還原**（`user_updated` 會觸發，可用 observer） |

TM 端（母站，權威）：CSV 對 manual／email 講師直寫雜湊＝**母站本機權威寫入**，語意仍正確（AICC 以委派驗證，不同步雜湊），**不屬違規**；但手冊須禁止對整合講師用 CSV 密碼／更名／改 auth。

---

## 4. Username「寫入後還原」（現行最小方案）與殘留

1. idlink 存 `username_at_link`。  
2. `user_updated` observer：整合講師 username ≠ `username_at_link` → 以 `$DB->set_field` 還原（**勿**再走 `user_update_user(…,true)`，避免遞迴事件）→ 事件／通知。  
3. **另加排程對帳**（觀察 C6）：CSV 更名單獨成行**無事件**，僅靠 observer 會漏；須定時比對 idlink 與 `user.username`。  
4. 手冊禁止 CSV 更名（CLI／UI 預設 `uuallowrenames`＝否，需 Admin 主動勾選）。  
5. **不**用延後佇列同步 Username（D1）。

### 殘留限制（相對規格「禁止變更」）

| 殘留 | 說明 |
|------|------|
| 非寫入前禁止 | editadvanced（E1）、WS、CSV 皆**先寫入**；E1 實測：manual 帳號改名後即落庫，事件 1 筆 |
| **CSV 單純更名無事件（C6）** | observer 完全看不到；僅排程對帳可補，窗口＝排程間隔 |
| 競態 | 還原前其他程序可能讀到新 username（WS 還在交易內時 observer 同步執行，但 commit 前外部不可見） |
| 非內建 auth 的 UI 鎖 | `editadvanced_form.php:76-82,105-107` 對 `is_internal()=false` 用 `disabledIf`（**瀏覽器端**）；E2（oauth2，偽造 POST）**仍被存檔** → 不可當伺服器端鎖 |
| auth 欄位鎖 `field_lock_*` | **無法鎖 username**：`lib/classes/user.php:64-83` 的 `AUTHSYNCFIELDS` 不含 username；`lib/moodlelib.php:4126` 明確略過 username；`user/edit_form.php:174` 只作用於自編表單 |
| 外部 auth | LDAP／SAML 目錄側更名不經 Moodle 表單時，還原策略可能無效 |

→ **不可**宣稱 Username 控制已完全符合 D14／§3.2。完整符合需 Core／`customscripts`／兩站 auth 等**另案授權**。

---

## 5. 是否需母站裝 auth？

| 目的 | 需要？ |
|------|--------|
| 密碼權威 | **否**（已在母站；但 API 須依 `user.auth` 委派） |
| 擋 AICC 本機登入 | **否**（AICC `auth_tm_instructor`，且須 `is_internal()=false`，§3） |
| 真正 lock Username | **有助**（見 §6 的 `user_update()` 閘門）；非 D2 預設；還原≠lock |

---

## 6. 不改 Core 的最小替代方案（由弱到強；**皆非「寫入前全面禁止」**）

| # | 方案 | 站 | 覆蓋 | 不覆蓋／殘留 | 證據 |
|---|------|----|------|--------------|------|
| A1 | `auth_tm_instructor`：`is_internal()=false`、`prevent_local_passwords()=true`、`can_change_password()=false` | AICC | CSV 密碼欄 → `not cached`；editadvanced 密碼欄隱藏；username `disabledIf`（UI） | CSV `auth` 欄（C4）、覆寫＋預設（C5）、偽造 POST（E2） | C2／E2 |
| A2 | `auth_tm_instructor::user_update($old,$new)`：偵測 username 變更即 `return false` → 頁面報錯**且尚未寫入** | AICC（僅整合講師） | `user/editadvanced.php:214`、`user/edit.php:224`、`user/emailupdate.php:79` | **只呼叫「表單送出的 auth」外掛**（`editadvanced.php:179`）：同送出改選其他 auth 即可略過；CSV／WS 不經此 hook；機制以 ldap 在 E2b 實證（未設定 LDAP → `user_update` 否決，username 未改） | E2b（靜態＋ldap 否決） |
| A3 | `user_updated` observer：還原 username；偵測整合講師 `auth` 被改離 `auth_tm_instructor` → 還原 auth ＋ `password=not cached` | 兩站 | editadvanced（E5）、WS（`externallib.php:651`）、CSV 含其他欄位（C7） | **CSV 單純更名（C6）無事件**；事後 | E5／C7 |
| A4 | 排程對帳（每 N 分鐘）：idlink.`username_at_link` vs `user.username`；`auth`／`password` 狀態 | 兩站 | 補 C6 | 窗口＝排程間隔；仍屬事後 | C6 |
| A5 | 程序：限縮 `moodle/user:update`、`tool/uploaduser:uploadusers`；手冊禁整合講師 CSV | 兩站 | 降低機率 | 站管理員（`is_siteadmin`）不受 capability 限制 | — |
| ✗ | auth 欄位鎖（`field_lock_username`） | — | **不可行**（§4） | — | `AUTHSYNCFIELDS` |

> 無 `Core` 改動即可達到的上限＝**A1＋A2＋A3＋A4**：editadvanced 路徑部分「寫入前」否決，其餘事後還原。**仍非規格字面的「禁止變更」**。

---

## 7. TM 改密：AICC（peer）掛站時（D3／§5「AICC 掛 → 密碼仍嚴格」）

### 7.1 核心證據（U1c）

| 項 | 結果 |
|----|------|
| 自改／忘記／Admin 表單改密的寫入函式 | `auth->user_update_password()` → `update_internal_user_password()`（§2）；**核心路徑內 0 筆網路符號**（探針 A4 PASS） |
| 執行期「peer 掛」模擬 | 死代理（`127.0.0.1:9`）＋ `http/https` 串流包裝器計數：manual／email 各 1 次改密 → **成功**、新雜湊可驗、舊密失效、`user_password_updated`＝1、**對外嘗試＝0**（A1-manual／A1-email PASS） |
| QA 內對 `user_password_updated` 的 observer | **無**（A5）；`user_updated` 僅 `local_tm_certification`（AICC 現行）與 core_badges |
| ldap 講師（TM：6 位） | 寫入目錄：`auth/ldap/auth.php:1332`；是否可改取決於 `can_change_password()`（`:1646-1648`，需 `stdchangepassword` 或 `changepasswordurl`）；**QA 無 LDAP，執行期未測** |

### 7.2 母站（TM）控制規則（供 P2 實作與驗收）

| # | 規則 | 說明／檢核 |
|---|------|-----------|
| R1 | 母站改密**不得**同步呼叫 AICC | 不得在 `user_password_updated`／`user_updated` observer 做 HTTP／SOAP／XMLRPC；observer 預設**同步且在交易內**（`manager.php:129-147`） |
| R2 | **不得**把明文或雜湊排入待同步佇列 | D1／D3；密碼不適用補同步 |
| R3 | **不得**以 AICC 健康狀態門檻改密 | 不得有 `if (!aicc_healthy) throw`；改密頁面不依賴 AICC 設定 |
| R4 | observer 若必須存在（僅本機動作，如記 `pw_epoch`、撤銷母站側 ticket）→ **必須** `catch (\Throwable)`＋`error_log` | 核心只接 `\Exception`（`manager.php:156`）；PHP 7.2 的 `\Error` 會穿透、讓改密頁面報錯（密碼已寫入但使用者看到錯誤） |
| R5 | TM 不安裝 `auth_tm_instructor`（D2 預設）；TM 端無需新 hook | 母站是權威，AICC 以 `user.auth` 委派驗密 |
| R6 | 一般改密不強制跨站踢 Session | 規格已允許；母站可選本機 `passwordchangelogout` |
| R7 | 多 auth：不得假設講師密碼都在 Moodle DB | 正式盤點 ldap／manual／email 並存（TECH_VERIFICATION I5） |

TM 本機**今日不需**新增任何 hook；日後若加 observer 須遵 R1～R4。

### 7.3 Round-2 狀態（2026-12-16）

| 落差 | 說明 |
|------|------|
| R1～R4 產品碼 | **已實作**（TM `password_control`＋pending allowlist）。執行期：AICC 掛站時 TM 改密成功、佇列無密碼。 |
| ldap 講師 | 執行期仍未測（QA 無 LDAP）；範圍見 `LDAP_SAML2_SCOPE.md`。 |
| AICC 改密入口 | TM 掛站 fail-closed：**執行期 PASS**（Round-2 項目 4）。 |

---

## 8. 合規落差摘要（對 Owner）

| 規格要求 | 目前 P1 結論 |
|----------|--------------|
| D3 母站唯一有效密；AICC 無本機備援 | Round-2：`is_internal()=false`＋auth 還原＋integrity；CSV 密碼不產 AICC 本機有效密。**產品層已對齊**；LDAP 執行期待 P7。 |
| AICC 掛時密碼仍嚴格 | R1～R4 **已產品化＋執行期 PASS**。 |
| Username 禁止變更（含 Admin） | 仍 **FAIL 相對字面規格**（事後還原；CSV 只更名靠 ≤1 分鐘對帳）。 |
| D14 密碼／Username 不放寬 | 密碼路徑已收斂；Username 殘留視窗見 C1。 |

---

## 9. 探針重現

```text
D:\aicc-moodle-qa\runtime\php72\php.exe tools\p1_password_username_probe.php --moodle=D:\aicc-moodle-qa\moodle
D:\aicc-moodle-qa\runtime\php72\php.exe tools\p1_editadvanced_http_probe.php --moodle=D:\aicc-moodle-qa\moodle --creds=D:\aicc-moodle-qa\qa_credentials.json
```

兩支腳本：**僅限隔離 QA**（`wwwroot`＝127.0.0.1／localhost 且 `dbname` 以 `moodle0` 開頭，否則拒絕執行）；建立拋棄式帳號並於結尾刪除；不改產品外掛。
