# AICC 範圍與版本隔離

> Owner 強制：本線僅服務 **AICC 檢定站**；不得影響原始 Moodle 檢定站正式營運。

## 基準（原始檢定站）

| 項目 | 值 |
|------|-----|
| 基準 Commit | `87658b2`（Document handoff entry points…） |
| 基準外掛版本 | `0.12.10`（`2026090100`） |
| 原始開發分支 | `feature/certification-0.8.9`（追蹤 `origin`） |
| `master` | 仍為 `0.1.1` scaffold，非正式發布線 |
| 暫存 WIP | `stash@{0}`：原始站 autoenrol `0.12.11` 修正（**未**帶入 AICC 線） |

## AICC Git 主線

| 分支 | 用途 |
|------|------|
| `aicc/main` | AICC 長期維護分支（自基準 `87658b2` 建立） |
| `feature/aicc-p1-account-management` | 本次 P1 功能開發 |

規則：

- AICC 功能**只**合併進 `aicc/main`。
- **不得**合併進 `master`／`feature/certification-0.8.9` 或其他原始站發布線。
- **不得**覆寫／刪除原始站 Release／Tag。

## 外掛版本（AICC）

- `component` 維持 `local_tm_certification`（資料表／能力相容）。
- `version.php` 的 `release` **必須**含 `AICC` 標示。
- Moodle `version` 整數須大於基準 `2026090100`，以觸發 upgrade。
- 目前工作樹：`release = 0.13.1-AICC`，`version = 2026120701`（含 C1 表結構 `2026120700`＋C2 savepoint）。

## ZIP 輸出隔離

| 項目 | 路徑／規則 |
|------|------------|
| 輸出目錄 | `dist/aicc/`（**不要**寫入 repo 根既有 moodle53 zip） |
| 檔名 | `local_tm_certification_AICC_v{版本號}_{YYYYMMDD}.zip` |
| ZIP 內部根 | 必須為 `local_tm_certification/` |
| 打包工具 | **僅** `tar.exe`（內部路徑 `/`） |

## 部署隔離

- 允許：AICC **獨立測試站**（Owner 核准後）。
- 禁止：原始檢定站、AICC 正式站（除非 Owner 另行授權）。
- Theme／登入頁由 VM 上 Grok GM 負責；本線**不修改** AICC Theme。

## 交付清單（每次發布必填）

1. 適用站台：AICC  
2. Git 分支  
3. Commit SHA  
4. 外掛版本（release + version）  
5. ZIP 完整檔名  
6. ZIP 完整儲存路徑  
7. ZIP SHA-256  
8. 適用 Moodle／PHP（目標 3.10.4／7.2.24）  
9. 原始檢定站版本是否維持不變  
10. 誤部署風險說明  
