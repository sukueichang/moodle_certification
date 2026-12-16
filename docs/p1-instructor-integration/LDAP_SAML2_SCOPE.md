# LDAP／SAML2 講師帳密驗收範圍（T3／T12／U1d）

| 項目 | 內容 |
|------|------|
| 日期 | 2026-12-16 |
| 性質 | **範圍界定文件**（僅引用既有 Stage-2 統計、`PASSWORD_USERNAME_CONTROL.md`、`TECH_VERIFICATION.md`、`FINAL_APPROVED_SPEC.md`、P4／P6 文件與現行橋接碼）。**無新增盤點**、無 PII（僅引用已公布 uid 170／237／297） |
| 關閉 | `REMAINING_BLOCKERS.md` **T3**（範圍已核准 D16）；`TECH_VERIFICATION.md` T12（saml2 講師 = 0 → 不在本版橋接範圍）。**LDAP 實機驗證仍開啟（待實機驗證）**，範圍僅限登入、SSO 與必要個資欄位 |
| 不變 | **不得**修改公司 LDAP／SAML 政策；**不得**建立本機備援密碼；**不得**把 LDAP 密碼視為存在 Moodle DB；**不得**調查或改寫 LDAP Server 改密能力 |
| **Owner 決策** | **D16 已核准（2026-12-16）**；**2026-12-16 補充收斂**：LDAP 使用者不會自行修改密碼，此為公司既有管理規則。ldap 6＝僅支援既有帳密驗證、SSO、以及符合欄位鎖定規則的個資同步。**不開放** LDAP 講師透過橋接改密或重設密碼；嘗試改密或忘記密碼時提示**請聯繫公司 MIS**。取消 LDAP 改密相容性開發與相關實機測試。manual 50＋email 19 完整密碼管理不變。saml2 0＝不在講師橋接支援範圍。LDAP 登入／SSO／欄位鎖定＝**待實機驗證**。詳見下文。 |
| 產品狀態 | 本文只界定「驗收範圍」。P6 三包仍 **NOT READY FOR PRODUCTION DEPLOY**（`P6_DELIVERY.md`） |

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
| AICC **不驗密**，只委派 TM；TM 以講師自身 `user.auth`（`ldap`）呼叫 LDAP 外掛向目錄驗證 | `password_service::verify()`：`get_auth_plugin($user->auth)->user_login()`；`ldap` **不在** `entitlement::PASSWORDLESS_AUTH` |
| TM 端 `ldap` 外掛須為**已啟用** auth | `is_enabled_auth()` 檢查；正式站兩站 `auth_enabled=email,ldap`（盤點） |
| TM 能連到目錄 | 目錄不可達 → TM 回 **`uncertain`**（不誤報「密碼錯誤」），AICC fail-closed、不回退本機（碼證） |
| 講師須具 TM 系統講師角色（entitled） | `entitlement::is_entitled()`；170／297 目前 `entitled=false` |

結論：LDAP 講師「**能否以帳密登入 AICC**」＝**能，若且唯若** TM 的 LDAP 外掛能對同一目錄驗證通過。AICC 本身沒有、也不需要任何 LDAP 設定。

附帶效果（Owner 需知）：首次連結成功後，AICC 帳號的 `auth` 會被改為 `tm_instructor`（`link_manager.php`：`changes['auth'] = config::AUTH_NAME`）。原先 AICC 端 8 位 LDAP 講師若直接走 AICC 自己的 LDAP 驗證，連結後改為**經 TM 驗證**；此時驗證通過與否以 **TM 的 LDAP 設定／目錄**為準。
附帶效果 2：每次登入失敗會經 TM `login_attempt_failed()`（TM 的帳號鎖定計數）並對目錄發出一次驗證；**不改**公司目錄鎖定策略。

**證據等級：碼證；LDAP 執行期未實測**（T10／U1d BLOCKED）。

### 3.3 SAML2

**N/A（0 位）**。程式防禦性保留：`saml2` 在 `PASSWORDLESS_AUTH` → `auth_unsupported_password`（HTTP 422），不嘗試本機驗密。

---

## 4. Owner 問題 4：能否用快速登入（SSO Ticket）？

**能，與 auth 類型無關**（manual／email／ldap；saml2 若日後出現亦可）。

