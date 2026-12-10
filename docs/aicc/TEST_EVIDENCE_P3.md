# 測試證據 — AICC UI Phase 3（0.15.0-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.15.0-AICC`（`2026120812`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| 前置 | P1–P2 人工驗收通過（`0.14.1`／`fddc782`） |

## 工程檢查

| 項目 | 結果 |
|------|------|
| PHP lint（dashboard_helper／my_certificates／my_result／checkin） | Pass |
| 業務邏輯／權限／enrol／rollcall／certificate API | **未改**（僅輸出層＋shell） |
| 外觀 tokens | 經 `appearance_manager`＋`.aicc-scope`／`.aicc-shell` |
| CSS 作用域 | `styles/student_pages.css` 限定於 `.aicc-shell` |
| 其他業務頁 | **未改** |

## 頁面驗收要點（Owner）

| 頁 | 操作 |
|----|------|
| U04 | 學員／講師開「我的證書」→ Shell＋空狀態或表格／下載鈕；改外觀主色後刷新仍生效 |
| U05 | 有名冊場次開成績 → 摘要卡＋分數列＋證書／返回；手機直向可讀 |
| U06 | 掃 QR／開 checkin URL → 各狀態（ready／already／not_roster／closed／bad_token）視覺；確認報到仍寫入原邏輯 |

## 回歸

- Dashboard 雙入口導覽仍可進 U04
- P1–P2 ZIP／V2 ZIP 未被覆蓋
