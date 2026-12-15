# P0 結案紀錄

| 項目 | 內容 |
|------|------|
| 結案日 | 2026-12-15 |
| 狀態 | **P0 結案**；業務規格移交 `docs/p1-instructor-integration/FINAL_APPROVED_SPEC.md` |
| 後續 | P1 設計／盤點／隔離驗證（**未**授權產品實作） |

---

## 1. P0 交付物（證據保留）

| 文件 | 結案後角色 |
|------|------------|
| `P0-Inventory.md` | 本機 Git／遷移證據 |
| `P0-Auth-Data-Flow.md` | 寫入路徑證據 |
| `P0-Requirement-Matrix.md` | 歷史對照（**業務以 FINAL_APPROVED_SPEC 為準**） |
| `P0-Architecture.md` | 早期構想；已被 P1 `ARCHITECTURE.md` 與 D1～D14 修正處覆蓋 |
| `P0-Risk-and-Blockers.md` | 風險證據 |
| `P0-Test-Matrix.md` | 延續至 P1 驗收矩陣 |
| `P0-Owner-Decisions.md` | 決策過程；**已定案項以 FINAL 為準** |
| `P0-D2-Auth-Plugin-Verification.md` | D2 技術證據（仍有效）；決策結果＝方案 **A** |

---

## 2. 必須修正的矛盾（已在 FINAL 解決）

| 舊表述 | 最終 |
|--------|------|
| R25／嚴格禁止母站原生個資在 peer 異常時寫入 | **D1 S3＋自動補同步**（密碼／Username 除外） |
| 建議 B1 nologin 可不新增 auth | **D2 採 A**；B0／B1 否決 |
| 以 hash 是否相同推斷密碼 | **禁止**（D3） |
| 功能關閉後可能恢復舊本機登入的模糊說法 | **停用不得恢復舊本機有效密碼** |
| 母站顯示名待確認 | **TM Online Training**（D5） |
| 撤權是否一律踢 session | **D8**：保留其他合法身分；有學員身分不因撤講師一律強制登出 |

---

## 3. 仍有效的技術證據（勿丟）

- Moodle 3.10.4：`/login/index.php` POST 先於 `alternateloginurl` redirect（本機 QA `D:\aicc-moodle-qa\moodle` 已核行號）。  
- `mig_map.sourceid`／`targetid` 可作初次配對種子，不可無條件信任。  
- AICC 自製個資頁姓名／Email 目前唯讀 → D6 僅對已整合講師解鎖。  
- 寫入後 event ≠ 寫入前阻擋（D14）。  

---

## 4. 衝突時優先序

1. `FINAL_APPROVED_SPEC.md`  
2. Owner 本回合授權書（D1～D14）  
3. P1 設計文件  
4. P0 歷史文件  
