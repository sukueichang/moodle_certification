# P0-Auth-Data-Flow — 登入、密碼與個人資料寫入路徑

| 項目 | 內容 |
|------|------|
| 目標環境 | Moodle **3.10.4**（不得以 Moodle 4+ Hook 推論） |
| 基準 | AICC `0.26.9-AICC`；母站 `0.12.12` |
| 原則 | 每條結論附檔案／函式；區分**寫入前**與**寫入後** |

---

## 1. 總覽

```
[瀏覽器]
   │
   ├─ AICC 自製登入 ──► login.php
   │                      authenticate_user_login()
   │                      complete_user_login()
   │
   ├─ AICC 忘記密碼 ──► forgot_password.php
   │                      core_login_process_password_reset()
   │                      （token 回原生 /login/forgot_password.php）
   │
   ├─ AICC 個人設定 ──► account.php → account_settings
   │                      密碼：auth->user_update_password()
   │                      姓名／Email：目前唯讀（不寫入）
   │                      頭像／語系：本機寫入
   │
   ├─ 母站原生登入 ──► /login/index.php（外掛未接管）
   │                      同核心 auth 鏈（含 LDAP）
   │
   └─ 母站原生個資／密碼 ──► /user/edit*.php、偏好設定等
                              user_update_user()／auth plugin
                              事件 user_updated（寫入後）
```

兩站目前**沒有**站對站密碼或個資同步路徑。

---

## 2. Authentication Plugin 與登入

### 2.1 AICC 一般帳密登入（已驗證）

| 步驟 | 位置 | 說明 |
|------|------|------|
| 入口 | `local_tm_certification/login.php` | 僅當 `login_page_manager::is_enabled()` 寫入 `alternateloginurl` |
| CSRF | `\core\session\manager::get_login_token()` | POST 帶回 `logintoken` |
| 驗證 | `authenticate_user_login($username, $password, false, $autherror, $logintoken)` | **不自寫雜湊驗證**；走核心 auth 鏈 |
| Session | `complete_user_login($user)` | 建立 Moodle session |
| 語系 | 寫入 `$SESSION->lang`／`$USER->lang`／可更新 `user.lang` | 僅目前帳號 |
| 設計文件 | `docs/aicc/PHASE9_LOGIN_POC.md`、`PHASE9_LOGIN_SECURITY.md` | 確認不改 Core／Theme |

**分流現況：** 登入頁**未**依講師／學生／LDAP 分流；一律交給 `authenticate_user_login`（manual／ldap 等由使用者 `user.auth` 與啟用中的 auth 外掛決定）。

### 2.2 LDAP Admin（文件／規格層）

- Owner 規格：Admin 維持公司 LDAP。
- 本倉庫**無**自訂 LDAP 實作；依賴 Moodle `auth_ldap`（或站上已啟用者）。
- **尚未連站驗證**正式站 `auth` 啟用清單與 Admin 帳號的 `user.auth` 值。

### 2.3 母站登入

- Site A 外掛**無**自訂登入頁；使用 Moodle 原生登入。
- 自主註冊／批次建帳屬核心流程；外掛不攔截。

### 2.4 是否已有跨站「講師快速登入」

- **無。** 登入頁僅一般帳密、帳號查詢入口、忘記密碼連結（`login_view.php`）。

---

## 3. 密碼寫入路徑

### 3.1 講師自行改密（AICC）

| 項目 | 內容 |
|------|------|
| UI | `account.php` section=`password` |
| 邏輯 | `account_settings::change_own_password()` |
| 驗證舊密 | `$userauth->user_login($USER->username, $current)` |
| 政策 | `check_password_policy()` |
| 寫入 | `$userauth->user_update_password($USER, $new)` |
| 後續 | `unset_user_preference('auth_forcepasswordchange')` |
| 鎖定 | `can_change_password()` 為假，或存在 `change_password_url()` → 不在本頁改 |

**寫入前可控：** 是（自製頁，可插入跨站 health／遠端更新）。

### 3.2 忘記密碼／重設（AICC）

| 路徑 | 位置 | 行為 |
|------|------|------|
| 請求信 | `forgot_password.php` | `core_login_process_password_reset($username, $email)`；回應永遠泛用文案 |
| 查詢後重設 | `account_query_service::request_password_reset($resettoken)` | session 綁定 opaque token → 同上核心函式 |
| Token 設新密 | 原生 `/login/forgot_password.php?token=` | **刻意不接管** `forgottenpasswordurl`（BUGFIX／ENH：Moodle 3.10 會在處理 token 前整頁轉走） |

重設完成後，密碼寫在**本機** `user.password`（經該使用者 auth plugin）。目前**不會**更新母站。

