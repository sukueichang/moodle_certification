# P0-D2 — Authentication Plugin 必要性專項驗證

| 項目 | 內容 |
|------|------|
| 目的 | 在 Owner 不希望無必要新增外掛的前提下，驗證能否**僅**以 `local_tm_certification`＋既有 Moodle 機制，在不降安全的條件下達成「母站為唯一有效密碼來源」 |
| 方法 | 本機外掛程式＋Moodle **3.10_STABLE** 核心原始碼（GitHub `MOODLE_310_STABLE`）對照；**未**改產品碼、**未**連 VM／正式站 |
| 基準 | AICC `0.26.9-AICC`；核心行為以 3.10.4 對應之 3.10 穩定線為準 |
| 結論摘要 | **`alternateloginurl`  alone 不足**；「廢止本機可用 hash 但仍 `auth=manual`」**不足**；**可不新增外掛**，但須採用內建 `auth_nologin`（或等效）＋改寫自製登入（遠端驗密後 `complete_user_login`），並處理 Admin 改回 `manual` 等殘留。**薄型 auth plugin 仍是語意最乾淨、維護成本較低的方案**，但**非唯一**安全解 |

---

## 1. 現有架構下，還能否走本機帳密驗證？

### 1.1 `alternateloginurl` 實際擋到什麼

AICC 啟用自製登入時：`login_page_manager::enable()` 將 `$CFG->alternateloginurl` 設為 `/local/tm_certification/login.php`（`classes/login_page_manager.php`）。

Moodle 3.10 `login/index.php` 的執行順序（官方 `MOODLE_310_STABLE`）為：

1. 處理 auth `loginpage_hook`
2. 若有 POST（`$frm->username`）→ 呼叫 **`authenticate_user_login()`** → 成功則 **`complete_user_login()`** 並 redirect
3. **之後**才檢查 `if (!empty($CFG->alternateloginurl)) { redirect(...); }`

因此：

| 請求 | 有 `alternateloginurl` 時 |
|------|---------------------------|
| GET `/login/index.php` | 會被導向自製登入（UI 被取代） |
| **POST `/login/index.php`（含有效 `logintoken`）** | **仍會先完成本機驗證並登入**，成功路徑不會走到 alternate redirect |

`logintoken` 可來自同一瀏覽器先前開啟的自製登入頁（`login.php` 已呼叫 `get_login_token()`）。故「只開自製 UI」**不能**等同「關閉本機驗證入口」。

### 1.2 其他仍呼叫 `authenticate_user_login` 的入口

| 入口 | 證據 | 與自製登入關係 |
|------|------|----------------|
| AICC `login.php` 本身 | `authenticate_user_login(...)`（約 102 行） | **目前就是本機 auth 鏈**；未改前講師仍用 AICC `user.password` |
| `/login/index.php` POST | 見上 | 可繞過 UI 導向 |
| `/login/token.php`（Web service／App 取 token） | 3.10 核心：`authenticate_user_login($username, $password, ...)` | **完全不受** `alternateloginurl` 影響；若站上 `enablewebservices` 開啟則為實害面 |
| 緊急復原／關閉自製登入 | `emergency_restore_login.php`、`login_page_manager::disable()` | 還原後原生登入頁全面恢復本機驗證 |
| Theme／他頁自製表單若 POST 到 index 或呼叫同一 API | Phase9 殘留風險已記載 | 取決於正式站是否另有登入表單 |

**答覆 Q1：** 可以。至少包含：(a) 自製登入頁現況；(b) 對 `/login/index.php` 的直接 POST；(c) Web service token 登入（若啟用）；(d) 關閉／緊急復原自製登入之後。

---

## 2. 若徹底廢止整合講師的本機有效密碼，舊密風險？

### 2.1 廢止方式與效果

