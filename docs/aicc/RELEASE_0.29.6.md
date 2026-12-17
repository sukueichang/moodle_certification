# 0.29.6-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：開發完成，等待 Owner 實機驗收。未 Commit、未 Push、未 Merge。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.6-AICC` |
| Moodle version id | `2026121705` |
| 基準 | 延續 `feature/aicc-dashboard-admin-stats` 上未提交的 `0.29.5-AICC` |
| 遠端主線 | `origin/aicc/main` `720f42fd6cd05257666591e808d24de54b1356c9` |
| Feature branch | `feature/aicc-dashboard-admin-stats` |
| 前一開發版 | `0.29.5-AICC`（`2026121704`） |

## 完成狀態

| 項目 | 狀態 |
|------|------|
| R05 統一講師資格有效期限 | 已實作。本機純函式與靜態檢查通過。Moodle 實機 NOT VERIFIED |
| R06 未指派講師場次 | 結案，只做回歸。保留 `instructorid <> 0`。本機回歸通過。Moodle 實機 NOT VERIFIED |
| 0.29.5 其餘功能 | 保留。R03～R10 本機回歸通過。Moodle 實機 NOT VERIFIED |
| PHP 7.2.24 | 程式碼未使用本次檢查到的 PHP 8 專用語法。本機執行環境是 PHP 8.3.30。PHP 7.2 runtime NOT VERIFIED |
| Commit／Push／Merge | 未執行 |

## R05 資格定義

每位講師只有一個統一有效期限。

- 效期月數取最高已取得等級。等級順序：初級、中級、高級。預設各 12 個月，沿用既有 `instructor_validity_months_{level}`。
- 起算日仍取取得證書日、展延日的較晚者。授課自動延長開啟時，再與符合既有條件的最後授課日取較晚者。
- 取得更高等級時，效期改用新等級月數，並以本次輸入的取得日或展延日重新計算。
- 低等級不再獨立計算有效期限。已授權等級共用同一狀態與到期時間。未授權等級維持 pending，且不可授該等級課。
- 缺少取得日與展延日時維持 pending。不補造日期，也不用存檔當天代替取得日。
- 等級有效條件維持 `now < expiresat`。到期當下已到期。
- 到期時間剛好等於現在加 90 天 → 即將到期。再晚 1 秒 → 資格正常。
- 三張卡互斥。只有即將到期卡顯示「講師資格將於90天內到期」。
- 資格狀態不受 Dashboard 時間篩選影響。
- pending 權限政策未改。開課與申請閘門仍只擋已到期。

Owner 案例：初級原最後有效日為 2026-12-30。2026-12-15 取得中級，中級 12 個月。統一效期的最後有效日為 2027-12-14。程式到期時間是 2027-12-15 00:00。既有畫面仍顯示這個到期時間的日期，因此畫面上的日期會是 2027-12-15。有效期間本身到 2027-12-14 結束。

共用判定服務：

- 講師儀表板右上角：`get_instructor_certificate_status()`
- 講師我的證書：`get_instructor_levels_status()`
- 講師新增檢定場次：`get_instructor_level_status()`
- Admin 講師管理、資格展延：同一組日期欄位與共用狀態
- Admin Dashboard 資格統計、明細、匯出：`instructor_qual()`／`get_instructor_certificate_status()`

## 歷史資料限制

- 讀取路徑不虛構取得日。沒有授權等級，或沒有取得日、展延日、符合條件的最後授課日時，維持 pending。
- 既有多等級講師沿用已儲存的共用取得日與展延日，再用目前最高等級月數重算。程式不從 `instlvl.timecreated` 回推當時晉升日。
- 若歷史資料沒有較晚的取得日或展延日，統一效期仍從既有共用日期起算。這可能比回推晉升日更早到期。
- Admin 晉升時，表單會帶出舊的取得日與展延日。若只勾選更高等級、不改日期，月數會改用新最高等級，起算日仍是舊的共用日期。Owner 案例要出現 2027-12-14，Admin 必須把本次取得日或展延日輸入為 2026-12-15。

## R06

結案。

- 保留 `instructorid <> 0`。
- 未指派講師的歷史或異常場次不納入正式檢定場次統計。
- 維持 0.29.5 的場次統計、卡片、明細與匯出。
- 管理清單仍可查看未指派講師的歷史場次。
- 不改歷史資料，也不改開課驗證。正常新增與編輯仍要求講師。

## 獨立程式審查

第一次審查找到 High：Admin 授權存檔會把共用起算日改成存檔當天。已改為只保存本次輸入的取得日或展延日。

複審結論：該 High 已修正。複審當時沒有新的 High 必須修正項。Moodle 實機與 PHP 7.2 runtime 仍 NOT VERIFIED。

保留給 Owner 實機確認：

1. 晉升時必須改輸入本次取得日或展延日，效期才會從該日起算。
2. 畫面上的期限日期是到期瞬間日期，不是最後有效日。

## 本機測試

執行環境：PHP 8.3.30。以下在修正存檔日期後重跑。

| 檢查 | 結果 |
|------|------|
| `php -l` 變更的 PHP | PASS |
| `php tools/aicc_instructor_qual_0296_test.php` | ALL PASS |
| `php tools/aicc_0295_static_check.php` | PASS |
| `php tools/aicc_admin_stats_0295_test.php` | PASS |
| `php tools/aicc_dashboard_period_cards_static_check.php` | FAIL=0 |
| `php tools/aicc_stat_monthly_fold_static_check.php` | FAIL=0 |
| `php tools/aicc_stat_monthly_fold_test.php` | FAIL=0 |
| `php tools/aicc_dashboard_date_filter_test.php` | FAIL=0 |
| `php tools/aicc_r02_cohort_test.php` | FAIL=0 |
| `php tools/aicc_r02_r03_r06_static_check.php` | PASS，exit 0 |

資格測試涵蓋最高等級、Owner 案例最後有效日與到期瞬間、首次授予、晉升輸入日期、較晚存檔、空白日期、手動展延、授課較晚者、90 天邊界、缺少日期維持 pending、共用服務與 R06 防禦條件。

未跑、不得標示通過：

- PHP 7.2.24 runtime
- Moodle 實機畫面、存檔、Dashboard、開課閘門、Excel
- VM、正式站、正式資料庫

先前舊回歸若因版本釘選、ZipArchive 或 PHP 8.3 Moodle QA handler 失敗，仍不計入本次通過。

## 安裝包

| 項目 | 值 |
|------|-----|
| 路徑 | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc-period-filter\dist\aicc\local_tm_certification_AICC_v0.29.6_20261217.zip` |
| 大小 | 4,141,133 bytes |
| SHA-256 | `1BF9CDF99ECE7B4855B891F7F0AE2FD383826891D1DF0C667C923817E814CCAB` |
| 內部路徑含 `\` | 0 |
| 根目錄 | `local_tm_certification` |
| 與工作區外掛位元組 | 196/196 一致 |

## 不做

- 不 Commit、不 Push、不 Merge。
- 不操作 VM、正式站、正式資料庫。
- 不改 Moodle Core、Theme。
- 不擴充其他資格管理需求。
- 不改 pending 既有權限政策。
