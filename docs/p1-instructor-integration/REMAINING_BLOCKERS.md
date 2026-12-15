# 剩餘阻擋／Owner 操作項

> 已定案業務（D1～D14）**不再**請 Owner 重選。僅列操作或技術／合規阻擋。

| ID | 項目 | 狀態／需要 |
|----|------|------------|
| O1～O4 | Stage-1 盤點／mig_map 成因 | **完成／已接受** |
| O5 | Stage-2 Round-1 | **完成** → `STAGE2_RECONCILE_ROUND1.md` |
| O6 | Stage-2 Round-2 | **完成** → `STAGE2_RECONCILE_ROUND2.md`（角色不對稱 3 人；無身分衝突） |
| C1 | Username 寫入後還原 ≠ 規格「禁止變更」 | **合規殘留**；完整符合需另案（Core／lock） |
| C2 | AICC 掛站時母站改密控制 | **約束已寫**；未實作驗證 → 不可稱符合 |
| T1 | AICC CSV 改密是否繞過 auth | P3 前隔離實測 |
| T2 | auth 外掛執行期 | P3 實作後 |
| T3 | LDAP／SAML2 講師帳密驗收範圍 | Stage-2 auth 分布後界定 |
| L2 | lastcronstart 空白 | 不逕判 Cron 異常 |
| L3 | setup.php chdir | 先 `cd /tmp`；不改正式權限 |

**無**新業務決策請求。**未授權** P2。  