### 3.3 Admin 改密／重設

- 走 Moodle 原生使用者管理（母站與 AICC Admin）。
- 外掛無獨立「跨站改密」Admin UI。
- 批次名冊可能重設**考生**密碼為 `Tmai`+考生編號（`batch_password_reset_hint`）；與講師整合無關，但回歸時需確認不被誤觸。

### 3.4 母站密碼

- 原生偏好設定／強制改密／Admin 編輯使用者。
- 寫入後可能觸發 `\core\event\user_password_updated`（核心）；**本外掛未註冊該 observer**（AICC `db/events.php` 僅 `user_updated`、`user_deleted`）。

---

## 4. 個人資料寫入路徑

### 4.1 AICC 自製個人設定（關鍵落差）

`account_settings::profile_rows()` 將下列標為 `protected => true`（唯讀展示）：

- fullname（姓名）、username、email、身分證、考生編號、角色、講師等級、機構、部門、城市、國家、電話

可寫入：

- 頭像（`save_own_avatar`／`delete_own_avatar`）→ 本機 `user.picture` + file API
- 語系（`set_own_language`）→ `user.lang`

**與 Owner 規格衝突：** Owner 要求姓、名、Email **雙向即時同步**，且 AICC 保留自製介面可改。現況 AICC 自製頁**不能改**姓名／Email → P1 需在「不開放學員改身分欄」前提下，**僅對已整合講師解鎖**必要欄位。

規格另要求個人照片各站獨立 → 與現況頭像本機寫入**一致**，無需同步。

### 4.2 母站原生個人資料

- `/user/edit.php`、`/user/editadvanced.php` 等 → `user_update_user()`。
- Site A observer：`observer::user_updated` → `user_edit_candidate_field::save_from_request`（考生編號欄），**寫入後**執行。
- AICC 另於同事件呼叫 `national_id_manager::reconcile_after_external_write`。

### 4.3 Email 驗證

- 外掛內**無** Email 變更／確認流程；新建考生時直接 `confirmed = 1`（`enrolment_manager::provision_or_link_user`）。
- 跨站同步 Email 時須接 Moodle 核心確認規則（站台設定）→ **P1 設計點**；本 P0 未在實機驗證 `$CFG->emailchangeconfirmation` 等設定值。

### 4.4 Username 變更

| 入口 | 現況 |
|------|------|
| AICC 自製頁 | Username 唯讀 |
| 考生建立 | `provision_or_link_user` 設 username＝考生編號（僅新建） |
| 釋放考生編號 | `candidate_manager::release_for_userid` 可把數字 username **改名**為 `ex{cid}_u{id}…` |
| 母站原生 Admin 進階編輯 | 核心允許改 username（若權限足夠） |
| 遷移／SOP | 以 username 作自然鍵；改 username 會破壞遷移對照 |

Owner：**現階段禁止整合講師變更 Username** → 需在兩站對已連結講師阻擋（見風險文件：原生頁寫入前擴充點不足）；亦須排除 `release_for_userid` 誤觸已連結講師。

### 4.5 Admin 個別與 CSV 批次

| 路徑 | 說明 |
|------|------|
| 原生 Admin 編輯使用者 | 母站／AICC 皆可能；寫入後才有 event |
| 原生上傳使用者 CSV | 核心批次；**無**外掛寫入前閘道 |
| 外掛批次 | `batch_helper`／`enrolment_manager::provision_or_link_user` → **考生**名冊，非講師個資同步 |
| 名冊預設密碼 | `apply_default_password` **僅** `auth` 為 `manual` 或 `email` 時寫入；LDAP／其他略過 |

---

## 5. 帳號狀態與角色

| 操作 | 核心／外掛路徑 | 事件／回呼 | 時機 |
|------|----------------|------------|------|
| 停用／解除 | **僅原生**寫入 `user.suspended`；外掛無 suspend API（僅讀取阻擋查詢／教材） | 通常隨 `user_updated` | 寫入後 |
| 刪除 | 名冊／場次生命週期可呼叫 `delete_user()`；另有完整刪除流程 | `local_tm_certification_pre_user_delete`（刪前快照）+ `user_deleted` observer | 刪前有 local callback；刪後清理 |
| 授予／移除**系統**角色 | 日常以 **Moodle 原生角色指派**為主 | `\core\event\role_assigned`／`role_unassigned`（核心有；**本外掛未觀察**） | 寫入後 |
| 外掛 `role_assign` | **僅**考生：`enrolment_manager::assign_configured_examinee_role`（add-only） | — | 建帳／核准名冊時 |
| 外掛授／撤**講師 Moodle 角色** | **無**日常 `role_assign`／`role_unassign`；僅設定頁儲存 `roles_instruct` 對照 + `catalog_manager::set_instructor_qualification`（`instlvl`） | — | — |
| 講師邏輯判斷 | `permissions_manager::user_can_instruct()` | 讀設定 role id + capability | 讀時 |

