# LDAP／SAML2 講師帳密驗收範圍（T3／T12／U1d）

| 項目 | 內容 |
|------|------|
| 日期 | 2026-12-16 |
| 性質 | **範圍界定文件**（僅引用既有 Stage-2 統計、`PASSWORD_USERNAME_CONTROL.md`、`TECH_VERIFICATION.md`、`FINAL_APPROVED_SPEC.md`、P4／P6 文件與現行橋接碼）。**無新增盤點**、無 PII（僅引用已公布 uid 170／237／297） |
| 關閉 | `REMAINING_BLOCKERS.md` **T3**（範圍已核准 D16）；`TECH_VERIFICATION.md` T12（saml2 講師 = 0 → 不在本版橋接範圍）。**LDAP 實機驗證仍開啟（待實機驗證）** |
| 不變 | **不得**修改公司 LDAP／SAML 政策；**不得**建立本機備援密碼；**不得**把 LDAP 密碼視為存在 Moodle DB |
| **Owner 決策** | **D16 已核准（2026-12-16）**：manual 50＋email 19＝完整規格；ldap 6＝納入範圍（條件式改密）；**saml2 0＝不在講師橋接支援範圍（本版）**，既有 SAML2 使用者不得受影響。**LDAP 執行期＝待實機驗證**（非 PASS、非 N/A），直到以真實 LDAP 完成登入／SSO／欄位鎖定／密碼政策驗證；此為**正式啟用前必要條件**（見 `GO_LIVE_CHECKLIST.md`）。本文下列「N/A」用語針對 saml2 解讀為「不在本版支援範圍」，**不**適用於 LDAP 執行期。D16 補充：LDAP 不能改密時 UI 須以清楚自然語言說明；姓名／Email 須遵守 LDAP 欄位鎖定；不得修改 LDAP 伺服器／政策；不得將 LDAP 轉 manual 或建本機備援密碼。 |
| 產品狀態 | 本文只界定「驗收範圍」。P6 三包仍 **NOT READY FOR PRODUCTION DEPLOY**（`P6_DELIVERY.md` §6） |

證據等級：**統計**＝Stage-2 正式站；**碼證**＝讀程式（TM bridge／auth_tm_instructor／核心引用）；**未實測**＝需真實 LDAP（QA 無 LDAP，`TECH_VERIFICATION` U1d／T10 BLOCKED）。

---

## 1. Owner 問題 1：75 位 TM 系統講師的 auth 分布

口徑：系統層 `roles_instruct=24,2`（`STAGE2_RECONCILE_ROUND1.md` §1）。

| auth | TM 系統講師（75） | 占比 | AICC 系統講師（78） | 占比 |
|------|------------------|------|---------------------|------|
| manual | **50** | 66.7% | 51 | 65.4% |
| email | **19** | 25.3% | 19 | 24.4% |
| ldap | **6** | 8.0% | 8 | 10.3% |
| saml2 | **0** | 0% | 0 | 0% |
| **合計** | **75** | 100% | **78** | 100% |

交叉核對（Stage-2）：

- 75 組配對中 **auth 差異＝0**（兩站同一講師 auth 一致）。
- AICC 多出的 3 人（Round-2）：uid **170＝ldap**、**237＝manual**、**297＝ldap**；皆為母站同帳號、**母站無系統講師角色**（角色不對稱）。
  - 78 − 75 = 3；ldap 8 = 6 + 2（170、297）；manual 51 = 50 + 1（237）；email 19 = 19。

> 全站背景（非講師口徑，僅供對照）：TM saml2 帳號 189、AICC 無 saml2 帳號；兩站 `auth_enabled=email,ldap`（`PRODUCTION_INVENTORY_RESULTS.md`）。**講師族群 saml2＝0**，故 saml2 不進本期驗收。

## 2. Owner 問題 2：LDAP／SAML2 講師各幾位

| 類別 | TM 系統講師 | AICC 系統講師 | 說明 |
|------|-------------|---------------|------|
| **LDAP** | **6** | 8 | 6 位兩站皆為系統講師；另 2 位（170、297）僅 AICC 授系統講師，母站不具系統講師角色 |
| **SAML2** | **0** | **0** | **N/A**，無講師使用 SAML2 |

→ 以母站授權來源（規格 §5：母站講師角色為授權來源）計，**可進入整合的 LDAP 講師＝6 位**；170／297 在 Owner 決定前**不納入**（見 §7）。

---

## 3. Owner 問題 3：能否用一般 AICC 帳號／密碼登入？

### 3.1 manual／email（69 位）