- `sso::issue()` 只要求：**TM 有效 Session**（`require_login`）＋ **`entitlement::is_entitled()`**（系統層講師角色、帳號啟用且已確認）。**不檢查 `user.auth`**。
- 因此 LDAP 講師只要已在 TM 以 LDAP 登入，即可取 60 秒一次性 Ticket 進 AICC；**不需 AICC 驗證密碼，也不依賴 `password/verify`**。
- 證據：manual 帳號 SSO 已實測（P6 A8）；LDAP＝**碼證**（路徑未分 auth）。
- 前提不變：TM 掛站→新登入／快速登入暫停（規格 §5）；`return` 僅限 peer origin、https。

---

## 5. Owner 問題 5：LDAP 講師能否經橋接改密或忘記密碼？

**不能。** Owner 2026-12-16 補充：LDAP 使用者不會自行修改密碼，這是公司既有管理規則。

### 5.1 橋接改密／忘記密碼

- TM `password/update`：`user.auth === ldap` 時**一律拒絕**，回 `auth_unsupported_password`／`ldap_password_contact_mis`。不讀取、不依賴 `stdchangepassword`／`changepasswordurl`，也不呼叫 LDAP 外掛寫入密碼。
- AICC 個人設定改密：偵測母站 `auth=ldap` 後不顯示改密表單，提示**請聯繫公司 MIS**。
- AICC 忘記密碼：LDAP 整合講師**不寄重設信**；公開頁仍用通用回覆，頁面常駐說明 LDAP 帳號請聯繫公司 MIS（不洩漏該次查詢帳號是否為 LDAP）。
- **不**開發 LDAP 改密相容、**不**調查 LDAP Server 是否支援改密、**不**做 LDAP 改密／忘記密碼實機測試。

### 5.2 母站既有機制

- 保留 TM 既有 LDAP 管理；本外掛**不修改** LDAP 伺服器、目錄政策、`changepasswordurl`、`stdchangepassword`。
- Manual／Email 講師的完整密碼管理（自改、忘記密碼、D15 不對稱規則）維持不變。

### 5.3 硬性邊界

- **不得**為了讓 LDAP 講師能改密而修改 LDAP 外掛設定或公司政策。
- **不得**對 LDAP 講師寫入或快取 Moodle 雜湊（D3）。
- **不得**將 LDAP 轉 manual 或建立本機備援密碼。
- 姓名／Email 同步仍遵守 TM 認證外掛欄位鎖定。AICC 讀取 TM `profile/get` 的 `locked_fields`，鎖定欄在講師個人資料頁唯讀，且不把鎖定欄變更送到 TM；TM 仍拒絕寫入鎖定欄。

---

## 6. Owner 問題 6：整合範圍是否分層？—— **是**

### 6.1 範圍矩陣

| 講師族群 | 人數（TM 系統講師） | 帳密登入 AICC | 講師快速登入（SSO） | AICC 改密 | 忘記密碼 | 驗收分類 |
|----------|---------------------|---------------|---------------------|-----------|----------|----------|
| manual | 50 | ✅ 全功能 | ✅ | ✅ | ✅ | **完整橋接（P7 必驗）** |
| email | 19 | ✅ 全功能 | ✅ | ✅ | ✅ | **完整橋接（P7 必驗）** |
| ldap | 6 | ✅（TM LDAP 外掛驗目錄） | ✅ | ⛔ 拒絕；提示聯繫公司 MIS | ⛔ 不寄重設信；提示聯繫公司 MIS | **登入＋SSO＋欄位鎖定個資**；改密／忘記密碼不在橋接範圍 |
| saml2 | **0** | N/A | N/A（路徑通用） | N/A | N/A | **N/A，不驗收**；保留 fail-closed |
| 角色不對稱（170 ldap／237 manual／297 ldap） | 母站無系統講師角色 | ⛔ 不放行 | ⛔ | ⛔ | ⛔ | **Owner 決策前不納入**（§7） |

### 6.2 範圍措辭（READY）

> **範圍已界定（SCOPE READY，供 P7 驗收使用）**
> 1. **manual（50）＋email（19）＝完整橋接**：帳密登入、講師快速登入、兩站改密、忘記密碼，皆列入 P7 必驗。
> 2. **LDAP（6）＝登入、SSO、欄位鎖定個資同步**：帳密由 AICC 委派 TM，TM 以其 LDAP 外掛向**公司目錄**驗證；Moodle 不持有密碼、不建本機備援。**橋接不提供 LDAP 改密或重設密碼**；使用者嘗試時提示請聯繫公司 MIS。不調查 LDAP Server 改密能力。LDAP 執行期驗收須在 P7 以**真實 LDAP 測試帳號**完成登入、SSO 與必要個資欄位；在此之前不承諾 LDAP 實測通過。
> 3. **SAML2＝N/A**（兩站講師族群 0 位）；程式保留 fail-closed。日後若出現 SAML2 講師，須重新界定範圍。
> 4. **不對稱 3 人（170／237／297）不在本期範圍**，待 Owner 決定「母站授系統講師角色」或「排除」。

