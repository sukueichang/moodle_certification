# AICC Account Lookup — API Interface Contract

**Status:** `PROPOSED`（Cursor GM → Owner → Grok Theme。雙方確認前維持 PROPOSED，勿標 Approved。）  
**API version:** `1.0.0`  
**Plugin release aligned:** `0.13.4-AICC`（契約欄位以此外掛為準；API version 與外掛 release 獨立。）  
**Base path:** `{wwwroot}/local/tm_certification/api/v1/`  
**Compat:** Moodle 3.10.4／PHP 7.2；外掛獨立於 AICC Theme；**不修改 Moodle 核心**。

Grok **不得**直讀資料庫、**不得**修改本外掛。所有輸入以後端驗證為準。  
公開查詢為**新安全邊界**；預設關閉。CAPTCHA／IP 頻率限制**不能**取代正式環境個資公開之適法／隱私審查。

查詢功能規格維持 Owner 已確認內容；本契約只定介面與安全約束，不另行改變業務需求。

---

## 1. Common

| 規則 | 說明 |
|------|------|
| Encoding | UTF-8；JSON 回應 `Content-Type: application/json; charset=utf-8`（影像除外） |
| Cache | 查詢結果與敏感 API：`Cache-Control: no-store, no-cache, must-revalidate`＋`Pragma: no-cache` |
| Sesskey | 寫入類 POST 必須帶 Moodle `sesskey`（form 欄位或 JSON `sesskey`） |
| Cookies | 必須帶 Moodle 工作階段 Cookie（CAPTCHA、`resetToken` 皆綁 `$SESSION`） |
| Guest | 帳號查詢／CAPTCHA／忘記密碼允許未登入（guest session） |
| Paths | 一律由 Moodle `$CFG->wwwroot` + `moodle_url` 產生；**禁止**寫死站台網址；同時相容 `/mymoodle-dev/` 與 `/mymoodle/` |
| Core | **不需要**修改 Moodle 核心 |
| `message` 型別 | **字串**（`string`）。內容為**目前介面語言**的單一語系字串（en 或 zh_tw 等），**不是** `{en, zh}` 物件 |
| PII gate | `acctquery_privacy_ack` + `acctquery_enabled` 皆為真才算有效啟用；預設皆關 |
| Logging | 查詢日誌僅存遮蔽值；錯誤 `message` 不含完整 Email／身分證 |

### 1.1 HTTP Status Code

| HTTP | 何時 | Body |
|------|------|------|
| `200` | 業務成功或業務拒絕（含功能關閉、CAPTCHA 失敗、查無、密碼復原受理） | JSON；見 `ok`／`code` |
| `403` | `sesskey` 無效或工作階段無法驗證 | `ok:false`, `code:"sesskey_invalid"` |
| `404` | CAPTCHA 影像 token 無效／過期 | 無 JSON（空 body） |
| `405` | 非允許的 HTTP method（例如對 POST 端點用 GET） | `ok:false`, `code:"method_not_allowed"` |

> 說明：頻率限制、功能關閉等**不**改用 429／503，以便 Theme 統一以 body `code` 處理；HTTP 僅區分協定層與 sesskey。

### 1.2 未登入工作階段（正式方式）

1. Theme 以瀏覽器呼叫 `GET status.php`（**允許 cookies**；外掛未設 `NO_MOODLE_COOKIES`）。  
2. Moodle 建立／延續 guest（或既有）session，並在回應中回傳 `sesskey`、`wwwroot`、`apiBaseUrl`、`endpoints`。  
3. 後續 `captcha`／`account_query`／`password_reset` **必須**使用同一組 session cookie + 該 `sesskey`。  
4. Session／sesskey 失效 → `403` + `sesskey_invalid`。復原：重新 `GET status.php`（或 `captcha?action=issue` 亦回傳新 `sesskey`）後重試。

### 1.3 Error codes（body `code`）

| code | 語意 | 典型 HTTP |
|------|------|-----------|
| `ok` | 查詢成功（含 0 筆） | 200 |
| `feature_disabled` | 總開關無效（未 ack 或未啟用） | 200 |
| `email_disabled` / `nationalid_disabled` | 個別方式關閉 | 200 |
| `invalid_method` | method 非 `email`／`nationalid` | 200 |
| `email_too_short` | Email 查詢字串長度 &lt; 5 | 200 |
| `captcha_failed` | CAPTCHA 錯誤／過期／重用／token 不符 | 200 |
| `rate_limited` | 同一 IP 超過每分或每時上限（**跨 method／跨新 session 不重置**；以 `acctqlog` IP 計） | 200 |
| `no_roles_configured` | 未設定可查詢角色 | 200 |
| `invalid_nationalid` | 格式或檢查碼錯誤 | 200 |
| `method_not_allowed` | 非 POST | 405 |
| `sesskey_invalid` | sesskey 無效或 session 失效 | 403 |
| `accepted` | 密碼復原受理（通用，不揭露帳號／token 是否有效） | 200 |

