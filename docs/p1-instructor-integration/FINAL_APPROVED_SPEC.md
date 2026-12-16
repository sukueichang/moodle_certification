# TM Online Training × AICC 講師帳號整合 — 最終核准規格

| 項目 | 內容 |
|------|------|
| 狀態 | **Owner 核准（D1～D19 + 既有業務規格）**（D15～D19 於 2026-12-16 核准） |
| 平台名稱 | **TM Online Training**（不另譯中文名）／**AICC** |
| 取代 | 與本文件衝突之舊 P0 表述（含舊 R25 對母站原生個資的嚴格禁止） |
| 開發授權 | P2～P6 已授權於 feature 分支實作。**P7／正式部署／正式啟用尚未授權。** |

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

## 2. Owner 決策 D1～D19（唯一有效）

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
| **D15** | **密碼變更不對稱規則（取代原「兩站皆健康才可改密」）**：①AICC 異常：TM 仍可正常改密；②TM 異常：AICC 講師**不得**改密；③AICC 恢復後，AICC 以 TM 最新密碼驗證；④**不得**儲存／排隊明文或 hash；⑤AICC **無**本機備援密碼；⑥AICC 故障**不得**影響 TM 原生密碼管理。 |
| **D16** | **LDAP／SAML2 分層支援**（2026-12-16 補充收斂）：manual 50＋email 19＝完整既有規格（登入、SSO、個資同步、改密、忘記密碼）。ldap 6＝僅支援既有帳密驗證、SSO、以及符合欄位鎖定規則的個資同步。**LDAP 使用者不自行改密**（公司既有規則）；**不開放** LDAP 講師透過橋接改密或重設密碼；嘗試時提示**請聯繫公司 MIS**。不調查 LDAP Server 是否支援改密；取消 LDAP 改密相容性開發及相關實機測試。保留母站既有 LDAP 管理，不修改公司政策。不得將 LDAP 轉為 manual 或建立本機備援密碼。saml2 0＝本版**不納入**講師橋接支援範圍（既有 SAML2 使用者登入／功能不得受影響）。先做可本機隔離的 LDAP 檢查；真實 LDAP **登入／SSO／欄位鎖定**＝**正式啟用前必要驗證**；無本機 LDAP 者標 **待實機驗證**，**非 PASS、非 N/A**。P7 LDAP 專項僅保留登入、SSO 及必要個資欄位。詳見 `LDAP_SAML2_SCOPE.md`。 |
| **D17** | **uid 170／237／297（AICC 有講師角色、TM 無）**：保留兩站帳號、身分關聯與合法歷史；**不**自動授予 TM 講師角色；AICC 講師角色不賦予 TM 講師功能；不得損害其他合法角色；**Owner 於上線前決定授予或排除**；不阻擋本機開發／打包；**須列入上線檢核表**（`GO_LIVE_CHECKLIST.md`）。**不做**全 78 人重新盤點。 |
| **D18** | **Username 事後還原（技術例外）**：Owner 有條件接受「寫入後還原」；**不改 Core**。身分以固定 user id 為準；暫時改名不得造成錯誤配對、提權或錯誤驗密；還原須檢查唯一性；還原失敗不得覆蓋他人帳號且須記錄；**cron 每分鐘為正式前置條件**；cron 停止／延遲／還原失敗須可追蹤；**不得**宣稱「約 1 分鐘」在所有情況下為絕對保證。 |
| **D19** | **整合 ON→OFF 撤銷 token**：關閉整合開關時，撤銷**依賴橋接授權**的講師 Web Service token。須先確認 token 類型、使用者、服務與授權來源，採最小必要範圍。不得影響學生、LDAP Admin、其他合法身分及無關服務的 token。不得因使用者同時具講師與其他角色就無差別撤銷其全部 token。若 Moodle 無法可靠區分橋接 token 與其他合法 token，須提出具體證據，不得擅自擴大撤銷範圍。撤銷須可安全重複執行；失敗須留紀錄且不得誤報成功。日誌不得寫入 token 本身或敏感內容。重新啟用後不得自動恢復已撤銷 token。不得改 Moodle Core。**實作狀態（2026-12-16）：** Owner 暫停自動撤銷開發，待確認 AICC 是否依賴 Moodle Web Service。本機查證見 `P6_FINAL_TEST_RESULTS.md` §6；是否改以關閉 AICC WS 總開關結案，由 Owner 決定。 |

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
- 整合講師 Username **禁止**變更（含 Admin）。**D18 技術例外：** 不改 Core 下無法寫入前阻擋時，Owner 有條件接受事後還原（身分以 user id；還原檢查唯一性；失敗須記錄且不覆蓋他人；cron 每分鐘為正式前置條件；不宣稱 ~1 分鐘為絕對保證）。  

### 3.3 密碼

- 母站唯一有效來源；兩站可有改密 UI。  
- AICC **無**有效本機備援；驗證失敗不回退本機。  
- **D15（取代舊「任一站異常時共用密碼變更皆嚴格」／兩站皆健康才可改密）：**  
  - AICC 異常：TM 仍可正常改密。  
  - TM 異常：AICC 講師不得改密。  
  - AICC 恢復後以 TM 最新密碼驗證。  
  - 不得儲存／排隊明文或 hash；AICC 無本機備援密碼；AICC 故障不得影響 TM 原生密碼管理。  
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
- 母站掛：已登入 AICC 講師可續用合法功能；新登入／快速登入／AICC 端共用密碼與個資改暫停（D15：TM 異常時 AICC 講師不得改密）。  
- AICC 掛：母站一般功能可用；姓名 Email 走 S3＋補同步；**母站仍可正常改密**（D15）；AICC 恢復後以 TM 最新密碼驗證，無佇列、無本機備援。  
- 整合 ON→OFF：撤銷依賴橋接的講師 WS token（D19）。  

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
| `LDAP_SAML2_SCOPE.md` | D16 範圍細節 |
| `P7_OWNER_MIN_SOP.md` | Owner 最小實機驗收 SOP（**不代表 P7 已授權**） |
| `GO_LIVE_CHECKLIST.md` | 正式啟用檢核表（D17 等；**尚未達可正式啟用**） |

> 注意：D15～D19 的**程式實作與執行期測試結果**以 `P6_DELIVERY.md`／測試文件為準；本檔僅為業務規格。未由 GM／Owner 填寫的執行期項目一律為**待驗證**，不得視為 PASS。
