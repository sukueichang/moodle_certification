# 0.29.2-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：已併入 `0.29.4-AICC` 正式收版。當時 Moodle 實機畫面維持 NOT VERIFIED，不改寫成測試 PASS。正式安裝包以 0.29.4 ZIP 為準。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.2-AICC` |
| Moodle version id | `2026121701` |
| 基準 | `origin/aicc/main`＠`690d369`／`0.29.1-AICC` |
| Feature branch | `feature/aicc-dashboard-period-filter` |
| ZIP | `dist/aicc/local_tm_certification_AICC_v0.29.2_20261217.zip` |
| ZIP 大小 | 4,131,389 bytes |
| SHA-256 | `E311DB2FCD53A42E69BF2547AE7707D9C2294FE655A36D590F83ADCFE6425E2C` |
| ZIP 反斜線路徑 | 0 |

## 修正

- 講師全站 Dashboard 與 Admin 共用四張卡跟隨時間篩選。
- 「全部」仍顯示全歷史，並保留累積名稱；其他期間改用檢定場次／檢定人次／通過人次，通過率仍標期間通過率。
- Admin 共用明細與 Excel 同步套用目前期間。
- 我的開課維持個人期間卡；下方搜尋表單保留目前時間篩選。
- 首次應考、等級去重、跨年通過歸戶、期間通過率公式未改。
- Admin 額外管理卡未改計算，提案見 `docs/aicc/ADMIN_DASHBOARD_PERIOD_CARDS_PROPOSAL.md`。

## 本機測試

- `php tools/aicc_dashboard_date_filter_test.php`：FAIL=0
- `php tools/aicc_r02_cohort_test.php`：FAIL=0
- `php tools/aicc_dashboard_period_cards_static_check.php`：FAIL=0
- `php tools/aicc_r02_r03_r06_static_check.php`：PASS
- Moodle 實機畫面：NOT VERIFIED（本輪未授權 VM）

## 隔離

未改 Moodle Core／Theme。不合併 `master`、`site-a/main` 或 `auth/main`。
