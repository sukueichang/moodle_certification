# P7 — Owner 最小實機驗收 SOP（講師帳號橋接）

> **狀態：P7 實機驗收已由 Owner 結案。** 結案見 `P8_CLOSURE.md`。
> Owner 核准維持兩站橋接現有啟用狀態。本文件區分實機驗收通過與 Owner 風險接受；未測項不改寫為測試 PASS。
> 結果欄原則上由 Owner 填寫。**2026-12-16 Owner 明確要求代填**：已填內容只轉錄 Owner 回報與截圖，不是 Agent 上正式站覆核。其後 Owner 接受剩餘未驗證項。LDAP 各列維持 **待實機驗證**。無密鑰、無密碼、無個資（僅引用已公布 uid 170／237／297）。
> 規格：`FINAL_APPROVED_SPEC.md`（D1～D19）。範圍：`LDAP_SAML2_SCOPE.md`。啟用檢核：`GO_LIVE_CHECKLIST.md`。
> 安裝包／SHA-256／commit：以 `P6_DELIVERY.md` 為準（zip 不入 Git）。

結果欄請填：`PASS`／`FAIL`／`待實機驗證`（LDAP 無真實目錄前**只能**填「待實機驗證」，不得填 PASS 或 N/A）。

---

## 0. 前置

