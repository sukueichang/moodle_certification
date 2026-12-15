# TM Online Training × AICC 講師帳號整合 — 最終核准規格

| 項目 | 內容 |
|------|------|
| 狀態 | **Owner 核准（D1～D14 + 既有業務規格）** |
| 平台名稱 | **TM Online Training**（不另譯中文名）／**AICC** |
| 取代 | 與本文件衝突之舊 P0 表述（含舊 R25 對母站原生個資的嚴格禁止） |
| 開發授權 | **尚未**授權產品功能實作（P2+） |

---

## 0. 核心需求（不變）

1. 兩站講師帳號、密碼及指定個資互通。  
2. AICC「講師登入」：已登入 TM Online Training 的講師可快速進入 AICC。  

其餘皆為支援機制。不做完整會員平台／獨立 IdP／大型同步 Dashboard。

---

## 1. 開發基準

| | TM Online Training | AICC |
|--|-------------------|------|
| 外掛 | `local_tm_certification` | `local_tm_certification` |
| 基準 | `0.12.12` / `2026120920` / Tag `site-a-v0.12.12` / Commit `149a453` | `0.26.9-AICC` / `2026121502` / Tag `aicc-v0.26.9` / Commit `95bba0f` |
| 分支 | Site A migration export 線 | `aicc/main` |
| 環境目標 | Moodle 3.10.4／PHP 7.2.24／MariaDB 10.3.28／CentOS 8（正式站以盤點為準） |

禁止：合併兩產品線、改 Core／Theme、以 `master` 0.1.1 為母站基準。

另交付：`auth_tm_instructor`（暫定名）薄型 Authentication Plugin，**優先僅 AICC**。

---

## 2. Owner 決策 D1～D14（唯一有效）

| ID | 決策 |
|----|------|
| **D1** | **S3＋自動補同步**：保留母站原生個資 UI。兩站正常→姓名／Email 雙向即時。AICC 異常→母站仍可改、持久化待同步、AICC 恢復後自動補。母站異常→AICC 禁改共用個資。**密碼／Username 不適用**延後同步。取代舊 R25 嚴格禁止。 |
| **D2** | **新增** `auth_tm_instructor`（採 A；否決 B0／B1）。優先僅 AICC；跨站邏輯在 `local_tm_certification`；auth 僅 Moodle auth API 介接。不得只靠 `alternateloginurl`。 |
| **D3** | 啟用時以 **TM Online Training 現有密碼**為唯一有效密；廢止 AICC 本機有效密；不強制全體重設；不以 hash 相等推斷；不輸出／傳輸／記錄 hash 作日常同步。 |
| **D4** | Owner 執行唯讀盤點；Agent 備工具／SOP，不連正式 DB／VM。 |
| **D5** | 母站名稱固定 **TM Online Training**。 |
| **D6** | 僅「已整合且功能啟用」講師可在 AICC 改 first／last／email；其餘維持保護。 |
| **D7** | 同 Repo、分支獨立、auth 納入 Repo、可追溯版號／Tag／ZIP；最終需全新 Agent 交接審查。 |
| **D8** | 撤講師→取消 AICC 講師權，**保留**其他合法身分；有學員身分不因撤講師一律強制登出。停用／刪除仍阻斷整合登入與相關 Session。區分撤權／自然到期／停用／刪除。 |
| **D9** | 每 **5 分鐘** Scheduled Task 處理待同步；防重疊；另低成本偵測事件遺漏。 |
| **D10** | 待同步期間：母站可續改（同欄 last-write-wins）；AICC 該欄暫禁改；禁止過期補同步覆蓋較新資料。 |
| **D11** | 暫時性失敗退避重試；衝突類進異常日誌、不盲目合併；連線恢復不應需 Admin。 |
| **D12** | 初次個資：有欄位級證據用最後有效變更；否則以母站為準；禁用整筆 `timemodified`；Email 守驗證／唯一性。 |
| **D13** | 無可靠 ID 對照且衝突→暫停整合、記原因、Admin 確認；不自動併學生／不另建衝突帳。 |
| **D14** | Admin 單筆／CSV 改姓名 Email 適用 S3＋補同步；密碼／Username 不放寬。 |

