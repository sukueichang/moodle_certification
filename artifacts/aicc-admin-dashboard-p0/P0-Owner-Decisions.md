# P0-Owner-Decisions：需要 Owner 確認之事項

> 本文件僅列出實際影響 P1 正式統計口徑或深層跳轉的 8 項關鍵決策，均附實際程式碼證據與建議處理方式（遵循「最小幅度開發、不新增資料表／欄位、沿用既有邏輯」原則）。

---

## OD-01：學生（累計／期間新增）母體定義與時間依據
- **涉及頁籤**：總覽、學生
- **程式證據**：
  - 系統無獨立「學生表」；考生分散於 `local_tm_cert_candidates`、`local_tm_cert_enrols`、系統角色 `roles_examinee` 及早期舊站 `{customcert_issues}`。
  - `classes/legacy_name_migrator.php` Phase 1 補綁舊生時，`local_tm_cert_candidates.timecreated` 寫入的是**補綁當下時間**，而非原始建立日期。
  - Site A→B 遷移匯入器（`classes/migration/importer.php:1039`）已完整保留 `{user}.timecreated`。
- **建議處理**：
  - 學生母體 = `local_tm_cert_candidates` ∪ `local_tm_cert_enrols (status <> 2)`（過濾 `{user}.deleted = 0`），以 `{user}.id` 全站去重。
  - 新增時間依據採用 `{user}.timecreated`。

## OD-02：講師「活躍／非活躍」定義與「新增講師」時間依據
- **涉及頁籤**：總覽、講師
- **程式證據**：
  - `classes/catalog_manager.php:538-629` 僅定義資格效期狀態（`valid` / `expired` / `pending`）與 `instlvl.active = 1`，未定義教學「活躍／非活躍」。
  - `local_tm_cert_instrcert.certifiedat` 可為 NULL（`pending` 講師）。
- **建議處理**：
  - **活躍講師** = 所選期間內（若選「全部歷史」則以近 12 個月為準）於 `local_tm_cert_sessions` 有 `>= 1` 場開課紀錄；**非活躍講師** = `0` 場。
  - **新增講師日期** = `COALESCE(NULLIF(instrcert.certifiedat, 0), MIN(instlvl.timecreated), user.timecreated)`。
  - 資格狀態除「有效／即將到期／已到期」外，`pending`（尚未設定取證日）另以獨立標籤顯示，不併入已到期或視為 0。

## OD-03：各講師「證書核發數量」歸屬規則
- **涉及頁籤**：講師
- **程式證據**：
  - `{customcert_issues}` 僅存 `(customcertid, userid, code, timecreated)`，對應到 `mapping_course_{level}` 課程，**無 `sessionid` 或 `instructorid` 欄位**（`classes/certificate_helper.php:150-169`）。
  - 若同一學員在同一級別先於講師 A 場次未通過、後於講師 B 場次通過並領證，無法直接由 `customcert_issues` 讀取授課講師。
- **建議處理**：
  - 採「**同級別最近通過場次歸屬**」：將 `{customcert_issues}` 依 `(userid, certlevel)` 對應至 `s.starttime <= ci.timecreated` 之最近一場已結束且通過的場次講師（無通過紀錄則回退至最近一場應考場次）；歷史未經場次領證者歸為「未關聯場次（歷史資料）」，不歸入任一講師，並於介面加註說明。

## OD-04：講師「地區及所屬機構分布」資料來源與空值處理
- **涉及頁籤**：講師
- **程式證據**：
  - `local_tm_cert_instlvl` 與 `local_tm_cert_instrcert` 無地區／機構欄位（`db/install.xml:120-154`）。
  - 僅 Moodle 核心 `{user}.city`、`{user}.country`、`{user}.institution` 可用，且皆為選填自由文字。
- **建議處理**：
  - 直接彙總 `{user}.city`（無則回退 `{user}.country`）與 `{user}.institution`。
  - 空白欄位統一標示為「未填寫（未知）」，不視為 0 亦不自動猜測地區。

