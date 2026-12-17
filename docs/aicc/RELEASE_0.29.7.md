# 0.29.7-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：開發完成，等待 Owner 實機驗收。未 Commit、未 Push、未 Merge。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.7-AICC` |
| Moodle version id | `2026121706` |
| 基準 | `0.29.6-AICC`（`2026121705`） |
| Feature branch | `feature/aicc-dashboard-admin-stats` |

## 範圍

Admin Dashboard 直接移除「資格正常」統計卡，不新增替代卡。

- 保留「累計講師人數」及其既有時間篩選。
- 保留「即將到期」與「已到期」。
- 即將到期卡仍顯示「講師資格將於90天內到期」。
- 兩張資格管理卡維持即時狀態，不受時間篩選影響。
- 卡片依既有 `aicc-stat-grid` 重新排列，不留空白占位。
- 底層資格正常判定、講師管理搜尋、明細與 Excel 保留。
- 不改統一資格有效期限、展延機制、統計公式及授課權限。

## 測試

本機執行環境：PHP 8.3.30。

| 檢查 | 結果 |
|------|------|
| `php tools/aicc_admin_cards_0297_test.php` | ALL PASS |
| `php tools/aicc_instructor_qual_0296_test.php` | ALL PASS |
| `php tools/aicc_0295_static_check.php` | PASS |
| `php tools/aicc_admin_stats_0295_test.php` | PASS |
| 期間卡、圖表收合、日期篩選、cohort、R02／R03／R06 靜態檢查 | FAIL=0／PASS |
| 本機 harness 卡片畫面 | 資格正常卡已移除。桌面 4 欄、平板 2 欄、手機 1 欄間距維持 16px。即將到期卡仍顯示 90 天說明 |

Moodle 實機與 PHP 7.2.24 runtime：NOT VERIFIED。

## 安裝包

| 項目 | 值 |
|------|-----|
| 路徑 | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc-period-filter\dist\aicc\local_tm_certification_AICC_v0.29.7_20261217.zip` |
| 大小 | 4,141,072 bytes |
| SHA-256 | `6B903CB9305159BDF84AABCD35D5A70AB3C53F4797107FED74E6DFAF8CF9C3BE` |
| 內部路徑含 `\` | 0 |
| 與工作區外掛位元組 | 196/196 一致 |

## 不做

- 不 Commit、不 Push、不 Merge。
- 不操作 VM、正式站、正式資料庫。
- 不改 Moodle Core、Theme。
