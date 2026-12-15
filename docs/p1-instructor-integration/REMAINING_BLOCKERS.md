# 剩餘阻擋／Owner 操作項

> 已定案業務（D1～D14）**不再**請 Owner 重選。僅列操作或新技術阻擋。

| ID | 項目 | 狀態／需要 |
|----|------|------------|
| O1 | 正式站 Stage-1 盤點 | **完成**（2026-12-15）→ `PRODUCTION_INVENTORY_RESULTS.md` |
| O2 | 確認正式 wwwroot 與 HTTPS | **完成** |
| O3 | 確認正式 LDAP／WS／自製登入實況 | **完成**（ldap 啟用；WS 開；AICC 自製 login URL 確認） |
| O4 | mig_map 覆蓋率成因 | **文件結案** → `MIG_MAP_COVERAGE_ANALYSIS.md`；整合種子策略已約束 |
| O5 | Stage-2：講師 auth／跨站對帳／重複 email 是否涉講師 | **待 Owner** 執行 `STAGE2_INVENTORY_COMMANDS.md`（貼 Terminal；勿上傳新 PHP） |
| T1 | AICC CSV 改密是否繞過 auth | P3 前隔離實測 |
| T2 | auth 外掛執行期 T1～T10 | P3 實作後 |
| T3 | LDAP／SAML2 講師帳密委派範圍 | Stage-2 人數後定；Ticket SSO 不依賴本機密碼 |
| L1 | Username 還原可能短暫「假成功」 | 已知限制；若要求零假成功需另案 |
| L2 | lastcronstart 空白 | **不**逕判 Cron 異常（任務已有 lastrun／nextrun） |
| L3 | setup.php chdir Permission denied | 已知；指令先 `cd /tmp`，**不**改正式目錄權限 |

**無**新的業務規格決策請求。**未授權** P2 功能開發。  
