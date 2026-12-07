# AICC Account Lookup — API Interface Contract

**Status:** `PROPOSED` (Cursor GM → Owner → Grok Theme). Mark `Approved` only after Grok confirms.
**API version:** `1.0.0`  
**Base path:** `/local/tm_certification/api/v1/`  
**Compat:** Moodle 3.10.4／PHP 7.2；外掛獨立於 AICC Theme。

盤點（[Contract search](f62891f2-6b85-4a61-9707-804fbdde6f1d)）：工作區與鄰近 `Moodle plugin v2` **未找到**「Grok Proposed API Contract」檔。目前以本文件為 Cursor 實作準據；收到 Grok 提案後 diff → 標記 `Approved`。

Grok **不得**直讀資料庫、**不得**修改本外掛。所有輸入以後端驗證為準。  
公開查詢為**新安全邊界**（既有搜尋皆需登入）；預設關閉，待適法審查。

---

## 1. Common

| 規則 | 說明 |
|------|------|
| Encoding | UTF-8 JSON（`Content-Type: application/json`）除非影像 |
| Sesskey | 寫入類 POST 必須帶 Moodle `sesskey`（form 欄位或 JSON `sesskey`） |
| Cookies | 需 Moodle 工作階段 Cookie（CAPTCHA 綁定 `$SESSION`） |
| Guest | 帳號查詢／CAPTCHA／忘記密碼允許未登入 |
| Errors | `{ ok, code, message, apiVersion }`；`message` 含 en／zh 語系字串 |
| PII gate | `acctquery_*` 預設關閉；未通過適法審查不得啟用公開個資 |

### Error codes

| code | 語意 |
|------|------|
| `feature_disabled` | 總開關關閉 |
| `email_disabled` / `nationalid_disabled` | 個別方式關閉 |
| `invalid_method` | method 非 email／nationalid |
| `captcha_failed` | CAPTCHA 錯誤／過期／重用 |
| `rate_limited` | IP 超過每分／每時上限 |
| `no_roles_configured` | 未設定可查詢角色 |
| `invalid_nationalid` | 格式或檢查碼錯誤 |
| `method_not_allowed` | 非 POST |
| `accepted` | 密碼復原受理（通用，不揭露帳號是否存在） |

---

## 2. `GET status.php`

回傳功能狀態（供 Theme 決定是否顯示查詢 UI）。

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
  "privacyReviewRequired": true,
  "publicPiiDefaultOff": true
}
```

---

## 3. CAPTCHA

### `GET captcha.php?action=issue`

```json
{
  "apiVersion": "1.0.0",
  "token": "…",
  "expires": 1730000000,
  "imageUrl": "https://…/captcha.php?action=image&token=…"
}
```

- 重新 issue 会使旧 token 失效。  
- 答案**不**出现在 JSON。  
- TTL 默认 300 秒；验证后失效。

### `GET captcha.php?action=image&token=…`

- `Content-Type: image/png`  
- 无效／过期 → 404  

---

## 4. `POST account_query.php`

Form 或 JSON：

| 欄位 | 必填 | 說明 |
|------|------|------|
| `method` | Y | `email` \| `nationalid` |
| `value` | Y | Email 至少 5 字元部分比對；身分證須完整 |
| `captchaToken` | 若啟用 | |
| `captchaInput` | 若啟用 | |
| `sesskey` | Y | |

成功：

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
      "certificates": [
        { "name": "初級檢定", "acquiredAt": "2026/01/15", "acquiredAtUnix": 1768406400 }
      ]
    }
  ]
}
```

規則：

- 僅回傳已**核發**證書（`customcert_issues`）；不含編號／下載。  
- `accountStatus`: `active` \| `suspended`；未確認／已刪除不納入。  
- `suspended` → `passwordResetAllowed=false`。  
- 未登入查詢結果**不含**身分證字號欄位。

---

## 5. `POST password_reset.php`

| 欄位 | 必填 |
|------|------|
| `usernameOrEmail` | Y（來自查詢結果，非任意收件者覆寫） |
| `sesskey` | Y |

回應永遠近似：

```json
{ "ok": true, "code": "accepted", "message": "…", "apiVersion": "1.0.0" }
```

- 沿用 Moodle 原生 `send_password_change_confirmation_email`。  
- 停用帳號不寄送，但仍回 `accepted`。  
- **不**另建第二套重設機制、**不**加外掛寄信頻率限制。

---

## 6. Security notes for Grok

1. 不得在前端儲存／日誌完整身分證。  
2. CAPTCHA 圖僅顯示；禁止 OCR 答案回寫到可持久層。  
3. 功能關閉時應隱藏入口；即使呼叫 API 也會被拒。  
4. 整合驗收前假設 `enabled=false`。

## 7. Approval checklist

- [ ] 收到 Grok Proposed Contract  
- [ ] Diff 本文件並決議差異  
- [ ] 標記 `Approved` + 日期  
- [ ] C8 整合驗收  

