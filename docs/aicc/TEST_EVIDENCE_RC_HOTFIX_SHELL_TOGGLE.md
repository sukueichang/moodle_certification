# 測試證據 — RC Hotfix Sidebar 收合（0.18.1-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.18.1-AICC`（`2026120818`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| 缺陷 | BUG-20261208-AICC-04 |

## 根因

共用 `dashboard_shell.js` 以 `getElementById` 對 toggle 做一次性綁定；首頁嵌入會搬移 DOM，且腳本可能被 `requires->js` 與 home `<script>` 重複載入，導致**首次 paint** 的 click 未掛在最終節點。切換頁面後重新執行綁定才恢復。

## 修復（共用層）

- Document capture 事件委派（`.aicc-shell__toggle`）
- `window.AICC_DASH_SHELL` 單例＋`refresh()`（防重複 init）
- `MutationObserver`＋home place／`js_init_code` 後 refresh
- Toggle 使用 `.aicc-shell__toggle-label` 更新文字

## 工程測試

| 套件 | 結果 |
|------|------|
| `php tools/aicc_shell_toggle_regression.php` | Pass |
| `php tools/aicc_p7_full_site_regression.php` | Pass（含本 hotfix 巢狀） |
| P4 icon／P5 role／P6 settings | Pass（未退化） |

## PENDING_SITE

| ID | 項目 |
|----|------|
| PS-T1 | 任意頁首次載入即可收合／展開連續操作 |
| PS-T2 | 跨頁＋重新整理保留 localStorage 狀態 |
| PS-T3 | Admin／講師／學員／審核；桌面／手機 |

## ZIP 策略

此後測站僅維護單一檔：`dist/aicc/local_tm_certification_AICC_UI-test-RC.zip`（每次覆寫更新；舊 UI-test ZIP 已刪除）。
