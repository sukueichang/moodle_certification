# AICC P1 — C0～C7 實際完成狀態

判定標準：**規格確認**／**程式實作**／**自主工程驗收**／**測站整合**／**跨 Agent 整合** 分開標記。  
**目前不是正式驗收完成。**

| Phase | 規格 | 程式 | 自主驗收 | 測站整合 | 備註 |
|-------|------|------|----------|----------|------|
| C0 | Done | N/A | Done | N/A | 隔離分支已建立並將 push |
| C1 | Done | Done | Partial→CLI ready | PENDING_SITE | site CLI 覆蓋唯一／繞過／ACL 核心 |
| C2 | Done | Done | Partial→CLI ready | PENDING_SITE | 補登匹配 CLI；UI 上傳半自動 |
| C3 | Done | Done | Partial | PENDING_SITE | API 預設關閉 |
| C4 | Done | Done | Partial→CLI ready | PENDING_SITE | CAPTCHA CLI；頻率半自動 |
| C5 | Done | Done | Done Proposed | Pending Grok | 0.13.4 契約補強（resetToken／sesskey／HTTP）可轉交 |
| C6 | Checklist | CLI+docs | Local PASS | PENDING_SITE | 見 `C6_SITE_ACCEPTANCE_CHECKLIST.md`；郵件隔離見 INSTALL |
| C7 | Done | Done | RC ZIP | Pending install | Tag `aicc-v0.13.4-rc1`（保留 0.13.3-rc1/rc2） |
| C8 | Spec | N/A | Blocked | Blocked | 等 Grok 確認契約 |

詳細 Tag：`TAG_AND_RELEASE_STRATEGY.md`  
安裝回滾：`INSTALL_AND_ROLLBACK.md`  
測站指令：`SITE_ACCEPTANCE_RUNBOOK.md`  
