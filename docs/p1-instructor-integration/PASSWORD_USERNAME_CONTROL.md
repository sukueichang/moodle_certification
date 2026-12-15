# P1-4 密碼與 Username 原生寫入控制驗證

| 環境 | Moodle 3.10.4 核心（`D:\aicc-moodle-qa\moodle`）＋規格 D3／D14 |
|------|----------------------------------------------------------------|
| 結論摘要 | **密碼（母站權威）**：AICC 側可用 `auth_tm_instructor` 嚴格達成；TM 側原生改密即寫權威庫，符合規格。**Username 禁止變更**：兩站皆**無**可靠寫入前 Hook；P1 建議「寫入後立即還原＋錯誤日誌／通知」，不擅自放寬禁止變更規格。 |

---

## 1. 入口矩陣（Moodle 3.10.4）

| 入口 | 站 | 核心路徑 | 寫入前可攔？ | 建議控制 |
|------|----|----------|--------------|----------|
| 自行改密 | TM | `login/change_password.php` → `user_update_password` | 否（但結果寫在權威庫＝OK） | 維持 |
| 自行改密 | AICC | 自製 account／或原生 | auth `user_update_password` → 母站 | **auth plugin** |
| 忘記密碼完成 | TM | `core_login_process_password_set` | 同左 | OK（權威） |
| 忘記密碼完成 | AICC | 同核心；須 auth 委派母站 | auth 必須 | **auth plugin**；申請階段走 AICC UI |
| Admin 進階編輯密碼 | 兩站 | `user/editadvanced.php` + form `newpassword` | 否 | AICC：auth `user_update_password`；TM：OK |
| Admin CSV 密碼 | 兩站 | `admin/tool/uploaduser` `uupasswordold` 等 | **否** | AICC：更新後若 auth=tm_instructor 且 `prevent_local_passwords`，`update_internal_user_password` 寫入 `not cached` 並應經 auth 更新母站；實作時核對 uploaduser 是否呼叫 auth。**若 CSV 直接寫 hash 繞過 auth → BLOCKED／需替代** |
| Admin／自改 Username | 兩站 | `editadvanced` username 欄；CSV `username`／`oldusername` | **否** | **寫入後還原** idlink 快照 username；拒絕顯示長期成功依賴通知 |
| 名冊預設密 | AICC | `apply_default_password` 僅 manual／email | 程式排除整合講師 | 實作閘門：idlink 使用者跳過 |

---

## 2. 程式證據（摘錄）

- `login/change_password.php`：`$userauth->user_update_password($USER, $data->newpassword1)`  
- `login/lib.php` `core_login_process_password_set`：同樣經 auth；`auth===nologin` 會拒（我們用自訂 auth 而非 nologin）  
- `user/editadvanced_form.php`：Username／newpassword／auth 選擇皆在原生表單，local 外掛無寫入前攔截點  
- `admin/tool/uploaduser/classes/process.php`：支援 `password`、`oldusername` 更名；批次路徑無 local pre-hook  
- local 僅有事後 `user_updated`／（擬）`user_password_updated`  

**不得**將事後 observer 描述為寫入前阻擋。

---

## 3. CSV 密碼（AICC）追蹤項

P2／P3 實作前必須用隔離站驗證 uploaduser 對 `auth_tm_instructor` 使用者設密碼時：

1. 是否呼叫 `get_auth_plugin($user->auth)->user_update_password`  
2. 或直接 `update_internal_user_password`／寫 DB  

若為 (2)：最小替代＝文件禁止對整合講師用 CSV 改密＋匯入後掃描 idlink 使用者若 password≠`not cached` 則強制打回並告警；或拒絕該列（需自訂 uploaduser hook——Moodle 3.10 擴充點有限）。

狀態：**P1 標為 BLOCKED-需隔離實測**（無產品碼前無法跑完整 CSV PoC）。

---

## 4. Username 最小替代（不改 Core）

1. idlink 存 `username_at_link`。  
2. `user_updated`：若整合使用者 username 變更 → 還原 → 記事件／通知 Admin。  
3. 操作手冊：禁止 CSV 更名整合講師。  
4. **不**採用延後佇列同步 Username。  

使用者可能短暫看到原生「已儲存」後被還原——屬已知限制；與 D1 密碼例外不同，此為平台限制下的最小合規。

若 Owner 未來要求「零假成功」，需 Core／customscripts 或母站亦裝可 lock username 的 auth（另案）。

---

## 5. 是否需母站也裝 auth？

| 目的 | 需要？ |
|------|--------|
| 密碼權威 | **否**（已在母站） |
| 擋 AICC 本機登入 | **否**（AICC auth） |
| lock Username 欄位 | **有助**（`field_lock_username=locked`）但非 D2 預設；Username 還原策略已可達「禁止變更」結果 |

**P1 結論：** 維持 D2「auth 優先僅 AICC」。Username 用還原策略；不因此強制母站裝 auth。  

---

## 6. 母站原生密碼寫入（多 auth 補充・正式盤點後）

| 使用者 auth | 母站「改密」實際寫入處 | 整合含義 |
|-------------|------------------------|----------|
| `manual`／`email` | Moodle `user.password`（權威庫） | D3 標準路徑；AICC 委派即可 |
| `ldap` | 通常為 LDAP 目錄（或外掛拒絕改密） | **不得**假設寫入 Moodle hash 即成功；API 須反映 LDAP 結果 |
| `saml2` | 通常無本機密碼 | 帳密同步 **N/A**；改密入口應拒絕或導向 IdP；Ticket SSO 不受阻 |

母站**不需**另裝 `auth_tm_instructor` 才能當密碼權威；但 TM bridge API **必須**依 `user.auth` 委派，禁止「一律讀寫本機 hash」。

Username：兩站仍採 §4 寫入後還原；與 auth 類型無關。Stage-2 若發現講師落在 ldap／saml2，須回寫 `TECH_VERIFICATION` 與驗收範圍（帳密 vs Ticket）。  