### 6.3 P7 對應驗收案例（拆分 `P6_DELIVERY` A15）

| ID | 案例 | 通過條件 |
|----|------|----------|
| A15a | LDAP 講師以 AICC 帳密登入 | 成功（TM 驗目錄）；AICC `password`＝`not cached`；錯誤密碼失敗且無本機 fallback |
| A15b | 目錄／LDAP 不可達 | 登入失敗且顯示營運性錯誤（`uncertain`），**不**顯示「密碼錯誤」，不回退 |
| A15c | LDAP 講師 SSO Ticket | 成功；重放被拒 |
| A15d | LDAP 講師個資欄位 | 遵守 LDAP 欄位鎖定（鎖定欄不可改） |
| A15e | LDAP 改密／忘記密碼 | **不列入 P7 LDAP 專項驗收**（橋接一律拒絕；本機單元確認拒絕即可） |
| A15f | SAML2 | **N/A**（0 位）；僅確認程式碼路徑仍 fail-closed（單元層即可） |

---

### 6.4 D16 核准後狀態（2026-12-16，含當日補充收斂）

| 項目 | 狀態 |
|------|------|
| §6.2 分層範圍 | **Owner 已核准（D16）**；LDAP 改密／忘記密碼已自橋接範圍移除 |
| saml2 | **不在講師橋接支援範圍**；既有 SAML2 使用者登入／功能不得受影響 |
| LDAP 本機可隔離檢查 | 登入委派、橋接改密一律拒絕、欄位鎖定碼路徑 |
| LDAP 真實登入／SSO／欄位鎖定 | **待實機驗證**（非 PASS、非 N/A）。P8 Owner 決定此項不再阻擋本次收版，紀錄保留，並標 Owner 風險接受 |
| LDAP 改密／忘記密碼／密碼政策實機 | **取消** |
| 170／297（ldap）／237 | 依 D17，Owner 上線前決定；見 `GO_LIVE_CHECKLIST.md` |

## 7. 仍需 Owner 決策／提供（無需重選 D1～D19；§7 #1 已由 D16 核准並於當日補充收斂）

| # | 項目 | 影響 |
|---|------|------|
| 1 | **核准本分層範圍**（§6.2） | 關閉 T3；決定 P7 驗收清單 |
| 2 | 角色不對稱 3 人：母站授系統講師，或排除（含 170／297 ldap） | 決定 LDAP 納入人數是 6 或 8 |
| 3 | P7 提供**LDAP 測試帳號**（不經 Agent；Owner 自行執行／確認結果） | 才能把 A15a～A15d 由「碼證」升為「實測」。**不需要**確認 LDAP 改密設定 |

---

## 8. 引用索引

| 文件／碼 | 用途 |
|----------|------|
| `STAGE2_RECONCILE_ROUND1.md` §1、§2 | auth 分布、saml2＝0、AICC-only 3 人 |
| `STAGE2_RECONCILE_ROUND2.md` §1、§4 | 170／237／297 母站同帳無系統講師 |
| `PASSWORD_USERNAME_CONTROL.md` §3、§7 | ldap 不得默認本機雜湊；U1d 未測 |
| `TECH_VERIFICATION.md` T3／T10／T12／U1b／U1d | LDAP／SAML2 驗收 BLOCKED 狀態來源 |
| `FINAL_APPROVED_SPEC.md` §2 D16、§3.3、§4、§5 | 母站唯一密、無本機備援、LDAP 分層 |
| `AUTH_DESIGN.md` §5 | 多 auth 設計原則 |
| TM `classes/bridge/password_service.php`、`entitlement.php`、`sso.php`、`field_lock.php` | 委派驗密、LDAP 橋接改密拒絕、SSO 不看 auth、欄位鎖定 |
| AICC `profile_sync.php`、`account.php`、`account_settings.php` | 讀取 `locked_fields`；鎖定欄唯讀；不送出鎖定欄變更 |
| `auth_tm_instructor/auth.php`、AICC `link_manager.php` | 登入委派、連結後 `auth` 改為 `tm_instructor` |
