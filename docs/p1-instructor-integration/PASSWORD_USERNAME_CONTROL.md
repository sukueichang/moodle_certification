# P1-4 密碼與 Username 原生寫入控制驗證

| 環境 | Moodle 3.10.4 核心＋規格 D1／D3／D14／§3.2／§5 |
|------|-----------------------------------------------|
| 狀態 | **尚不能視為已完全符合核准規格**（見 §7 合規落差） |

---

## 1. 入口矩陣（Moodle 3.10.4）

| 入口 | 站 | 核心路徑 | 寫入前可攔？ | 建議控制 |
|------|----|----------|--------------|----------|
| 自行改密 | TM | `login/change_password.php` → `user_update_password` | 否 | 權威庫直寫（見 §6） |
| 自行改密 | AICC | 自製 account／原生 | auth 委派母站 | **auth plugin**（必） |
| 忘記密碼完成 | TM | `core_login_process_password_set` | 否 | 權威庫 |
| 忘記密碼完成 | AICC | 須 auth 委派 | auth 必須 | AICC UI→母站 |
| Admin 進階編輯密碼 | 兩站 | `user/editadvanced.php` | 否 | AICC→auth；TM→權威 |
| Admin CSV 密碼 | 兩站 | `admin/tool/uploaduser` | **否** | AICC：**BLOCKED** 待隔離實測是否繞過 auth |
| Admin／自改 Username | 兩站 | editadvanced／CSV | **否** | 僅能**寫入後還原**（§4／§7） |
| 名冊預設密 | AICC | `apply_default_password` | 程式閘門 | idlink 使用者跳過 |

**不得**將事後 observer 描述為寫入前阻擋。

---

## 2. 程式證據（摘錄）

- `login/change_password.php`：`$userauth->user_update_password(...)`  
- `login/lib.php` `core_login_process_password_set`：經 auth  
- `user/editadvanced_form.php`：Username／密碼欄無 local 寫入前 hook  
- `admin/tool/uploaduser`：批次無 local pre-hook  
- local 僅事後事件（`user_updated` 等）

---

## 3. CSV 密碼（AICC）

隔離實測前狀態：**BLOCKED**。若 uploaduser 直接寫 DB 繞過 auth → 須文件禁止＋掃描／打回 `not cached`，或另案擴充點。

---

## 4. Username「寫入後還原」（現行最小方案）

1. idlink 存 `username_at_link`。  
2. `user_updated`：整合使用者 username 變更 → 還原 → 事件／通知。  
3. 手冊禁止 CSV 更名。  
4. **不**用延後佇列同步 Username（D1）。

### 殘留限制（相對規格「禁止變更」）

| 殘留 | 說明 |
|------|------|
| 非寫入前禁止 | 原生 UI／CSV 仍可提交變更；短暫「已儲存」後才還原 |
| 競態 | 還原前其他程序可能讀到新 username |
| CSV／API 批次 | 大量列可能造成還原延遲或漏網（依賴 observer 可靠度） |
| 外部 auth | LDAP／SAML 目錄側更名不經 Moodle 表單時，還原策略可能無效 |
| 使用者感受 | 與「含 Admin 禁止變更」的字面要求有落差 |

→ **不可**宣稱 Username 控制已完全符合 D14／§3.2。完整符合需 Core／customscripts／兩站 auth `field_lock` 等**另案授權**。

---

## 5. 是否需母站裝 auth？

| 目的 | 需要？ |
|------|--------|
| 密碼權威 | **否**（已在母站；但 API 須依 `user.auth` 委派） |
| 擋 AICC 本機登入 | **否**（AICC `auth_tm_instructor`） |
| 真正 lock Username | **有助**；非 D2 預設；還原≠lock |

---

## 6. AICC 掛站時：母站原生改密如何控制

規格 §5：**AICC 掛 → 母站一般功能可用；姓名／Email 走 S3＋補同步；密碼仍嚴格。**  
D1／D3：密碼**不適用**延後佇列；母站為唯一有效密；AICC **無**有效本機備援。

### 應採控制方式（設計約束）

| 規則 | 內容 |
|------|------|
| 權威本機完成 | 母站改密只寫入該使用者 auth 所管理的權威密（manual／email→Moodle；ldap→目錄政策；saml2→通常不可帳密改密） |
| **零依賴 AICC** | 母站改密**不得**呼叫 AICC、不得因 AICC 掛而失敗、不得把明文／hash 排入待同步佇列 |
| AICC 側 | 整合講師維持 `AUTH_PASSWORD_NOT_CACHED`；恢復後下一次登入／驗密走母站即可，**不**靠補同步密碼 |
| 一般改密 | 不強制跨站踢 Session（規格已允許） |
| 多 auth | 不得默認所有講師密碼都在 Moodle DB（見正式盤點） |

### 為何仍「不能視為完全符合」

| 落差 | 說明 |
|------|------|
| 無產品碼 | 上述約束尚未實作／隔離驗證；不可當驗收通過 |
| 「嚴格」操作化 | 須在 P2＋把「禁佇列、禁雙寫、禁 AICC health 門檻擋母站改密」寫成測試項並跑過 |
| ldap／saml2 | 帳密權威可能不在 Moodle；與「TM 現有密碼」敘事的交集待 Stage-2 講師 auth 分布後界定驗收範圍 |
| AICC 改密入口 | 掛站時必須 fail-closed；亦尚未實作 |

---

## 7. 合規落差摘要（對 Owner）

| 規格要求 | 目前 P1 結論 |
|----------|--------------|
| D3 母站唯一有效密；AICC 無本機備援 | **設計方向正確**；執行與掛站行為 **未驗證** → 不可標完全符合 |
| AICC 掛時密碼仍嚴格 | **控制模型已寫清**（§6）；待實作證明 → **未完全符合** |
| Username 禁止變更（含 Admin） | 僅有寫入後還原 → **部分緩解，未完全符合**；殘留見 §4 |
| D14 密碼／Username 不放寬 | 與上列相同；CSV 密碼路徑 **BLOCKED** |

**P2 未授權前：** 不實作產品碼；本文件只固定落差與約束，避免後續誤判為已閉環。  