可以。AICC `auth_tm_instructor::user_login()` → TM `password/verify` → `get_auth_plugin($user->auth)->user_login()`；密碼不存 AICC（`not cached`）。已於 P4／P6（A4、A5）以 manual 實測。

### 3.2 LDAP（6 位；170／297 另計）

**有條件可以**：

| 條件 | 依據 |
|------|------|
| Moodle DB **不**保存 LDAP 密碼；AICC 也不保存 | `PASSWORD_USERNAME_CONTROL.md` §7.1；`auth_tm_instructor`：`is_internal()=false`、`prevent_local_passwords()=true` |
| AICC **不驗密**，只委派 TM；TM 以講師自身 `user.auth`（`ldap`）呼叫 LDAP 外掛向目錄驗證 | `password_service::verify()`：`get_auth_plugin($user->auth)->user_login()`；`ldap` **不在** `entitlement::PASSWORDLESS_AUTH`（該清單僅 saml2／shibboleth／cas／oauth2／mnet／lti／nologin／none／webservice） |
| TM 端 `ldap` 外掛須為**已啟用** auth | `is_enabled_auth()` 檢查；正式站兩站 `auth_enabled=email,ldap`（盤點） |
| TM 能連到目錄 | 目錄不可達 → TM 回 **`uncertain`**（不誤報「密碼錯誤」），AICC fail-closed、不回退本機（碼證） |
| 講師須具 TM 系統講師角色（entitled） | `entitlement::is_entitled()`；170／297 目前 `entitled=false` |

結論：LDAP 講師「**能否以帳密登入 AICC**」＝**能，若且唯若** TM 的 LDAP 外掛能對同一目錄驗證通過。AICC 本身沒有、也不需要任何 LDAP 設定。

附帶效果（Owner 需知）：首次連結成功後，AICC 帳號的 `auth` 會被改為 `tm_instructor`（`link_manager.php`：`changes['auth'] = config::AUTH_NAME`）。原先 AICC 端 8 位 LDAP 講師若直接走 AICC 自己的 LDAP 驗證，連結後改為**經 TM 驗證**；此時驗證通過與否以 **TM 的 LDAP 設定／目錄**為準。
附帶效果 2：每次登入失敗會經 TM `login_attempt_failed()`（TM 的帳號鎖定計數）並對目錄發出一次驗證；**不改**公司目錄鎖定策略。

**證據等級：碼證；LDAP 執行期未實測**（T10／U1d BLOCKED；`P6_DELIVERY` A15 未承諾）。

### 3.3 SAML2

**N/A（0 位）**。程式防禦性保留：`saml2` 在 `PASSWORDLESS_AUTH` → `auth_unsupported_password`（HTTP 422），不嘗試本機驗密。

---

## 4. Owner 問題 4：能否用快速登入（SSO Ticket）？

**能，與 auth 類型無關**（manual／email／ldap；saml2 若日後出現亦可）。

- `sso::issue()` 只要求：**TM 有效 Session**（`require_login`）＋ **`entitlement::is_entitled()`**（系統層講師角色、帳號啟用且已確認）。**不檢查 `user.auth`**。
- 因此 LDAP 講師只要已在 TM 以 LDAP 登入（或任何方式登入），即可取 60 秒一次性 Ticket 進 AICC；**不需 AICC 驗證密碼，也不依賴 `password/verify`**。
- 證據：manual 帳號 SSO 已實測（P6 A8）；LDAP＝**碼證**（路徑未分 auth）。
- 前提不變：TM 掛站→新登入／快速登入暫停（規格 §5）；`return` 僅限 peer origin、https。

---

## 5. Owner 問題 5：兩站改密＋忘記密碼，LDAP 能否運作？

**不保證，取決於 TM 端 LDAP 外掛設定與目錄政策；整合只「如實委派或明確拒絕」，不改政策、不寫本機 hash。**

### 5.1 改密（AICC → TM，`password/update`）

`password_service::update()` 流程（碼證）：

1. entitlement＋`auth_supports_password`＋`is_enabled_auth`。
2. `$auth->can_change_password()`：LDAP 外掛核心條件＝設有 `stdchangepassword`（允許在 Moodle 改）**或** `changepasswordurl`（`PASSWORD_USERNAME_CONTROL.md` §7.1：`auth/ldap/auth.php:1646-1648`）。**若為否 → 回 `auth_unsupported_password`（`cannot_change_ldap`）**，不嘗試任何寫入。
3. 通過後先過 Moodle 密碼政策（`check_password_policy`），再 `user_update_password()`，LDAP 外掛寫目錄（`auth/ldap/auth.php:1332`）。目錄自身的密碼規則（長度／歷史／權限）仍由目錄決定。
4. 目錄回錯誤／拋例外 → `validation`（拒絕）或 `uncertain`；**不排隊、不補同步、不回退本機**。