## OD-05：考場多級別列計數口徑與「活躍／非活躍考場」定義
- **涉及頁籤**：總覽、考場
- **程式證據**：
  - `local_tm_cert_venues` 唯一鍵為 `uq_venue_code_lvl (venuecode, certlevel)`（`db/install.xml:112`）：同一實體考場若通過初／中／高三級認證，會有 **3 筆資料列**。
  - `venues.active`（`1/0`）代表後台是否啟用供開課選擇；`venues.city` 為自由文字。
- **建議處理**：
  - **請確認考場計數口徑**：(A) 依資料列計數（級別考場數，與 `admin/venues.php` 列表筆數一致，建議預設）或 (B) 依 `DISTINCT venuecode` 計數（實體據點數）。
  - **活躍考場** = 期間內（或全部歷史時近 12 個月）有舉辦 `>= 1` 場次；非活躍 = `0` 場（並於明細表同時保留 `active` 啟用狀態欄）。
  - 新增日期優先採用 `COALESCE(NULLIF(passedat, 0), timecreated)`。

## OD-06：場次狀態推導與管理頁跳轉 GET 篩選參數
- **涉及頁籤**：總覽（行政管理資訊）、場次
- **程式證據**：
  - `local_tm_cert_sessions.status` 僅存 `1=OPEN` / `0=ENDED`，且 `sync_auto_end()` 為延遲寫入（`classes/session_manager.php:51-64`）。
  - `admin/sessions.php:33-53` 與 `admin/instructors.php:36-71` 目前**不支援任何 GET 篩選參數**。
- **建議處理**：
  - Dashboard 唯讀查詢統一以時間推導三態：**已結束**（`status = 0 OR (endtime > 0 AND endtime <= :now)`）、**進行中**（`status = 1 AND starttime <= :now AND (endtime = 0 OR endtime > :now)`）、**即將舉辦**（`status = 1 AND starttime > :now`）。
  - P1 正式開發時，以最小幅度於 `admin/sessions.php` 支援 `?state=upcoming|ongoing`、於 `admin/instructors.php` 支援 `?expstatus=expiring|expired`，使總覽頁行政管理資訊點擊後能精準帶入篩選條件。

## OD-07：檢定成果與既有講師 Dashboard 口徑一致，以及筆試分數跨場次特性
- **涉及頁籤**：學生、講師、檢定成果
- **程式證據**：
  - `classes/instructor_stats.php:287-291, 528-729`：僅統計已結束場次、排除 `rollcall = 'absent'`、成績待定不入通過率分母；且 Moodle `grade_grades` / `quiz_attempts` 以 `(quiz, userid)` 為鍵而非 `sessionid`，重考生最新筆試成績會套用至該級別各場次。
- **建議處理**：
  - Admin Dashboard「檢定成果」與「各講師通過率」**100% 沿用 `instructor_stats` 邏輯**，確保與講師 Dashboard 數字完全一致，不重構既有引擎。
  - 「學生頁籤：通過／未通過檢定人數」請確認採 **(A) 依人次（與檢定成果一致）** 或 **(B) 依不重複學生（曾通過至少一場次者計入通過人數，從未通過且有未通過紀錄者計入未通過人數）**——建議採 (B) 以區分人數與人次，並於卡片副標明確標示「不重複人數」。

## OD-08：Excel Raw Data 匯出採用 Moodle 核心 `MoodleExcelWorkbook`（`.xlsx`）
- **涉及頁籤**：全部具匯出功能之頁籤
- **程式證據**：
  - 外掛既有匯出均為手動 UTF-8 BOM CSV（`batch_helper.php`, `national_id_backfill.php`），尚未引入 XLSX 類別；Moodle 3.10.4 核心內建 `lib/excellib.class.php`（`MoodleExcelWorkbook` / PhpSpreadsheet，相容 PHP 7.2.24）。
- **建議處理**：
  - P1 正式開發採用 Moodle 核心 `MoodleExcelWorkbook` 產出「單一 `.xlsx` 檔案、單一工作表」，同時沿用 `national_id_helper::csv_neutralize()` 防公式注入，零新增第三方套件。
