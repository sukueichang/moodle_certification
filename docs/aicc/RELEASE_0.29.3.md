# 0.29.3-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：已併入 `0.29.4-AICC` 正式收版。當時 Moodle 實機畫面維持 NOT VERIFIED，不改寫成測試 PASS。正式安裝包以 0.29.4 ZIP 為準。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.3-AICC` |
| Moodle version id | `2026121702` |
| 基準 | `feature/aicc-dashboard-period-filter`＠`bf1b05b`／`0.29.2-AICC` |
| Feature branch | `feature/aicc-dashboard-period-filter` |
| ZIP | `dist/aicc/local_tm_certification_AICC_v0.29.3_20261217.zip` |
| ZIP 大小 | 4,132,381 bytes |
| SHA-256 | `96060E538186D5D43D105BA82BABE12142D02AFB7224E7E96428D689F1F564BE` |
| ZIP 反斜線路徑 | 0 |

## 修正

- R01：Admin 檢定儀表板、講師檢定儀表板、講師我的開課圖表標題由「每月應考人次」改為「檢定應考人次」。只改語系字串，不改圖表呈現、首次應考、月份分組或統計公式。
- R02：共用 `dashboard_date_filter` 新增「特定年度」。選項為全部、本年、本月、本週、特定年度、特定月份、自訂區間。
- 特定年度下拉依全站場次、證書與完成測驗的最早年度至目前年度動態產生，最新年在上。區間為該年 1 月 1 日至 12 月 31 日。
- 四張共用統計卡、圖表、場次清單、明細與 Excel 沿用既有期間參數。我的開課與管理列表搜尋保留 `aicc_year`。
- 首次應考、等級去重、跨年通過歸戶、期間通過率公式與角色權限未改。
- Admin 額外管理卡未改計算規格。

## 本機測試

- `php tools/aicc_dashboard_date_filter_test.php`：FAIL=0
- `php tools/aicc_r02_cohort_test.php`：FAIL=0
- `php tools/aicc_dashboard_period_cards_static_check.php`：FAIL=0
- `php tools/aicc_r02_r03_r06_static_check.php`：PASS
- Moodle 實機畫面：NOT VERIFIED（本輪未授權 VM）

## 隔離

未改 Moodle Core／Theme。不合併 `master`、`site-a/main` 或 `auth/main`。
