# R02 開發基準與版本相依性

> 日期：2026-12-16  
> 工作樹：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02`  
> 分支：`feature/aicc-r02-dashboard-phase1`

## 基準

| 項目 | 值 |
|---|---|
| 舊 P0 基準 | `df982df` / `aicc-v0.25.0` / `0.25.0-AICC` / worktree `aicc-0260` |
| 本次開發基準 | `origin/aicc/main` = `8ea8f78` |
| Tag | `aicc-v0.27.5` 指向同一 commit |
| 基準外掛版本 | `0.27.5-AICC` / Moodle `2026121606` |
| 本次目標版本 | `0.28.0-AICC` / Moodle `2026121610` |

## 密碼同步收版

- Owner 已於 2026-12-16 結案 P8。AICC 產品 commit `ea26594`，合併 commit `8ea8f78`。
- 正式包：`dist/release/aicc-0.27.5-AICC/`。本次不覆蓋、不重打該目錄。
- `auth_tm_instructor` `0.1.2-AICC` 維持 `auth/main`，本次不修改。
- 未合併產品線：`site-a/main`、`auth/main`、docs 主線。

## 為何新建工作樹

`aicc-0260` 停在過期 `df982df`，無法作為 0.27.5 之後的開發基準。已保留該工作樹與全部 P0 成果，並複製到本工作樹 `artifacts/aicc-admin-dashboard-p0/`。未執行 reset／clean／刪除 worktree。

## 舊規格狀態

舊七頁籤 Admin Dashboard、50 項指標與 P0 Prototype **已被 R02 取代**，僅作歷史紀錄。第二階段 Admin（R02-06／R02-07／P4–P7）**未開始**。