| 作法 | `auth_manual::user_login`／`validate_internal_user_password` | 舊密能否再登入 |
|------|--------------------------------------------------------------|----------------|
| 將 `user.password` 設為未知隨機 hash | 舊密失敗 | 舊密：**否** |
| 設為 `AUTH_PASSWORD_NOT_CACHED`（`'not cached'`） | 核心明確 `return false`（`moodlelib.php` `validate_internal_user_password`） | 任何本機密：**否** |
| 改 `user.auth = 'nologin'` | `authenticate_user_login` 對 `nologin` **直接拒絕**（視為不可登入） | 經 `authenticate_*`：**否** |

### 2.2 仍存在的風險（重點）

廢止「當下」有效本機密**之後**，若之後又寫回可用 hash，且 `auth` 仍為 `manual`（或可走 `authenticate_user_login`），則：

- `/login/index.php` POST 再次可用  
- `/login/token.php` 再次可用  
- 若自製 `login.php` 仍呼叫 `authenticate_user_login`，自製頁也會用**新的本機密**，而非母站  

因此：**「廢止一次」≠「永久無本機備援」**；必須堵住**重建**路徑，或讓重建後仍無法經 `authenticate_user_login` 成功。

**答覆 Q2：** 僅廢止當下 hash／設 `not cached` 時，**舊密**本身不能再過本機驗證；但若未處理重建與 `/login/index.php`／token 入口，**之後仍可能出現「有效本機密」風險**（不一定是「舊」密，而是新的本機備援密，同樣違反規格）。

---

## 3. 哪些路徑可能重新建立有效本機講師密碼？

| 路徑 | 行為（Moodle 3.10） | 對 `auth=manual` | 對 `auth=nologin` |
|------|---------------------|------------------|-------------------|
| AICC `account_settings::change_own_password` | `$userauth->user_update_password` → `update_internal_user_password` | **會**寫入新 hash | `can_change_password()` 為 false → 本頁鎖定；若仍強呼叫，`user_update_password` 回 false |
| AICC／原生忘記密碼 → token → `core_login_process_password_set` | 呼叫 `$userauth->user_update_password` 後甚至 `complete_user_login` | **會**建立本機有效密並登入 | `auth === 'nologin'` 時在 set 流程**直接 `print_error`**；`can_reset_password()` 為 false → 請求階段改寄「無法重設」類資訊信 |
| Admin 編輯使用者設新密碼 | 通常經該使用者 auth 的 `user_update_password` | **會** | `user_update_password` 回 false；但 Admin **可改 auth 回 `manual` 再設密** → 破口 |
| `enrolment_manager::apply_default_password` | `update_internal_user_password`（僅 manual／email） | 講師不應走此路徑；誤觸則**會** | 視 auth；manual 才寫 |
| 遷移匯入新建 | 可寫入套件內 hash | 歷史路徑 | — |
| `update_internal_user_password` 本身 | 若 `prevent_local_passwords()` 為 false → 寫真實 hash；為 true → 強制 `not cached` | manual 為 false | nologin 的 `prevent_local_passwords` 仍為 **false**（註解：避免弄丟密碼），但登入仍被 nologin 擋 |

**答覆 Q3：** 會。在維持 `auth=manual` 時，忘記密碼完成、Admin 重設、自製改密、名冊預設密等皆可重建有效本機密。`alternateloginurl` **無任一者**會阻止這些寫入。

---

## 4. 能否僅靠 `local_tm_certification` 完整解決？（不降安全）

### 4.1 無法只靠「改 login.php＋廢 hash」的原因

1. 無法阻止 `/login/index.php` 在 redirect 前執行 `authenticate_user_login`（除非改 Core／`customscripts` 覆蓋，**超出**本外掛且近乎改核心）。  
2. 無法攔截 `/login/token.php`。  
3. `user_password_updated` 事件**不含明文密碼**，事後無法把「剛設的本機密」同步到母站再刪本地——只會造成母站／AICC 分裂或必須再廢本地而使用者以為已成功。  
4. local 外掛**沒有** `loginpage_hook`／`pre_loginpage_hook`（僅 auth 外掛有）。

