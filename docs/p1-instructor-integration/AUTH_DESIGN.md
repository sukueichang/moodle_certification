# Authentication 設計 — `auth_tm_instructor`

| 狀態 | P1 設計 |
|------|---------|
| 決策 | D2 方案 A；否決 B0／B1 |
| 安裝 | **僅 AICC**（見 `ARCHITECTURE.md`） |

---

## 1. 最小 API 實作

| 方法 | 行為 |
|------|------|
| `user_login($username, $password)` | 若整合關閉→false；查 idlink／講師資格→HTTPS 呼叫 TM `verify_password`；成功 true。**絕不** `validate_internal_user_password` |
| `user_update_password($user, $new)` | 政策檢查可在 local；呼叫 TM `update_password`；本地維持 `AUTH_PASSWORD_NOT_CACHED` |
| `prevent_local_passwords()` | **true** |
| `is_internal()` | false（或 true 視 Moodle 對外部 auth 期望；實作時以 prevent_local＋測試為準） |
| `can_change_password()` | true（整合啟用時） |
| `change_password_url()` | null→用 AICC 自製頁；或指向 account 密碼段 |
| `can_reset_password()` | true；實際郵件／token 由 local 忘記密碼流程驅動，最終 `user_update_password` |
| `can_be_manually_set()` | true（Admin 可指派；首次連帳時自動設定） |

**禁止：** 獨立 REST、第二套設定頁、複製 bridge 密鑰 UI（讀 local 設定）。

---

## 2. 與 local 分工

- 金鑰、peer URL、開關、opid、資格、provision → `local_tm_certification`  
- auth 僅薄封裝 Moodle 回呼 → local service class  

相依：`version.php` `$plugin->dependencies = ['local_tm_certification' => YYYYMMDDXX]`  

---

## 3. 入口覆蓋（對應 T1～T10＋）

| 入口 | 預期 |
|------|------|
| 自製 login → authenticate | 走 auth → 母站 |
| POST `/login/index.php` | 同上（有 logintoken） |
| `/login/token.php` | 同上；WS 關則 N/A |
| 改密／forgot set | `user_update_password` → 母站 |
| Admin 改 auth 離 tm_instructor | local observer 警告或拒絕整合登入直至修復 |
| 開關關閉 | `user_login` false；學生 manual 不受影響 |

---

## 4. 復原

- 停用整合：**不**把 password 從 `not cached` 改回舊 hash（無舊明文）。  
- 解除 auth：僅在拆整合＋Admin 明示重設流程後。  
- 外掛卸載：dependencies 與 SOP 要求先關整合。  
