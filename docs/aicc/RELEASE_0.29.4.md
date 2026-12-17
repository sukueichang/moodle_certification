# 0.29.4-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：已結案。Owner 已完成實機操作驗收，確認展開／收合功能及 UX 動畫流暢。已合併 `aicc/main` 並建立 Annotated Tag `aicc-v0.29.4`。結案不重包 ZIP、不改已驗收產品程式、不操作 VM／正式站。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.4-AICC` |
| Moodle version id | `2026121703` |
| 基準 | `feature/aicc-dashboard-period-filter` 上的 `0.29.3-AICC` |
| Feature branch | `feature/aicc-dashboard-period-filter` |
| PR | [#17](https://github.com/sukueichang/moodle_certification/pull/17) |
| 產品 Commit | `3b3a37acb08601f91143a064b48d5aca06e33470` |
| 合併目標 | `aicc/main` |
| 合併 Commit | `3effdfccfe0731bfbb02e3d9fccb3b7c629b0223` |
| Release Tag | `aicc-v0.29.4` |
| Tag 指向 | `3effdfccfe0731bfbb02e3d9fccb3b7c629b0223` |
| ZIP 與合併後外掛 | 194/194 位元組一致 |
| ZIP | `dist/aicc/local_tm_certification_AICC_v0.29.4_20261217.zip` |
| ZIP 大小 | 4,135,761 bytes |
| SHA-256 | `E2263E61CCACC765492D7FDC3248D3F05100F5EBC01C87B0B0ACEE665E47C00F` |
| ZIP 反斜線路徑 | 0 |
| ZIP 根目錄 | `local_tm_certification` |
| ZIP 與工作區外掛 | 194/194 位元組一致 |
| 是否重新打包 | 否 |

## 修正

- Admin 檢定儀表板、講師檢定儀表板、講師我的開課共用「檢定應考人次」展開／收合。
- 超過 5 筆時預設只顯示前 5 筆。5 筆以下不顯示按鈕。
- 按鈕文案為「顯示更多」／「收合」，置中、淺色底、細邊框、圓角，右側 Chevron。
- 高度動畫 480ms。額外列淡入／位移，逐列延遲 22ms，累積延遲上限 220ms。
- 展開／收合不重算長條比例，也不重播前 5 筆長條動畫。
- 切換時間篩選會重新載入頁面，因此回到預設收合。
- 月份排序、統計公式、資料來源、資料庫結構未改。
- Admin 額外管理卡未改。

## 本機測試

- `php tools/aicc_stat_monthly_fold_test.php`：FAIL=0
- `php tools/aicc_stat_monthly_fold_static_check.php`：FAIL=0
- `php tools/aicc_dashboard_date_filter_test.php`：FAIL=0
- `php tools/aicc_r02_cohort_test.php`：FAIL=0
- `php tools/aicc_dashboard_period_cards_static_check.php`：FAIL=0
- `php tools/aicc_r02_r03_r06_static_check.php`：PASS
- 瀏覽器 harness UI/UX 審查：見 `docs/aicc/UIUX_REVIEW_0.29.4.md`
- Owner 實機操作驗收：展開／收合功能及 UX 動畫流暢
- 未列入 Owner 本次確認、且先前標記的未測項：維持 NOT VERIFIED，不改寫為 PASS

## 隔離

未改 Moodle Core／Theme。不合併 `master`、`site-a/main` 或 `auth/main`。