### 4.2 可行的「不新增外掛」安全方案（需接受語意取捨）

使用 Moodle **內建** `auth_nologin`（不是新外掛），由 `local_tm_certification` 在連結講師時設定：

| 控制點 | 作法 |
|--------|------|
| 擋所有 `authenticate_user_login` 入口 | `user.auth = 'nologin'`（核心對 nologin 直接失敗） |
| 自製登入／快速登入 | **不要**呼叫 `authenticate_user_login`；母站驗密成功後 `complete_user_login($user)`（SSO 常見合法模式） |
| 學生／LDAP Admin | 維持原 `auth`，不納入 |
| 改密／忘記密碼 | 外掛自製流程只更新**母站**；AICC 不寫可用本機密 |
| Admin 誤把 auth 改回 `manual` | `user_updated` observer **強制恢復**整合講師的 `nologin`（事後補償；短暫窗口需接受或再加鎖） |
| 功能關閉 | 定義清楚：恢復何種 `auth`、本機是否維持 `not cached`、是否強制走母站重設（Owner 決策） |

此方案：**不新增** `auth_*` 套件，安全性可達到「本機驗證入口無法用密碼登入講師」，且不依賴「假裝 alternate URL 已封死」。

**代價／風險（非降安全，而是營運／語意）：**

- Admin 畫面會看到講師為 `nologin`（核心文案視之為停用類帳號）  
- 不得讓講師走原生重設信流程（須完整自製＋母站）  
- 依賴 observer 對抗 Admin 改 auth；屬寫入後補償  
- 關閉整合時的帳號 auth／密碼狀態機要設計清楚  

### 4.3 薄型 Authentication Plugin 仍優於 nologin 之處

| 能力 | `auth_nologin`＋local | 自訂 `auth_tm_*` |
|------|----------------------|------------------|
| `user_login` 直接打母站 | 否（改在 login.php） | 是（所有 `authenticate_*` 入口一致） |
| `user_update_password` 寫母站且 `prevent_local_passwords` | 否（nologin 直接禁止改密） | 是（改密 API 語意正確） |
| `can_reset_password` 導向自訂流程 | 否 | 可 |
| Admin 不誤判為「停用帳」 | 差 | 好 |
| 額外套件安裝 | 無 | 有 |