| 情境 | 預期行為 |
|------|----------|
| `stdchangepassword` 開啟、目錄允許 | AICC／TM 改密成功（目錄為權威） |
| 僅設 `changepasswordurl`／皆未設（`can_change_password()` 假） | TM 拒絕（`auth_unsupported_password`）；使用者須走公司既有 LDAP 改密途徑 |
| 目錄拒絕（政策）或不可達 | 失敗，訊息不洩漏細節，不改任何本機狀態 |

TM 原生改密（`login/change_password.php`）本來就走 `auth->user_update_password()`，**與 AICC 無耦合**（U1c 核心實測 PASS，manual／email）；LDAP 版**未實測**（U1d）。

### 5.2 忘記密碼

- AICC 忘記密碼流程（規格 §4）最後一步同樣呼叫 TM `password/update`，因此**結果同 §5.1**：LDAP 講師僅在 TM `can_change_password()` 為真且目錄接受時才完成。
- **已知 UX 缺口（記錄，不在本文件修碼）：**
  - `auth_tm_instructor::can_change_password()`／`can_reset_password()` 只看橋接是否啟用，**不看講師在 TM 的 auth**；LDAP 講師可能走完 AICC 寄信／token 流程，最後才被 TM 拒絕。
  - `err_auth_unsupported_password` 現行文案寫的是「無密碼登入（例如 SAML）→請用講師登入」；對「LDAP 但不可改密」**不貼切**。建議 P7 前補**專用文案**（導向公司目錄改密途徑／或「請聯絡管理員」），並讓 AICC 對 `password_supported=false`／`cannot_change` 的講師**提早**提示而非寄信。
  - 同理 `auth_tm_instructor/README.md` Known gaps 與 `entitlement.php` 註解對「LDAP／SAML2 皆回 `auth_unsupported_password`」的敘述，**對 LDAP 不精確**（LDAP 不在 `PASSWORDLESS_AUTH`，走真實驗密）。

### 5.3 硬性邊界

- **不得**為了讓 LDAP 講師能改密而修改 LDAP 外掛設定、目錄政策、`changepasswordurl`、`stdchangepassword`，或 SAML 設定。
- **不得**對 LDAP 講師寫入或快取 Moodle 雜湊（D3；`PASSWORD_USERNAME_CONTROL.md` §3 U5b）。
- Admin CSV 密碼：`ldap` 帳號寫 `not cached`（C2 SAFE）；CSV 改 `auth` 欄仍須手冊禁止＋偵測（U5c）。

---

## 6. Owner 問題 6：整合範圍是否分層？—— **是**

### 6.1 範圍矩陣

| 講師族群 | 人數（TM 系統講師） | 帳密登入 AICC | 講師快速登入（SSO） | AICC 改密 | 忘記密碼 | 驗收分類 |
|----------|---------------------|---------------|---------------------|-----------|----------|----------|
| manual | 50 | ✅ 全功能 | ✅ | ✅ | ✅ | **完整橋接（P7 必驗）** |
| email | 19 | ✅ 全功能 | ✅ | ✅ | ✅ | **完整橋接（P7 必驗）** |
| ldap | 6 | ✅ **有條件**（TM LDAP 外掛可驗目錄） | ✅ | ⚠️ **有條件**（`can_change_password()`＋目錄政策）；否則**明確拒絕／導向目錄改密** | ⚠️ 同左 | **納入登入＋SSO**；改密／忘記密碼＝**條件式（可拒絕即合格）** |
| saml2 | **0** | N/A | N/A（路徑通用） | N/A | N/A | **N/A，不驗收**；保留 fail-closed |
| 角色不對稱（170 ldap／237 manual／297 ldap） | 母站無系統講師角色 | ⛔ 不放行（`not_entitled`／`pending_admin`） | ⛔ | ⛔ | ⛔ | **Owner 決策前不納入**（§7） |

### 6.2 建議範圍措辭（READY）

> **範圍已界定（SCOPE READY，供 P7 驗收使用）**
> 1. **manual（50）＋email（19）＝完整橋接**：帳密登入、講師快速登入、兩站改密、忘記密碼，皆列入 P7 必驗。
> 2. **LDAP（6）＝納入登入與快速登入**：帳密由 AICC 委派 TM，TM 以其 LDAP 外掛向**公司目錄**驗證；Moodle 不持有密碼、不建本機備援。**改密／忘記密碼採「條件式」**：僅在 TM LDAP 外掛 `can_change_password()` 為真且目錄允許時成功；否則必須 **fail-closed 並給出明確指引（公司目錄改密途徑）**，不得視為缺陷、不得變更 LDAP 政策。LDAP 執行期驗收須在 P7 以**真實 LDAP 測試帳號**於 Owner 正式／預備環境完成；在此之前不承諾 LDAP 實測通過。
> 3. **SAML2＝N/A**（兩站講師族群 0 位）；程式保留 `auth_unsupported_password`＋SSO Ticket 為防禦路徑，無驗收案例。日後若出現 SAML2 講師，須重新界定範圍。
> 4. **不對稱 3 人（170／237／297）不在本期範圍**，待 Owner 決定「母站授系統講師角色」或「排除」。

