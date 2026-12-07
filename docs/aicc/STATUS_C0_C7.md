# AICC P1 — C0～C7 實際完成狀態

判定標準：**規格確認**／**程式實作**／**自主工程驗收**／**測站整合**／**跨 Agent 整合** 分開標記。  
文件完成 ≠ 功能完成。

| Phase | 規格 | 程式 | 自主驗收 | 測站整合 | 備註 |
|-------|------|------|----------|----------|------|
| C0 盤點／矩陣／隔離 | Done | N/A | Done | N/A | `docs/aicc/*`；分支 `aicc/main`＋feature |
| C1 身分證欄位／驗證／唯一／ACL／稽核 | Done | Done | Partial | Pending | CLI 格式／遮蔽通過；DB／並行／ACL 需測站 |
| C2 補登／CSV／缺漏統計 | Done | Done | Partial | Pending | 解析／狀態機已實作；上傳確認需測站 |
| C3 帳號查詢／證書／密碼復原後端 | Done | Done | Partial | Pending | API 已落地；預設關閉；需測站＋合成資料 |
| C4 CAPTCHA／頻率／後台 | Done | Done | Partial | Pending | 邏輯已寫；CAPTCHA GD／頻率需測站 |
| C5 API Contract | Done | Done | Done | Pending Grok | **Proposed** 由 Cursor 產出，待 Owner 轉交 Grok |
| C6 完整工程／安全驗收 | Done checklist | N/A | Partial | Pending | 見 `tools/aicc_p1_acceptance_test.php` |
| C7 AICC ZIP／部署說明 | Done | Done | Done | Pending install | `dist/aicc/` 隔離輸出 |
| C8 前後端整合 | Spec | N/A | Blocked | Blocked | 依賴 Grok 確認契約（不擋本線交付） |

## 本線已補缺口（相對初版）

- 名冊單筆身分證編輯（講師範圍內可改、不可清；Admin 可清）
- CSV 公式注入中和（匯出）
- Proposed API Interface Contract（主動產出）
- 自主驗收腳本

## 仍需測站才 VERIFIED

- 外掛 upgrade／profile field 建立
- 講師／Admin／考生 ACL 實機
- 並行唯一性（DB unique）
- CAPTCHA 圖／過期／重用
- 公開查詢開關、頻率、日誌清理排程
- 密碼復原走原生郵件（測站可關外寄或捕信）
- 既有檢定功能回歸
