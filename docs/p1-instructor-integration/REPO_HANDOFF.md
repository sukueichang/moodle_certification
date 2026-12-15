# Repository 維護與 Agent 交接計畫

---

## 1. 目錄約定

| 路徑 | 內容 |
|------|------|
| `docs/p1-instructor-integration/` | **規格／設計真理區**（本目錄） |
| `docs/p0-instructor-integration/` | P0 證據＋`P0-CLOSURE.md` |
| `tools/instructor_bridge_inventory/` | 唯讀盤點 |
| `local_tm_certification/` | 產品（兩線分支） |
| `auth_tm_instructor/` | 未來 auth（AICC） |
| `AGENTS.md` | 接手入口（須連到本目錄） |

---

## 2. 新 Agent 必讀順序

1. `AGENTS.md`  
2. `FINAL_APPROVED_SPEC.md`  
3. `PRODUCTION_INVENTORY_RESULTS.md` → `MIG_MAP_COVERAGE_ANALYSIS.md`  
4. `ARCHITECTURE.md` → `AUTH_DESIGN.md` → `SYNC_DESIGN.md` → `IDENTITY_DESIGN.md`  
5. `PASSWORD_USERNAME_CONTROL.md`／`API_CONTRACT_DRAFT.md`  
6. `TECH_VERIFICATION.md`／`STAGE2_INVENTORY_COMMANDS.md`／`DEV_PLAN_P2_P8.md`  
7. `P0-D2-Auth-Plugin-Verification.md`（入口證據）  

**合格標準（P8）：** 全新 Agent 不讀本聊天即可回答：密碼權威在哪、為何要 auth、S3 何時用、SSO 如何做、安裝包有幾個、為何 mig_map 不能代表全體講師、正式版號基準為何。

---

## 3. 版本追溯

每個發布記錄：外掛 `version.php`、Git Tag、Commit、ZIP SHA-256、dependencies。  
Windows 僅 `tar.exe`。  

---

## 4. 禁止進 Git

正式密鑰、密碼、hash、token、未去識別個資、盤點個資明細。  
統計報告可進 `docs/` 或內部 artifact；個資差異僅受控環境。  