| # | 動作 | 結果 | 填寫人／日期 |
|---|------|------|--------------|
| 0.1 | 兩站完整備份（DB＋moodledata＋code）；記錄現行版本（TM `0.12.12`、AICC `0.26.9-AICC`；以當下實際為準） | 待填。Owner 風險接受 | |
| 0.2 | 兩站皆 **HTTPS**；peer URL 互通 | 連線測試成功（截圖）。peer URL 為 `https://moodle.tm-robot.com/mymoodle` 與 `https://aicc.tm-robot.com/mymoodle`。proxy 未另回報，Owner 風險接受 | Owner 指示代填／2026-12-16 |
| 0.3 | 確認三個 zip 的 SHA-256 與 `P6_DELIVERY.md` 一致；zip 內 0 筆含 `\` 路徑 | 待填。Owner 風險接受。P8 本機核對正式包 SHA 與已驗收工作樹一致，見 `P8_CLOSURE.md` | |

## 1. 安裝順序（嚴格）

1. **TM**：站台管理 → 外掛 → 安裝外掛 → 上傳 TM 版 `local_tm_certification` zip → 升級完成。
2. **AICC**：上傳 AICC 版 `local_tm_certification` zip → 升級完成。**此步完成前不得裝 auth。**
3. **AICC**：上傳 `auth_tm_instructor` zip → 升級完成。**不得**裝在 TM。
4. **勿裝錯站：** 兩個 `local_tm_certification` zip 同名，TM zip 只裝 TM，AICC zip 只裝 AICC。

| 項 | 結果 |
|----|------|
| 1～3 依序完成、無錯誤 | Owner 回報 TM 外掛、AICC 兩個外掛都已掛好。AICC 版本 Owner 確認 `0.27.5-AICC (2026121606)`。安裝順序與 TM／auth 版號未另附截圖 |

## 2. 認證方式與預設 OFF

1. 兩站：站台管理 → 外掛 → 認證 → 管理認證。
2. 確認 **`auth_enabled` 仍同時包含 `email` 與 `ldap`**（不得因安裝而移除；AICC 另需啟用 TM instructor account，且允許 `manual,tm_instructor`）。
3. **TM**：站台管理 → 外掛 → 本地外掛 → TM Certification → **Instructor account bridge** → 確認「Enable instructor account bridge」**預設未勾（OFF）**。  
   **AICC**：開啟 `/local/tm_certification/admin/settings_bridge.php`（頁名「講師帳號橋接（TM Online Training）」）→ 確認橋接開關**預設 OFF**。安裝外掛 ≠ 開啟整合。

| 項 | 結果 |
|----|------|
| auth_enabled 含 email＋ldap（兩站） | 待填。AICC 截圖僅確認 `auth_tm_instructor` 已安裝並啟用。Owner 風險接受 | |
| 橋接預設 OFF（兩站） | 啟用前截圖：TM「啟用講師帳號整合」未勾選；AICC 顯示本站已啟用「否」、按鈕為「啟用橋接」 | |

## 3. 設定與連線測試（啟用前）

1. 兩站依 `P6_DELIVERY.md` §3.2 步驟 4 填 peer URL／共用密鑰／角色（密鑰只在後台輸入，不貼到任何文件或聊天）。
2. 兩站各按 **Connection test → Test connection**。
3. 兩邊皆成功後，**才**勾選 Enable 並儲存。

| 項 | 結果 |
|----|------|
| TM 連線測試 | 成功（截圖）：「對端已回應且簽章通過。」對端 `aicc`，`0.27.5-AICC`／`2026121606`。當時 `bridge_enabled`／`active` 為 false | |
| AICC 連線測試 | 成功（截圖）：「TM Online Training 已回應簽章健康檢查。」最近一次健康檢查 OK @ 2026-12-16 12:43 | |
| 測試通過後才啟用 | 是（截圖時序：先連線測試成功，後啟用）。啟用後 AICC：「橋接已啟用，雙方皆已開啟。」本站已啟用／TM 已啟用／橋接運作中皆為「是」。TM 已勾選啟用並顯示更改已儲存 | |

## 4. manual／email 講師（各挑 1 位已授 TM 講師角色者）

| # | 案例 | 預期 | 結果 |
|---|------|------|------|
| 4.1 | AICC 登入頁以講師帳密登入 | 成功；AICC 密碼欄 `not cached` | 實機驗收：Owner 回報成功。`not cached` 未單獨回報，Owner 風險接受 |
| 4.2 | 錯誤密碼登入 | 失敗；無本機備援 | 實機驗收：Owner 回報此段測試 OK。無本機備援未單獨回報，Owner 風險接受 |
| 4.3 | TM 登入後於 AICC 按「講師登入」（SSO） | 成功；Ticket 重放被拒 | 實機驗收：SSO 成功（Owner 回報：先登入 TM，再於 AICC 首頁按講師登入，立即進入）。Ticket 重放未單獨回報，Owner 風險接受 |
| 4.4 | AICC 改密（TM 正常時） | 成功；TM 新密可登入、舊密失效 | 實機驗收：Owner 回報成功。舊密失效未逐項回報，Owner 風險接受 |
| 4.5 | TM 原生改密 | 成功；AICC 以 TM 最新密碼驗證通過 | 實機驗收：Owner 回報成功。AICC 以最新密驗證未逐項回報，Owner 風險接受 |
| 4.6 | 忘記密碼（AICC UI） | 成功，更新的是 TM 密碼；公開回應不洩漏帳號是否存在 | 實機驗收：Owner 回報成功。公開回應是否不洩漏帳號未逐項回報，Owner 風險接受 |
| 4.7 | D15：暫時讓 AICC 不可達（Owner 自行決定方法）→ TM 自改密 | TM 改密成功；AICC 恢復後以 TM 最新密驗證 | 待填。Owner 風險接受 |
| 4.8 | D15：暫時讓 TM 不可達 → AICC 講師改密 | 被拒絕；無佇列、無本機備援 | 待填。Owner 風險接受 |

## 5. LDAP 講師（**待實機驗證**；需真實 LDAP 測試帳號，由 Owner 提供）

> 無真實 LDAP 時，下列各列**一律填「待實機驗證」**。不得填 PASS、不得填 N/A。不得修改 LDAP 伺服器或公司政策。LDAP 講師的改密／忘記密碼**不列入**本專項驗收（橋接一律拒絕並提示聯繫公司 MIS）。

| # | 點擊步驟 | 預期 | 結果 |
|---|----------|------|------|
| 5.1 | AICC 登入頁 → 輸入 LDAP 測試帳號／密碼 → 登入 | 成功（TM 驗目錄）；AICC 無本機密碼 | 待實機驗證。Owner 風險接受；不改寫為 PASS |
| 5.2 | 同帳號輸入錯誤密碼 → 登入 | 失敗；無本機 fallback | 待實機驗證。Owner 風險接受；不改寫為 PASS |
| 5.3 | 先登入 TM（LDAP）→ 開 AICC → 按「講師登入」 | SSO 成功；重放被拒 | 待實機驗證。Owner 風險接受；不改寫為 PASS |
| 5.4 | AICC 個人檔 → 嘗試改 First／Last name／Email | 遵守 LDAP 欄位鎖定（鎖定欄不可改） | 待實機驗證。Owner 風險接受；不改寫為 PASS |
| 5.5 | 目錄不可達時登入 | 營運性錯誤，**不**顯示「密碼錯誤」 | 待實機驗證。Owner 風險接受；不改寫為 PASS |
| 5.6 | 確認帳號 `auth` 未被轉成 manual；未產生本機備援密碼 | 成立 | 待實機驗證。Owner 風險接受；不改寫為 PASS |

saml2：**不在本版橋接範圍**；僅確認既有 SAML2 使用者在 TM 的登入／功能**未受影響**（抽 1 位，不經橋接）。結果：待填。Owner 風險接受。

## 6. uid 170／237／297 檢查（D17；Owner 於上線前決定）

| uid | AICC | TM | 檢查 | Owner 決定（授予 TM 講師角色／排除） | 結果 |
|-----|------|----|------|--------------------------------------|------|
| 170（ldap） | 有講師角色 | 無 | 兩站帳號、關聯、歷史仍在；未被自動授予 TM 講師角色；其他合法角色仍在 | 排除。Owner 說明：admin 管理帳號，非正式講師 | 決定已記錄。帳號／角色／橋接拒絕之實機檢查未回報，Owner 風險接受 |
| 237（manual） | 同上 | 同上 | 同上 | 排除。Owner 說明：admin 管理帳號，非正式講師 | 決定已記錄。帳號／角色／橋接拒絕之實機檢查未回報，Owner 風險接受 |
| 297（ldap） | 同上 | 同上 | 同上 | 排除。Owner 說明：admin 管理帳號，非正式講師 | 決定已記錄。帳號／角色／橋接拒絕之實機檢查未回報，Owner 風險接受 |

啟用橋接後：未決定者不得獲得 TM 講師功能（嘗試登入 AICC／SSO 應被拒，原因為 not entitled／pending）。

## 7. Cron 每分鐘（D18 前置）

1. 檢查 TM 與 AICC 的實際 cron 排程為**每分鐘**（`* * * * *`，以 Owner 的系統設定為準）。
2. 站台管理 → 伺服器 → 排程工作 → 確認橋接相關工作有近期「上次執行」時間，且無持續失敗。
3. 以 Admin 對一位**測試**整合講師更改 Username（僅限測試帳號）→ 約 1 分鐘內確認已還原（**不得視為絕對保證**；記錄實際秒數）。
4. 暫停 cron 數分鐘 → 確認有可追蹤的延遲／失敗紀錄 → 恢復 cron。

| 項 | 結果 |
|----|------|
| 兩站 cron＝每分鐘 | 待填。Owner 風險接受 |
| 還原實測秒數（僅記錄） | 待填。Owner 風險接受 |
| cron 停止／延遲可追蹤 | 待填。Owner 風險接受 |
| 還原失敗不覆蓋他人帳號且有日誌 | 待填。Owner 風險接受 |

## 8. Token／Web Service（D19）

> D19 原核准：橋接 ON→OFF 僅撤銷依賴橋接的講師 WS token。Owner 其後暫停自動撤銷開發，要求先確認 AICC 功能是否依賴 Moodle Web Service。在 Owner 決定前，下列兩案擇一執行；結果欄待填。Agent 不得代填，也不得代為更改正式設定。

**案 A — Owner 決定關閉 AICC Web Service 總開關**

1. 確認正式 AICC 沒有仍需 REST／token 的外部消費者（含 Attendance／Quickmail／其他服務）。
2. 站台管理 → 伺服器 → Web services → 關閉啟用（總開關）。
3. 確認檢定登入、出席、郵件、橋接仍可用。既有 token 列可仍在資料表中，但總開關關閉時無法呼叫。

**案 B — Owner 決定維持總開關開啟，並恢復 D19 撤銷**

1. 橋接 ON 狀態下，確認測試講師持有依賴橋接的 WS token。
2. 同時留一個**非橋接**／其他使用者的 token 作對照。
3. 將橋接 ON → **OFF**。
4. 重新檢視 token 清單：依賴橋接的講師 token 已撤銷；其他 token 不受影響。

| 項 | 結果 |
|----|------|
| Owner 選擇（案 A 或案 B） | Owner 決定維持目前正式站 Web Service 設定，不恢復 Token 撤銷開發。不改選案 A 或案 B |
| 依所選方案之檢查完成 | 未執行。Owner 風險接受 |
| 非橋接／其他使用者之必要功能未被誤傷 | 未另做檢查。Owner 風險接受。Agent 未改正式設定 |

## 9. 回滾

1. **先**將兩站橋接開關改 OFF（保留關聯；**不**恢復舊本機密碼；不自動解綁）。
2. 確認 OFF 後依第 8 節 Owner 所選 D19 方案處理 token／Web Service；TM 原生登入／改密不受影響。
3. 需降版時：**還原備份**；**勿手動刪表**。
4. 記錄回滾原因與時間；不貼任何密鑰或密碼。

---

簽核（Owner）：`核准結案並維持現有啟用狀態`　日期：`2026-12-16`
本簽核不是「所有測試均已通過」。未測項見上表 Owner 風險接受，細節以 `P8_CLOSURE.md` 為準。
