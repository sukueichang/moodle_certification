# 0.29.5-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：開發完成，等待 Owner 實機驗收。未 Commit、未 Push、未 Merge。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.5-AICC` |
| Moodle version id | `2026121704` |
| 基準 | `aicc/main`／`aicc-v0.29.4` |
| 基準 commit | `720f42fd6cd05257666591e808d24de54b1356c9` |
| Feature branch | `feature/aicc-dashboard-admin-stats` |
| 前一正式版 | `0.29.4-AICC`（`2026121703`） |

## 完成狀態

| 項目 | 狀態 |
|------|------|
| R03 累計學生／講師／考場 | 已實作，本機純函式與靜態檢查通過。Moodle 實機 NOT VERIFIED |
| R04 各縣市考場數 | 已實作，與累計考場同一 as-of 母體。Moodle 實機 NOT VERIFIED |
| R05 講師資格互斥分類 | 已實作。特殊案例見下方。Moodle 實機 NOT VERIFIED |
| R06 檢定場次定義與重複卡片 | 已實作。應考／通過公式未改。Moodle 實機 NOT VERIFIED |
| R07 瀏覽器分頁名稱 | 外掛可控制的 title 已改。Moodle 若仍附加站台短名稱，需 Owner 設定站台名稱 |
| R08 學員證書下載冗餘區塊 | 已移除整個卡片容器。本機 harness 已看畫面。Moodle 實機 NOT VERIFIED |
| R09 Admin AICC 專注模式 | 已實作。本機 harness 可看開關文案與恢復入口。Moodle 登入／權限流程 NOT VERIFIED |
| R10 左側 Panel 寬度 | 已用相同瀏覽器量測並統一 bounding box。Moodle 實機 NOT VERIFIED |

## 統計定義

### R03／R04

- 「全部」：全歷史累計。日期不明的資料仍留在全歷史母體。
- 其他期間：首次有效證據日期 `first_ts <= 期間結束日` 的累計。不是期間內新增數。
- 期間新增學生／講師／考場維持既有 `first_ts` 落在期間內的定義。
- 遷移／匯入日期不當作首次建立日。沿用既有 `kept_source_date()`。
- 有期間結束日且 `first_ts` 不明時，該筆不納入累計，並顯示限制說明。不虛構日期。
- 各縣市考場數使用同一 as-of 實體考場母體。空白縣市列入「未填縣市」。相同非空考場代碼合併；空白代碼不依名稱合併。
- 累計卡明細與 Excel 帶 `asof=1`。合格考場管理頁本身不預設 as-of，避免擋住考場維護。從累計考場卡進入後，搜尋與清除仍保留 `asof=1`。

### R05

沿用 `catalog_manager::get_instructor_certificate_status()`。

- 任一等級目前有效 → 整體有效。
- 整體有效且最早到期日 `<= now + 90 天` → 即將到期。
- 整體有效且不屬於即將到期 → 資格正常。
- 整體已到期 → 已到期。
- 無等級或待補資料 → pending，不進入三張卡。
- 沒有永久有效狀態。
- 等級有效條件維持 `now < expiresat`。到期當下該等級已到期。
- 到期時間剛好等於現在加 90 天 → 即將到期。再晚 1 秒 → 資格正常。
- 三張卡互斥。資格正常不再包含即將到期。
- 只有即將到期卡顯示「講師資格將於90天內到期」。
- 資格狀態不受 Dashboard 時間篩選影響。

需 Owner 確認、本次未改資格制度的案例：

1. 同一講師同時有仍有效等級與已到期等級時，整體仍算有效。既有彙總會取所有等級中最早的 `expiresat`，因此已到期等級的過去日期可能讓這位講師被分到「即將到期」。
2. 沒有永久有效資格。
3. 無資格或待補資料不進入三張資格卡。

### R06

- 檢定場次：所選期間內、已指派講師（`instructorid <> 0`）的全部場次，含尚未開始、進行中、已結束。
- Admin 與講師檢定儀表板為全站範圍。我的開課為個人範圍。
- 「全部」使用累積名稱；其他期間維持「檢定場次」。
- 應考人次、通過人次、通過率仍只使用已結束場次的既有有效應考規則。
- 未指派講師的場次不進入共用檢定場次，也不進入 Admin 未結束／已結束／各級別場次。場次管理清單仍顯示未指派場次，方便指派講師。從未結束／已結束卡進入時帶 `stats=1`，明細與匯出維持統計母體。
- 場次沒有獨立取消狀態。刪除後資料列不存在。
- 未結束判定沿用 `session_manager::is_ended()`，含到期自動結束。
- 已移除「期間新增場次」。「進行中場次」更名「未結束場次」。保留「已結束場次」與各級別場次數。
- 同一母體下：檢定場次 = 未結束場次 + 已結束場次。