**整合意涵：** 規格「母站授予／移除講師角色 → AICC 同步」必須接在**原生角色事件或登入強檢**，不能假設 AICC 外掛已有講師 role 寫入 API。遷移匯入可 add-only 插入 `role_assignments`，屬離線路徑。

AICC 刪除生命週期：`classes/user_delete_lifecycle.php`（保守、不丟歷史成績／作答）。

---

## 6. Moodle 3.10.4：寫入前 vs 寫入後擴充點

### 6.1 本外掛已註冊（AICC）

```php
// db/events.php
\core\event\user_updated  → observer::user_updated   // 資料已寫入後
\core\event\user_deleted  → observer::user_deleted   // 刪除流程後段
```

Site A `db/events.php` 僅有 `user_updated`。

### 6.2 lib.php 回呼（AICC）

| 回呼 | 用途現況 | 能否阻止原生個資 POST 寫入 |
|------|----------|----------------------------|
| `local_tm_certification_before_http_headers` | UI／外殼相關 | **否**（多半已處理完 POST） |
| `local_tm_certification_after_require_login` | 教材 ACL 等 | **否**（非個資表單閘道） |
| `local_tm_certification_extend_navigation` | 導覽 | 否 |
| `pre_user_delete`（經 lifecycle） | 刪除前快照 | 僅刪除情境 |

### 6.3 明確結論（規格對齊用）

1. Moodle 3.10 **沒有**與 Moodle 4+ 同等的通用 `before_user_updated` Hook 供 local 外掛乾淨攔截所有核心寫入。
2. `\core\event\user_*` 在標準路徑上屬於**寫入後**通知；**不得**描述成「可以阻止原生資料修改」。
3. **可在寫入前控制**的路徑：外掛自製頁（AICC login／account／forgot 請求層）、自訂 **auth plugin** 的 `user_login`／`user_update_password`。
4. **難以在寫入前控制**的路徑：母站原生個人資料頁、兩站 Admin CSV、未改 Core 前提下的任意 `user_update_user()` 呼叫者。

---

## 7. Session 與登出

| 項目 | 現況 |
|------|------|
| 登入建 session | `complete_user_login` |
| 一般登出 | 各站獨立（Moodle 原生）；外掛未做跨站登出 |
| 改密後 session | 沿用核心／auth 行為；規格要求不另做跨站強制登出 |
| 停用／撤角色後 | 需另做存取阻斷（例如 `after_require_login` 檢查關聯＋母站狀態）；**尚未實作跨站** |

---

## 8. 既有可重用「本站」API（非跨站）

| 端點／服務 | 用途 | 與講師整合 |
|------------|------|------------|
| `api/v1/status.php` 等（**僅 AICC**） | 公開帳號查詢 bootstrap | 安全模式可參考；**不得**當成跨站驗密／SSO／個資同步 API |
| `account_query_service`／`password_reset` | 同站 session＋opaque token 觸發原生重設信 | 忘記密碼 UX 可續用；講師實際改密須改打**新建**母站 bridge |
| Site A `check_candidateid.php` | 本機考生編號預檢 | 與跨站無關 |
| Session delete audit（`opid`） | 稽核合併顯示 | **模式**可重用於跨站操作 ID，表結構不同不可直接共用 |

母站與 AICC 現況皆**無**可用的遠端驗密、個資更新、SSO ticket、角色變更推送端點；P1 須在兩線**新建** bridge（見 `P0-Architecture.md`）。

---

## 9. 證據索引（路徑）

| 主題 | 路徑 |
|------|------|
| 自製登入 | `local_tm_certification/login.php` |
| 登入啟用 | `classes/login_page_manager.php` |
| 個人設定 | `account.php`、`classes/account_settings.php` |
| 忘記密碼 | `forgot_password.php`、`classes/account_query_service.php` |
| Events | `db/events.php`、`classes/observer.php` |
| 權限 | `classes/permissions_manager.php` |
| 考生建帳 | `classes/enrolment_manager.php::provision_or_link_user` |
| 遷移使用者寫入 | `classes/migration/importer.php`（約 972–1095 行） |
| 刪除生命週期 | `classes/user_delete_lifecycle.php` |
| Site A 匯出使用者 | `site-a-v0.12.12:classes/migration/exporter.php::collect_users_closure` |