### 6.3 P7 對應驗收案例（拆分 `P6_DELIVERY` A15）

| ID | 案例 | 通過條件 |
|----|------|----------|
| A15a | LDAP 講師以 AICC 帳密登入 | 成功（TM 驗目錄）；AICC `password`＝`not cached`；錯誤密碼失敗且無本機 fallback |
| A15b | 目錄／LDAP 不可達 | 登入失敗且顯示營運性錯誤（`uncertain`），**不**顯示「密碼錯誤」，不回退 |
| A15c | LDAP 講師 SSO Ticket | 成功；重放被拒 |
| A15d | LDAP 講師在 AICC 改密 | 依 TM 設定二擇一皆合格：成功（目錄已更新、舊密失效）**或**明確拒絕（不寫任何本機狀態、無佇列） |
| A15e | LDAP 講師忘記密碼 | 同 A15d；理想為提早提示而非寄信後失敗 |
| A15f | SAML2 | **N/A**（0 位）；僅確認程式碼路徑仍 fail-closed（單元層即可） |

---

### 6.4 D16 核准後狀態（2026-12-16）

| 項目 | 狀態 |
|------|------|
| §6.2 分層範圍 | **Owner 已核准（D16）** |
| saml2 | **不在講師橋接支援範圍**；既有 SAML2 使用者登入／功能不得受影響 |
| LDAP 本機可隔離檢查 | 先做（碼路徑／單元層／設定判斷） |
| LDAP 真實登入／SSO／欄位鎖定／密碼政策（A15a～A15e 執行期） | **待實機驗證**（非 PASS、非 N/A）；**正式啟用前必要** |
| 170／297（ldap）／237 | 依 D17，Owner 上線前決定；見 `GO_LIVE_CHECKLIST.md` |

## 7. 仍需 Owner 決策／提供（無需重選 D1～D19；§7 #1 已由 D16 核准）

| # | 項目 | 影響 |
|---|------|------|
| 1 | **核准本分層範圍**（§6.2） | 關閉 T3；決定 P7 驗收清單 |
| 2 | 角色不對稱 3 人：母站授系統講師，或排除（含 170／297 ldap） | 決定 LDAP 納入人數是 6 或 8 |
| 3 | P7 提供**LDAP 測試帳號**（不經 Agent；Owner 自行執行／確認結果），並以唯讀方式確認 TM LDAP 外掛是否啟用 `stdchangepassword`／`changepasswordurl`（**只讀取，不修改**） | 才能把 A15a～A15e 由「碼證」升為「實測」 |

非阻擋（建議，P7 前由開發補）：LDAP 專用錯誤文案＋忘記密碼提早提示（§5.2）；修正 README／註解對 LDAP 的敘述。

---

## 8. 引用索引

| 文件／碼 | 用途 |
|----------|------|
| `STAGE2_RECONCILE_ROUND1.md` §1、§2 | auth 分布、saml2＝0、AICC-only 3 人 |
| `STAGE2_RECONCILE_ROUND2.md` §1、§4 | 170／237／297 母站同帳無系統講師；LDAP 改密仍走 LDAP |
| `PASSWORD_USERNAME_CONTROL.md` §3、§7 | ldap 不得默認本機雜湊；`can_change_password()`；U1d 未測 |
| `TECH_VERIFICATION.md` T3／T10／T12／U1b／U1d | LDAP／SAML2 驗收 BLOCKED 狀態來源 |
| `FINAL_APPROVED_SPEC.md` §3.3、§4、§5 | 母站唯一密、無本機備援、忘記密碼更新母站、角色授權來源 |
| `AUTH_DESIGN.md` §5 | 多 auth 設計原則 |
| `P6_DELIVERY.md` A15／R3 | 原「範圍未定」，本文承接 |
| TM `classes/bridge/password_service.php`、`entitlement.php`、`sso.php` | 委派驗密／改密、`PASSWORDLESS_AUTH`、SSO 不看 auth |
| `auth_tm_instructor/auth.php`、AICC `link_manager.php` | 登入／改密委派、連結後 `auth` 改為 `tm_instructor` |