---

## 3. 帳號／關聯／密碼／個資

### 3.1 帳號

- 講師以 TM Online Training 為主要身分來源。  
- 保留自行註冊、Admin 建帳、人工授講師。  
- 授講師後**首次成功登入 AICC**才建／連 AICC 帳。  
- 已遷移講師優先沿用既有 AICC 帳與歷史。  
- 學生 AICC 本機密；Admin LDAP。  

### 3.2 關聯

- 兩站獨立 DB／User ID。  
- 初次配對優先核驗 `local_tm_cert_mig_map`（`sourceid`↔`targetid`），再寫正式 idlink。  
- 不以 Username／Email／姓名為永久鍵。  
- 整合講師 Username **禁止**變更（含 Admin）。  

### 3.3 密碼

- 母站唯一有效來源；兩站可有改密 UI。  
- AICC **無**有效本機備援；驗證失敗不回退本機。  
- 任一站異常時共用密碼變更仍嚴格（不可延後佇列明文／hash）。  
- 不雙向複製兩份「有效 hash」作為設計目標。  

### 3.4 個資同步範圍

僅：First name、Last name、Email。  
照片／語言／其他獨立。不碰考生編號、身分證、成績、證書等。  

---

## 4. 登入／快速登入／忘記密碼／Session

- AICC 保留自製登入；整合講師可用帳密（母站驗證）或「講師登入」。  
- 快速登入：母站有效 Session → 短效一次性 Ticket → AICC 兌換 → 連結／建帳。  
- Ticket：期限、防重放、用途綁定、安全 return URL。  
- 忘記密碼：AICC UI；講師更新**母站**密碼；公開回應不洩漏存在與否／角色。  
- 登出互不影響；一般改密不強制跨站踢出；撤權／停用／刪除另做阻斷。  

---

## 5. 角色／停用／刪除／異常

- 母站講師角色為授權來源；不複製無關角色；尊 AICC 等級／效期／教材規則。  
- 自然到期 ≠ 撤權。  
- 停用／刪除阻斷整合登入；刪除不硬刪 AICC 歷史；同 username 新建＝新身分。  
- 母站掛：已登入 AICC 講師可續用合法功能；新登入／快速登入／共用密碼與個資改暫停。  
- AICC 掛：母站一般功能可用；姓名 Email 走 S3＋補同步；密碼仍嚴格。  

---

## 6. 開關／日誌／彈窗

- 最小設定：peer URL、金鑰、測連線、**單一**啟用／停用（對 Admin 簡單；內部可握手）。  
- 停用：保留關聯、暫停跨站、**不**恢復舊本機密碼、不自動解綁。  
- 日誌：Events／Logstore＋opid；AICC 精簡查詢；待同步佇列**獨立於** Logstore。  
- 禁止日誌敏感憑證。  
- 登入說明彈窗文案見授權書 §5.12（平台名 TM Online Training）。  

---

## 7. 被否決方案（不得再當有效規格）

- B0：僅 `alternateloginurl`＋廢 hash＋維持 manual authenticate。  
- B1：`auth_nologin` 取代薄型 auth plugin。  
- 以 hash 相等判斷密碼相同。  
- 功能關閉後恢復舊本機有效密碼。  
- 簡單雙向 API／事前 health 保證跨庫交易。  
- 整筆 `user.timemodified` 當欄位時序。  
- 自動合併衝突學生帳。  

---

## 8. 文件索引

| 文件 | 角色 |
|------|------|
| 本檔 | **唯一業務規格真理** |
| `../p0-instructor-integration/*` | P0 證據／結案（若與本檔衝突，以本檔為準） |
| `ARCHITECTURE.md` 等 P1 設計 | 技術設計（不得改寫已核准業務規則） |
