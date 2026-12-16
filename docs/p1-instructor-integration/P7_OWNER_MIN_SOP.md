# P7 — Owner 最小實機驗收 SOP（講師帳號橋接）

> **狀態：Owner 已授權進入 P7 人工安裝及實機驗收。NOT READY FOR PRODUCTION ENABLE。**
> 本文件**不**代表正式啟用通過。Agent 不操作 VM、正式資料庫或代為部署。整合開關維持預設 OFF，待必要檢查完成後再受控啟用測試。
> 所有「結果」欄皆**待填**；Agent 不得代填 PASS。無密鑰、無密碼、無個資（僅引用已公布 uid 170／237／297）。
> 規格：`FINAL_APPROVED_SPEC.md`（D1～D19）。範圍：`LDAP_SAML2_SCOPE.md`。啟用檢核：`GO_LIVE_CHECKLIST.md`。
> 安裝包／SHA-256／commit：以 `P6_DELIVERY.md` 為準（zip 不入 Git）。

結果欄請填：`PASS`／`FAIL`／`待實機驗證`（LDAP 無真實目錄前**只能**填「待實機驗證」，不得填 PASS 或 N/A）。

---

## 0. 前置

| # | 動作 | 結果 | 填寫人／日期 |
|---|------|------|--------------|
| 0.1 | 兩站完整備份（DB＋moodledata＋code）；記錄現行版本（TM `0.12.12`、AICC `0.26.9-AICC`；以當下實際為準） | 待填 | |
| 0.2 | 兩站皆 **HTTPS**；peer URL 互通 | 待填 | |
| 0.3 | 確認三個 zip 的 SHA-256 與 `P6_DELIVERY.md` 一致；zip 內 0 筆含 `\` 路徑 | 待填 | |

## 1. 安裝順序（嚴格）

1. **TM**：站台管理 → 外掛 → 安裝外掛 → 上傳 TM 版 `local_tm_certification` zip → 升級完成。
2. **AICC**：上傳 AICC 版 `local_tm_certification` zip → 升級完成。**此步完成前不得裝 auth。**
3. **AICC**：上傳 `auth_tm_instructor` zip → 升級完成。**不得**裝在 TM。
4. **勿裝錯站：** 兩個 `local_tm_certification` zip 同名，TM zip 只裝 TM，AICC zip 只裝 AICC。

| 項 | 結果 |
|----|------|
| 1～3 依序完成、無錯誤 | 待填 |

## 2. 認證方式與預設 OFF

1. 兩站：站台管理 → 外掛 → 認證 → 管理認證。
2. 確認 **`auth_enabled` 仍同時包含 `email` 與 `ldap`**（不得因安裝而移除；AICC 另需啟用 TM instructor account，且允許 `manual,tm_instructor`）。
3. **TM**：站台管理 → 外掛 → 本地外掛 → TM Certification → **Instructor account bridge** → 確認「Enable instructor account bridge」**預設未勾（OFF）**。  
   **AICC**：開啟 `/local/tm_certification/admin/settings_bridge.php`（頁名「講師帳號橋接（TM Online Training）」）→ 確認橋接開關**預設 OFF**。安裝外掛 ≠ 開啟整合。

| 項 | 結果 |
|----|------|
| auth_enabled 含 email＋ldap（兩站） | 待填 |
| 橋接預設 OFF（兩站） | 待填 |

## 3. 設定與連線測試（啟用前）

1. 兩站依 `P6_DELIVERY.md` §3.2 步驟 4 填 peer URL／共用密鑰／角色（密鑰只在後台輸入，不貼到任何文件或聊天）。
2. 兩站各按 **Connection test → Test connection**。
3. 兩邊皆成功後，**才**勾選 Enable 並儲存。

| 項 | 結果 |
|----|------|
| TM 連線測試 | 待填 |
| AICC 連線測試 | 待填 |
| 測試通過後才啟用 | 待填 |

## 4. manual／email 講師（各挑 1 位已授 TM 講師角色者）

| # | 案例 | 預期 | 結果 |
|---|------|------|------|
| 4.1 | AICC 登入頁以講師帳密登入 | 成功；AICC 密碼欄 `not cached` | 待填 |
| 4.2 | 錯誤密碼登入 | 失敗；無本機備援 | 待填 |
| 4.3 | TM 登入後於 AICC 按「講師登入」（SSO） | 成功；Ticket 重放被拒 | 待填 |
| 4.4 | AICC 改密（TM 正常時） | 成功；TM 新密可登入、舊密失效 | 待填 |
| 4.5 | TM 原生改密 | 成功；AICC 以 TM 最新密碼驗證通過 | 待填 |
| 4.6 | 忘記密碼（AICC UI） | 成功，更新的是 TM 密碼；公開回應不洩漏帳號是否存在 | 待填 |
| 4.7 | D15：暫時讓 AICC 不可達（Owner 自行決定方法）→ TM 自改密 | TM 改密成功；AICC 恢復後以 TM 最新密驗證 | 待填 |
| 4.8 | D15：暫時讓 TM 不可達 → AICC 講師改密 | 被拒絕；無佇列、無本機備援 | 待填 |

## 5. LDAP 講師（**待實機驗證**；需真實 LDAP 測試帳號，由 Owner 提供）

> 無真實 LDAP 時，下列各列**一律填「待實機驗證」**。不得填 PASS、不得填 N/A。不得修改 LDAP 伺服器或公司政策。LDAP 講師的改密／忘記密碼**不列入**本專項驗收（橋接一律拒絕並提示聯繫公司 MIS）。

| # | 點擊步驟 | 預期 | 結果 |
|---|----------|------|------|
| 5.1 | AICC 登入頁 → 輸入 LDAP 測試帳號／密碼 → 登入 | 成功（TM 驗目錄）；AICC 無本機密碼 | 待實機驗證 |
| 5.2 | 同帳號輸入錯誤密碼 → 登入 | 失敗；無本機 fallback | 待實機驗證 |
| 5.3 | 先登入 TM（LDAP）→ 開 AICC → 按「講師登入」 | SSO 成功；重放被拒 | 待實機驗證 |
| 5.4 | AICC 個人檔 → 嘗試改 First／Last name／Email | 遵守 LDAP 欄位鎖定（鎖定欄不可改） | 待實機驗證 |
| 5.5 | 目錄不可達時登入 | 營運性錯誤，**不**顯示「密碼錯誤」 | 待實機驗證 |
| 5.6 | 確認帳號 `auth` 未被轉成 manual；未產生本機備援密碼 | 成立 | 待實機驗證 |

saml2：**不在本版橋接範圍**；僅確認既有 SAML2 使用者在 TM 的登入／功能**未受影響**（抽 1 位，不經橋接）。結果：待填。

## 6. uid 170／237／297 檢查（D17；Owner 於上線前決定）

| uid | AICC | TM | 檢查 | Owner 決定（授予 TM 講師角色／排除） | 結果 |
|-----|------|----|------|--------------------------------------|------|
| 170（ldap） | 有講師角色 | 無 | 兩站帳號、關聯、歷史仍在；未被自動授予 TM 講師角色；其他合法角色仍在 | 待 Owner | 待填 |
| 237（manual） | 同上 | 同上 | 同上 | 待 Owner | 待填 |
| 297（ldap） | 同上 | 同上 | 同上 | 待 Owner | 待填 |

啟用橋接後：未決定者不得獲得 TM 講師功能（嘗試登入 AICC／SSO 應被拒，原因為 not entitled／pending）。

## 7. Cron 每分鐘（D18 前置）

1. 檢查 TM 與 AICC 的實際 cron 排程為**每分鐘**（`* * * * *`，以 Owner 的系統設定為準）。
2. 站台管理 → 伺服器 → 排程工作 → 確認橋接相關工作有近期「上次執行」時間，且無持續失敗。
3. 以 Admin 對一位**測試**整合講師更改 Username（僅限測試帳號）→ 約 1 分鐘內確認已還原（**不得視為絕對保證**；記錄實際秒數）。
4. 暫停 cron 數分鐘 → 確認有可追蹤的延遲／失敗紀錄 → 恢復 cron。

| 項 | 結果 |
|----|------|
| 兩站 cron＝每分鐘 | 待填 |
| 還原實測秒數（僅記錄） | 待填 |
| cron 停止／延遲可追蹤 | 待填 |
| 還原失敗不覆蓋他人帳號且有日誌 | 待填 |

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
| Owner 選擇（案 A 或案 B） | 待填 |
| 依所選方案之檢查完成 | 待填 |
| 非橋接／其他使用者之必要功能未被誤傷 | 待填 |

## 9. 回滾

1. **先**將兩站橋接開關改 OFF（保留關聯；**不**恢復舊本機密碼；不自動解綁）。
2. 確認 OFF 後依第 8 節 Owner 所選 D19 方案處理 token／Web Service；TM 原生登入／改密不受影響。
3. 需降版時：**還原備份**；**勿手動刪表**。
4. 記錄回滾原因與時間；不貼任何密鑰或密碼。

---

簽核（Owner）：`待填`　日期：`待填`
本 SOP 通過**不自動**等於可正式啟用；須另完成 `GO_LIVE_CHECKLIST.md`。