**答覆 Q4：**  
- **可以**在不新增外掛、不降安全的前提下解決「本機驗證入口／舊密／重建後仍能 authenticate」——條件是採 **`nologin`＋自製登入遠端驗密＋改密只打母站＋防 Admin 改 auth`**。  
- **不能**在維持講師 `auth=manual` 且繼續依賴 `authenticate_user_login` 的前提下，只靠 `alternateloginurl` 與廢 hash 完整達標。

---

## 5. 若仍要新增 Authentication Plugin：證據與測試案例

### 5.1 何時「確實需要」新 plugin

當 Owner 要求同時滿足：

1. 講師在 Admin UI 仍顯示為可管理的正常 auth 類型（非 nologin／停用語意）  
2. 任何呼叫 `authenticate_user_login` 的入口（含 index POST、token.php）都自動走母站驗密  
3. 原生／Admin 改密路徑透過 `user_update_password` **同一處**更新母站並保持 `prevent_local_passwords() === true`  

則 **nologin 方案無法優雅滿足 1＋3**，應新增薄型 auth plugin。

### 5.2 程式證據（無法僅靠 alternate＋manual）

1. **POST 先於 alternate redirect** — `moodle/login/index.php`（3.10）成功登入分支在 alternate 檢查之前。  
2. **自製登入仍走本機** — `local_tm_certification/login.php` → `authenticate_user_login`。  
3. **token 入口** — `login/token.php` → `authenticate_user_login`，無視 alternate。  
4. **manual 會快取密碼** — `auth_manual::prevent_local_passwords()` 回 false；`update_internal_user_password` 寫真實 hash。  
5. **重設寫入明文經 auth** — `core_login_process_password_set` → `user_update_password`；事件無明文可事後同步母站。  
6. **local 無 login hook** — 僅 auth 外掛有 `loginpage_hook`／`user_login`。

### 5.3 建議隔離測試案例（測站；本次未執行）

| ID | 案例 | 期望（安全達標） |
|----|------|------------------|
| T1 | 自製登入啟用時，GET `/login/index.php` | 導向自製頁 |
| T2 | 同 session 取得 logintoken 後 POST `/login/index.php`（講師舊本機密） | **失敗**（nologin 或母站 auth／無本機密） |
| T3 | 自製登入提交母站正確密 | 成功 `complete_user_login` |
| T4 | 自製登入提交僅本機舊密、母站已改密 | 失敗且不回退本機 |
| T5 | `/login/token.php` 用本機密 | 失敗（若 WS 啟用） |
| T6 | 講師走原生忘記密碼 token 設密 | 被拒或完成後仍無法以本機密經 authenticate 登入；母站為準 |
| T7 | Admin 重設 AICC 講師密碼 | 不產生可用本機備援；或寫入被導向母站 |
| T8 | Admin 將 auth 改為 `manual` | 被外掛糾正或仍無法本機登入 |
| T9 | 學生／LDAP Admin 回歸 | 不受影響 |
| T10 | 關閉自製登入／緊急復原 | 講師仍不得靠 AICC 本機備援密登入（若整合開關仍開） |

---

## 6. 對 Owner 的修正建議（更新 D2）

| 方案 | 新增套件 | 安全 | 說明 |
|------|----------|------|------|
| **B0（否決）** | 無 | **不足** | 只靠 `alternateloginurl`＋廢 hash、維持 `manual`＋`authenticate_user_login` |
| **B1（可接受）** | 無 | 達標 | 整合講師改 `auth_nologin`＋自製／SSO 用遠端驗密後 `complete_user_login`＋改密只打母站＋observer 防改 auth |
| **A（建議）** | 薄型 `auth_tm_*` | 達標且語意清 | 所有 authenticate／改密入口一致走母站；Admin 體驗較好 |

**優先序（符合「不新增外掛優先、但不降安全」）：** 先採 **B1** 即可不新增外掛；若 Owner 拒絕講師顯示為 `nologin`，再升至 **A**。

---

## 7. 證據索引

| 來源 | 用途 |
|------|------|
| `local_tm_certification/classes/login_page_manager.php` | alternate 啟停 |
| `local_tm_certification/login.php` | 現況本機 `authenticate_user_login` |
| `local_tm_certification/classes/account_settings.php` | 自製改密 → auth `user_update_password` |
| `docs/aicc/PHASE9_LOGIN_SECURITY.md` | Theme 平行登入殘留 |
| Moodle 3.10 `login/index.php` | POST 先於 alternate redirect |
| 本機 AICC QA `D:\aicc-moodle-qa\moodle`（**3.10.4**）`login/index.php` | 同序：`authenticate_user_login` ~154 → `complete_user_login` ~211 → `alternateloginurl` redirect ~312（與 GitHub 3.10 線一致） |
| Moodle 3.10 `login/token.php` | WS 本機驗證 |
| Moodle 3.10 `lib/moodlelib.php` | `authenticate_user_login`、`validate_internal_user_password`、`update_internal_user_password` |
| Moodle 3.10 `auth/manual/auth.php` | 本機 hash 驗證；`prevent_local_passwords` false |
| Moodle 3.10 `auth/nologin/auth.php` | 禁登入／禁重設／禁改密 |
| Moodle 3.10 `login/lib.php` `core_login_process_password_set` | 重設寫密與 nologin 阻擋 |