### 1.4 查無資料（標準成功空集合）

當驗證通過且無符合帳號：

```json
{
  "ok": true,
  "code": "ok",
  "message": "",
  "apiVersion": "1.0.0",
  "resultCount": 0,
  "results": []
}
```

**不要**用 `ok:false` 表示查無。

---

## 2. `GET status.php`

用途：功能狀態 + **未登入 sesskey／API 路徑 bootstrap**。

```json
{
  "apiVersion": "1.0.0",
  "enabled": false,
  "emailEnabled": false,
  "nationalIdEnabled": false,
  "captchaEnabled": true,
  "ratePerMinute": 5,
  "ratePerHour": 30,
  "emailMinLength": 5,
  "privacyAcked": false,
  "privacyAckRequired": true,
  "privacyReviewRequired": true,
  "publicPiiDefaultOff": true,
  "sesskey": "…",
  "wwwroot": "https://example.test/mymoodle-dev",
  "apiBaseUrl": "https://example.test/mymoodle-dev/local/tm_certification/api/v1/",
  "endpoints": {
    "status": "https://…/status.php",
    "captcha": "https://…/captcha.php",
    "accountQuery": "https://…/account_query.php",
    "passwordReset": "https://…/password_reset.php"
  }
}
```

| 欄位 | 型別 | 必填 | 說明 |
|------|------|------|------|
| `apiVersion` | string | Y | 目前 `1.0.0` |
| `enabled` | boolean | Y | **有效**總開關（`privacy_ack` ∧ `acctquery_enabled`） |
| `emailEnabled` / `nationalIdEnabled` | boolean | Y | 有效總開關 ∧ 各子開關 |
| `captchaEnabled` | boolean | Y | |
| `ratePerMinute` / `ratePerHour` | number (int) | Y | |
| `emailMinLength` | number (int) | Y | 固定 `5` |
| `privacyAcked` | boolean | Y | 後台是否已勾隱私確認 |
| `sesskey` | string | Y | 供後續 POST |
| `wwwroot` / `apiBaseUrl` / `endpoints.*` | string (URL) | Y | 由該站 wwwroot 產生 |

`enabled=false` 時 Theme 應隱藏入口；即使呼叫查詢 API 亦會被拒。

---

## 3. CAPTCHA

與查詢／密碼復原使用**同一 Moodle session**。

### 3.1 `GET captcha.php?action=issue`

```json
{
  "apiVersion": "1.0.0",
  "token": "…",
  "expires": 1730000000,
  "imageUrl": "https://…/captcha.php?action=image&token=…",
  "sesskey": "…"
}
```

| 欄位 | 型別 | 必填 |
|------|------|------|
| `token` | string | Y |
| `expires` | number (unix seconds) | Y |
| `imageUrl` | string | Y |
| `sesskey` | string | Y |

規則：

- 重新 `issue` 会使**同一 session** 內舊 CAPTCHA token 立即失效（並行請求以最後一次 issue 為準）。  
- 答案**不**出现在 JSON。  
- TTL 默认 300 秒。  
- 驗證時無論成功或失敗皆**單次消耗**；之後必須重新 `issue`。  
- CAPTCHA 失敗後流程：`issue` → 顯示新圖 → 使用者重填 → 再 POST `account_query`。

### 3.2 `GET captcha.php?action=image&token=…`

- `Content-Type: image/png`  
- `Cache-Control: no-store`  
- 无效／过期／已用 → **HTTP 404**

---

## 4. `POST account_query.php`

Form 或 JSON：

| 欄位 | 型別 | 必填 | 說明 |
|------|------|------|------|
| `method` | string | Y | `email` \| `nationalid` |
| `value` | string | Y | Email：**至少 5 字元**部分比對；身分證：完整字號 |
| `captchaToken` | string | 若 captcha 啟用 | |
| `captchaInput` | string | 若 captcha 啟用 | |
| `sesskey` | string | Y | |

後端強制：總開關、子開關、CAPTCHA、IP 頻率、角色設定；關閉時**拒絕請求**（非僅 UI 隱藏）。

成功（一或多筆）：

```json
{
  "ok": true,
  "code": "ok",
  "message": "",
  "apiVersion": "1.0.0",
  "resultCount": 1,
  "results": [
    {
      "fullName": "王小明",
      "email": "ming@example.com",
      "accountStatus": "active",
      "passwordResetAllowed": true,
      "resetToken": "opaque-session-bound-token",
      "certificates": [
        {
          "name": "初級檢定",
          "acquiredAt": "2026/01/15",
          "acquiredAtUnix": 1768406400
        }
      ]
    }
  ]
}
```

