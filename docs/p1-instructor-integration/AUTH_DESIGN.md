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

---

## 5. 正式站多 Authentication（2026-12-15 盤點）

兩站 `auth_enabled=email,ldap`；母站全站另有大量 **manual** 與 **saml2** 帳號（見 `PRODUCTION_INVENTORY_RESULTS.md`）。

| 規則 | 說明 |
|------|------|
| 不得默認本機 hash | 講師密碼**不一定**由 Moodle DB 管理；TM `verify_password`／改密必須走**該使用者**的 auth plugin（`get_auth_plugin($user->auth)->user_login`／`user_update_password`），不可只 `validate_internal_user_password` |
| LDAP | 登入：TM 以 LDAP 外掛向目錄驗密，Moodle 不存密碼。**D16 收斂：** LDAP 使用者不自行改密；橋接一律拒絕改密／重設，提示請聯繫公司 MIS。不調查 LDAP Server 改密能力，不改公司政策，不寫 Moodle hash。 |
| SAML2 | 通常**無**帳密可驗證；一般「帳號＋密碼」登入 AICC 可能不适用。**講師快速登入（Session Ticket）**仍應可服務（母站已登入狀態發票） |
| email／manual | 密碼在 Moodle（或 email 自助流程）→ 為 D3 主要路徑 |
| Stage-2 必做 | 統計**講師角色**族群的 auth 分布（全站分布不足以推講師） |
| 規格邊界 | LDAP／SAML2 講師若無法帳密委派：文件標為已知限制；不以繞過 SSO 安全為代價硬做本機密碼 |

實作閘門（P2＋）：TM API 對每個請求先讀 `user.auth`，再委派；回應需區分 `auth_unsupported_password`（如 saml2）與一般失敗。  