## R07 站台名稱

外掛字串：

- zh_tw：`AICC檢定`
- zh_cn：`AICC检定`
- en：`AICC Certification`

登入頁 document title 已改用上述字串。AICC 殼層頁與首頁／My home 在 `before_http_headers` 改寫 title，因為 Boost 會在 head callback 與 body 注入之前輸出 `<title>`。若目前 title 是站台全名、短名稱、空白，或含 `TM Online Training`，改為上述字串。其他 AICC 頁仍沿用既有頁面 title。

Moodle 主題仍可能在分頁名稱後附加站台短名稱。外掛不改 `$CFG->sitename`，也不改母站、Core、Theme，也不用 JavaScript 覆寫 title。

若實機分頁仍出現 `TM Online Training`，請 Owner 只在 AICC 站台操作：

1. 網站管理 → 首頁 → 首頁設定。
2. 網站完整名稱改為目前語系對應的 `AICC檢定`／`AICC检定`／`AICC Certification`。
3. 若主題分頁使用短名稱，短名稱一併改成相同識別。
4. 不要在 TM Online Training 母站做這項變更。

## R09 最小安全方案

- 預設關閉。偏好鍵 `local_tm_certification_focusmode`，只寫入目前使用者。
- 只有 site admin 或 `user_can_manage()` 可切換。
- 切換走 `focus_mode.php`，必須登入且驗證 sesskey。
- 開啟後重用學員／講師的 `aicc-plugin-page` 隱藏原生導覽，以及既有 AICC shell。
- 不把 Admin 改成講師或學員，也不套用學員課程導向。
- `/admin/` 不是 AICC shell 頁，原生網站管理、外掛管理、升級流程維持可進入。
- 開啟後，AICC shell 帳號選單、頁首「恢復 Moodle 管理模式」，以及測驗／點名活動列，都可關閉專注模式。

Moodle 原生帳號下拉選單屬於 Theme／Core，本次不能加項目。Admin 在 AICC 頁面的帳號選單可切換。

## 測試

本機通過：

- `php tools/aicc_admin_stats_0295_test.php`
- `php tools/aicc_0295_static_check.php`
- `php tools/aicc_dashboard_period_cards_static_check.php`
- `php tools/aicc_stat_monthly_fold_static_check.php`
- `php tools/aicc_stat_monthly_fold_test.php`
- `php tools/aicc_dashboard_date_filter_test.php`
- `php tools/aicc_r02_cohort_test.php`
- `php tools/aicc_r02_r03_r06_static_check.php`
- `php tools/aicc_material_center_policy_test.php`

未當作本次通過：

- `aicc_p1_acceptance_test.php` 仍檢查舊 release `0.13.4-AICC`。
- `aicc_0233_regression_test.php`／`aicc_0234_regression_test.php` 仍檢查 `0.23.4-AICC`。
- `aicc_0221_regression_test.php`／`aicc_0222_regression_test.php` 因本機 PHP 無 `ZipArchive` 中止。
- `aicc_0243_mapurl_test.php` 因本機 Moodle QA 與 PHP 8.3 error handler 不相容中止。
- `aicc_migration_import_test.php` 因 OpenSSL 加密失敗中止。

## 安裝包

| 項目 | 值 |
|------|-----|
| 路徑 | `dist/aicc/local_tm_certification_AICC_v0.29.5_20261217.zip` |
| 大小 | 4,139,987 bytes |
| SHA-256 | `47DDC1BB59835112FE5405170C9FEE3FA0EE6E510D9BCE3CD5081D8082BAB9A4` |
| 反斜線路徑 | 0 |
| 根目錄 | `local_tm_certification` |

獨立程式審查後已修正首頁 title 時機、考場搜尋 `asof`、場次管理清單未指派場次，並重包。獨立 UI/UX 審查已完成，本機 harness 的卡片、證書頁、專注模式恢復入口、Panel 寬度與月圖收合通過。Live Moodle 仍 NOT VERIFIED。審查紀錄見 `docs/aicc/UIUX_REVIEW_0.29.5.md`。

## 不做

- 不 Commit、不 Push、不 Merge。
- 不操作 VM、正式站、正式資料庫。
- 不改 0.29.4 已驗收的應考／通過公式與展開收合動畫。
- 不改 Moodle Core、Theme、母站名稱。