### 4.1 Result 欄位

| 欄位 | 型別 | 必填 | 說明 |
|------|------|------|------|
| `fullName` | string | Y | Moodle `fullname()` |
| `email` | string | Y | |
| `accountStatus` | string | Y | `active` \| `suspended` |
| `passwordResetAllowed` | boolean | Y | **僅供 UI**；後端復原時重新判定，前端不可覆寫 |
| `resetToken` | string \| null | Y | 短效、單次、綁 session＋userid；不可復原時為 `null` |
| `certificates` | array | Y | 見 §4.2 |
| `certificates[].name` | string | Y | 對應課程全名 |
| `certificates[].acquiredAt` | string | Y | `userdate(..., strftimedatefullshort)`；時區＝Moodle 使用者／站台時區 |
| `certificates[].acquiredAtUnix` | number (int) | Y | `customcert_issues.timecreated` Unix 秒 |

### 4.2 證書有效性（業務邏輯，不可簡化）

- 資料來源：`certificate_helper::get_user_exam_certificates`（**僅對照表映射之檢定課程**）。  
- 公開 API **只**輸出已核發：`issueid` 非空 **且** status＝`issued`。  
- **不得**僅因他處存在 `customcert_issues` 列、或因「可領取 receivable」就當作有效。  
- **不**套用考試／證書自訂有效期限；**不**納入講師課程效期。  
- 不含證書編號、下載 URL、身分證字號。

### 4.3 多筆結果

- Email 部分比對最多 50 筆。  
- 排序：`lastname ASC, firstname ASC, id ASC`。  
- 每筆各自可有獨立 `resetToken`（皆綁同一 session）。

### 4.4 Email 過短

`method=email` 且 `strlen(value) < 5` → `ok:false`, `code:"email_too_short"`（HTTP 200）。

---

## 5. `POST password_reset.php`

| 欄位 | 型別 | 必填 | 說明 |
|------|------|------|------|
| `resetToken` | string | Y | 來自**同一 session** 最近一次成功查詢結果 |
| `sesskey` | string | Y | |

**已廢止**以 `usernameOrEmail` 作為復原憑證（即使前端傳入亦忽略／不作為授權依據）。

回應永遠近似：

```json
{
  "ok": true,
  "code": "accepted",
  "message": "若該帳號可重設密碼，相關說明已寄出。",
  "apiVersion": "1.0.0"
}
```

（`message` 為當前語系字串。）

### 5.1 安全與原生流程

1. 後端驗證 `resetToken`：存在於 `$SESSION`、未過期（TTL 600 秒）、未使用 → 取出綁定 `userid` 並**標記已用**。  
2. 重新載入使用者；檢查 deleted／suspended／confirmed／mnethost。  
3. 呼叫 Moodle 3.10 原生 `core_login_process_password_reset($username, '')`，完整沿用：  
   - auth plugin `can_reset_password`／`is_enabled_auth`  
   - capability `moodle/user:changeownpassword`  
   - `user_password_resets` 產生／過期重建／首次重送／已重送不再寄  
   - `send_password_change_confirmation_email` 或 `send_password_change_info`  
4. **不**信任前端 Email、`accountStatus`、`passwordResetAllowed`。  
5. **不**新增外掛自訂寄信頻率限制（沿用 Moodle 原生重複申請處理）。  
6. Token 無效／過期／重放／停用帳號：仍回 `accepted`（不揭露）。

---

## 6. Security notes for Grok / 營運

1. 正式環境啟用公開完整個資前：後台必須勾選隱私確認 **且** 總開關；此為可驗證門檻。  
2. 測試站可用合成資料做完整功能驗收；公開查詢僅在測站可控環境短暫開啟。  
3. 不得在前端儲存／日誌完整身分證；不得把答案 OCR 回寫持久層。  
4. 功能關閉時隱藏入口；API 仍會 `feature_disabled`／子開關拒絕。  
5. 身分證所有寫入管道（補登、名冊、批次、observer 調和）遵守唯一性、格式、權限（含僅管理員可清空）。  
6. 不得以 CAPTCHA 或頻率限制代替正式環境個資公開安全審查。

---

## 7. Approval checklist

- [ ] Owner 審閱本 PROPOSED 契約  
- [ ] 轉交 Grok；Diff 若有 Theme 提案再決議  
- [ ] 雙方確認後標記 `Approved` + 日期  
- [ ] C8 整合驗收  

---

## 8. Change log (contract)

| 日期 | 說明 |
|------|------|
| 2026-12-07 | RC2 審查補強：`resetToken`、sesskey／路徑 bootstrap、HTTP／型別、`email_too_short`、證書 issued-only、隱私 ack 門檻、密碼復原原生流程說明 |
