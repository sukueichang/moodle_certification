# API 契約草案（站對站 Bridge）

| 狀態 | P1 草案（實作時可微調欄位名，不得改業務語意） |
|------|----------------------------------------------|
| 傳輸 | HTTPS only；JSON；UTF-8 |
| 驗證 | HMAC-SHA256（shared secret）+ timestamp 窗 + nonce 防重放 |
| 關聯 | 每個寫入／SSO 帶 `opid`（UUID） |

---

## 共通

**Headers（示意）：** `X-TM-Timestamp`, `X-TM-Nonce`, `X-TM-Signature`, `X-TM-Opid`  

**錯誤：** 不洩漏帳號是否存在於公開面；站對站可用機器碼：`peer_disabled`, `auth_fail`, `conflict`, `uncertain`, `rate_limited`, `validation`。  

**冪等：** 同一 `opid` 重送回同一結果。  

---

## 端點（均在 `local_tm_certification`）

| 方法 | 路徑（示意） | 方向 | 用途 |
|------|--------------|------|------|
| GET/POST | `/bridge/v1/health` | 雙向 | 開關＋版本＋時間 |
| POST | `/bridge/v1/password/verify` | AICC→TM | 驗密 |
| POST | `/bridge/v1/password/update` | AICC→TM | 改密（已授權） |
| POST | `/bridge/v1/profile/get` | 雙向 | 讀三欄＋version |
| POST | `/bridge/v1/profile/update` | 雙向 | 寫三欄（即時） |
| POST | `/bridge/v1/sso/ticket` | 瀏覽器經 TM | 簽發（需 TM session） |
| POST | `/bridge/v1/sso/redeem` | AICC 伺服器 | 兌換（一次性） |
| POST | `/bridge/v1/entitlement` | AICC→TM | 講師角色／停用／刪除狀態 |
| POST | `/bridge/v1/handshake` | 雙向 | 單一開關合意 |

**禁止**在 body／log 出現：明文密碼以外的傳輸需 TLS；**禁止**記錄密碼、hash、ticket、secret。verify／update 的密碼僅在加密通道短暫使用。

---

## SSO Ticket

- 短效（建議 ≤60s）、一次性、綁 `parent_userid`、nonce、允許的 `return_url` 前綴（peer wwwroot）。  
- 兌換後作廢；重放失敗。  

---

## 設定

僅存 plugin config：`peer_wwwroot`, `shared_secret`, `bridge_enabled`, … 不寫死於碼。  
