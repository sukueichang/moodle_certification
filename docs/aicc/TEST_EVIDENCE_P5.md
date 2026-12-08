# 測試證據 — AICC UI Phase 5（0.17.0-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.17.0-AICC`（`2026120815`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| 前置 | P4 最終驗收 `0.16.1`／`7eac8f0` |

## 工程測試

| 項目 | 結果 |
|------|------|
| PHP lint（6 頁） | Pass |
| `php tools/aicc_p5_ui_static_regression.php` | Pass（shell／btn／gates／activekey） |
| `php tools/aicc_p4_icon_font_regression.php` | Pass（17／17；防重現 FA 圖示問題） |
| `php tools/aicc_p4_ui_static_regression.php` | Pass（P4 頁未回歸） |
| 靜態審查：account_query 隱私／site:config；migrate／backfill sesskey | Pass |
| 業務／API／個資邏輯 | **未改** |

## Owner 測站焦點

| 頁 | 重點 |
|----|------|
| U10 venues | 新增／列表／刪除 |
| U11 instructors | 效期＋等級儲存 |
| U12 assess | 項目編輯／停用／reseed |
| U21 legacy migrate | stepper、phase1／phase2 confirm |
| U22 account_query | 開關儲存；隱私 ack 仍強制 |
| U23 nationalid | 上傳→預覽→確認 stepper |

## 未開

Phase 6 設定中心整合。
