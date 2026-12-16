# P0-A：既有資料與程式盤點（AICC Admin Dashboard）

## 1. 基準環境與 Git 工作樹確認

| 項目 | 實測值 | 驗證依據 |
|---|---|---|
| Project | AICC / Site B (`local_tm_certification`) | `local_tm_certification/version.php` |
| Base Branch | `aicc/main` | `git branch -a` |
| Base Commit | `df982df` (`Merge pull request #4 from sukueichang/feature/aicc-ux-microinteractions`) | `git log -n 1 aicc/main` |
| Base Tag | `aicc-v0.25.0` → commit `df982df` | `git rev-parse --short aicc-v0.25.0^{commit}` |
| Current Release | `0.25.0-AICC` | `local_tm_certification/version.php:16` |
| Moodle Plugin Version | `2026121113` | `local_tm_certification/version.php:15` |
| Feature Branch | `feature/aicc-admin-dashboard-analytics`（建立於獨立 worktree `aicc-0260`） | `git worktree add -b ...` |
| 目標環境 | Moodle 3.10.4 / PHP 7.2.24 / MariaDB 10.3.28 | 開發基準 |
| 其他工作樹保護 | `Moodle certification plugin`（`51b961d` 含未提交變更）、`aicc-0240`、`aicc-0250`、`worktree-site-a` 均保持原狀未動 | `git worktree list` |

---

## 2. 既有 Admin Dashboard 與管理頁面盤點

### 2.1 入口與渲染架構
- **統一首頁入口**：Moodle 網站首頁（`/`），由 `dashboard_helper::render_home_panel($view)` 渲染（`local_tm_certification/classes/dashboard_helper.php:919-1023`）。
- **舊入口重導**：`local_tm_certification/index.php:1-36` 自動導向 `dashboard_helper::dashboard_landing_url()`（`/`）。
- **視圖判斷**：`permissions_manager::resolve_dashboard_view()` 回傳 `'manage'`、`'instruct'`、`'examinee'` 或 `'none'`。

### 2.2 Admin 左側導覽列（`admin_menu.php:32-189`, `dashboard_helper.php:141-207`）
- **Overview (`overview`)**：Dashboard 首頁（`/`）
- **Ops (`ops`)**：
  - `venue_directory`（`/local/tm_certification/venue_directory.php`）
  - `sessions`（`/local/tm_certification/admin/sessions.php`）
  - `applications`（`/local/tm_certification/admin/review.php`）
  - `venues`（`/local/tm_certification/admin/venues.php`）
  - `instructors`（`/local/tm_certification/admin/instructors.php`）
  - `assess`（`/local/tm_certification/admin/assess_components.php`）
  - `legacy_migrate`（`/local/tm_certification/admin/legacy_name_migrate.php`）
  - `account_query`（`/local/tm_certification/admin/account_query.php`）
  - `nationalid_backfill`（`/local/tm_certification/admin/nationalid_backfill.php`）
  - `migration_import`（`/local/tm_certification/admin/migration_import.php`，siteadmin）
  - `orphan_cleanup`（`/local/tm_certification/admin/orphan_cleanup.php`，siteadmin）
- **Certs (`certs`)**：`cert_batch`（`/local/tm_certification/admin/cert_batch_site.php`）
- **Settings (`settings`)**：`settings_center`, `appearance`, `dashboard`, `coursemap`, `roles`, `notify`, `about`

### 2.3 既有 Admin Dashboard 畫面內容（`dashboard_helper.php:1030-1192`）
- **Header Badges**：待審核申請數、開放中場次數。
- **快捷按鈕**：建立場次、管理場次、審核申請、批次下載證書。
- **3 張 KPI 卡片**：待審核申請數、開放中場次數、近 7 天報名人次（`count_enrols_since()` 查詢 `local_tm_cert_enrols` `status <> 2`）。
- **面板 1 — 待審核開課申請**：前 8 筆（`array_slice($pending, 0, 8)`），含行內核准／駁回連結。
- **面板 2 — 場次列表**：前 12 筆（`array_slice($opensessions, 0, 12)`），每列連至報名、名單、實作評分。

### 2.4 既有管理頁 GET 篩選參數支援度（行政管理資訊跳轉依據）
| 管理頁面 | 路徑 | 目前支援 GET 參數 | P1+ 跳轉需求備註 |
|---|---|---|---|
| 場次管理 | `admin/sessions.php:33-53` | 僅 `action`, `id`（**無篩選參數**） | 需新增最小幅度 `?state=upcoming\|ongoing` 篩選參數 |
| 開課申請審核 | `admin/review.php:27-31` | `status`（`0\|1\|2`） | 已支援 `?status=0` |
| 講師資格管理 | `admin/instructors.php:36-71` | **無 GET 篩選參數**（上限 500 筆） | 需新增最小幅度 `?expstatus=expiring\|expired` 篩選參數 |
| 考場管理 | `admin/venues.php:33` | 僅 `id`, `deleteid`（無篩選） | — |
| 場次名單 | `admin/roster.php:26,49-51` | `sessionid`, `action`, `returnurl` | 單一場次名單 |
| 全站證書批次下載 | `admin/cert_batch_site.php:38-40` | `action`, `q`, `summary` | 支援關鍵字搜尋 `q` |

---

## 3. 既有講師 Dashboard 盤點

- **入口**：網站首頁（`/`），`resolve_dashboard_view() === 'instruct'`（`dashboard_helper.php:1030-1081, 1197-1331`）。
- **資料服務**：`local_tm_certification\instructor_stats::summary(int $userid)`（`classes/instructor_stats.php:48-145`），純唯讀、分批（`IN_CHUNK = 400`）載入。
- **嚴格統計口徑（必須與 Admin Dashboard 保持一致）**：
  1. **場次範圍**（`load_sessions`, `instructor_stats.php:280-306`）：`local_tm_cert_sessions WHERE instructorid = :uid AND instructorid <> 0 AND status = 0`（僅已結束場次，不觸發自動結案寫入）。
  2. **報名母體**（`load_approved_enrols`, `instructor_stats.php:312-336`）：`local_tm_cert_enrols WHERE status = 1`（`ENROL_APPROVED`）。
  3. **點名與應考認定**（`instructor_stats.php:103-121, 191-203`）：
     - `local_tm_cert_rollcall.status = 'absent'` → **排除**，不計入應考（即使有分數）。
     - `status IN ('present', 'late')` → **計入應考 (`attempts++`)**（即使成績待定）。
     - 無點名紀錄但 `overall !== null`（已有明確通過／未通過結果）→ **計入應考 (`attempts++`)**。
     - 無點名紀錄且 `overall === null` → 不計入應考。
  4. **通過率分母 (`denominator`) 與通過 (`passed`)**：
     - 僅 `overall === true` 或 `overall === false` 計入 `denominator`；已點名但成績待定者計入 `attempts` 但**不計入** `denominator`。
     - `rate = ($denominator > 0) ? ($passed / $denominator) : null`（格式化為 `format_float($rate * 100, 1) . '%'`，無分母顯示 N/A）。
  5. **檢定總評 (`overall_for`, `instructor_stats.php:1027-1058`)**：與 `assessment_manager::evaluate_overall()` 一致，檢查該級別 `local_tm_cert_assess_comp (active = 1)` 所有必考項目（`quiz` 讀 `grade_grades.finalgrade` 或 fallback `quiz_attempts` 最高已完成分數；`manual` 讀 `local_tm_cert_assess_res` 或 fallback `enrols.practicalscore/practicalpass`；`attendance` 讀 `attendance_log` `〔參〕`/Present）。
- **畫面元件**：4 張 KPI 卡片（開課場次、應考人次、通過人次、通過率）、月度橫向長條圖（依 `session.starttime` 年月分組）、各級別通過明細（`basic` → `intermediate` → `advanced`）。註：講師 Dashboard **目前未計算**證書核發數。

---

## 4. 資料庫結構盤點（19 張自訂資料表）

依據 `local_tm_certification/db/install.xml`（`VERSION="2026121001"`）與 `db/upgrade.php`（至 `2026121112`，兩者完全同步）：

| 資料表 | 核心欄位 | 唯一鍵／索引 | 業務用途（程式碼實證） |
|---|---|---|---|
| `local_tm_cert_sessions` | `id, courseid, name, certlevel, venueid, venue, starttime, endtime, instructorid, status, attendancecmid, attendancesessid, checkintoken, timecreated, timemodified, createdby` | `idx_starttime, idx_status, idx_instructor, idx_courseid, idx_venueid` | 檢定場次。`certlevel`: `basic\|intermediate\|advanced`；`status`: `1=OPEN, 0=ENDED`（無取消狀態，刪除為硬刪）。 |
| `local_tm_cert_enrols` | `id, sessionid, userid, status, practicalscore, practicalpass, timecreated, timemodified, addedby` | UQ `(sessionid, userid)` | 場次報名名單與實作快取。`status`: `0=PENDING, 1=APPROVED, 2=CANCELLED`。 |
| `local_tm_cert_rollcall` | `id, sessionid, enrolid, userid, status, source, timemarked, markedby, timecreated, timemodified` | UQ `(sessionid, enrolid)` | 現場點名（獨立於 `mod_attendance`）。`status`: `present\|late\|absent`；`source`: `staff\|self`。 |
| `local_tm_cert_venues` | `id, venuecode, name, certlevel, passedat, active, country, city, address, latitude, longitude, listed, website, contact, timecreated, timemodified, createdby` | UQ `(venuecode, certlevel)` | 考場主檔（**同實體考場多級別為多列**）。`active`: 啟用開課；`listed`: 公開名錄顯示；無獨立 `region` 欄，地區由 `country`/`city` 自由文字表示。 |
| `local_tm_cert_instlvl` | `id, userid, certlevel, active, timecreated, timemodified, createdby` | UQ `(userid, certlevel)` | 講師各級別授課資格（`active=1`）。無地區／機構欄位。 |
| `local_tm_cert_instrcert` | `id, userid, certifiedat, renewedat, timecreated, timemodified, updatedby` | UQ `(userid)` | 講師證書取證日與續證日。**到期日非資料庫欄位**，由 `catalog_manager` 動態計算。 |
| `local_tm_cert_candidates` | `id, userid, candidateid, timecreated, createdby` | UQ `(userid)`, UQ `(candidateid)` | 終身 6 碼考生編號（`[民國3碼][流水3碼]`）。 |
| `local_tm_cert_assess_comp` | `id, certlevel, code, type, label, passscore, required, sortorder, quizcmid, active, timecreated, timemodified` | UQ `(certlevel, code)` | 各級別評量藍圖（`quiz\|manual\|attendance`）。 |
| `local_tm_cert_assess_res` | `id, enrolid, componentid, score, passed, timemodified, modifiedby` | UQ `(enrolid, componentid)` | 單一報名之實作項目分數與通過旗標。 |
| `local_tm_cert_apps` | `id, applicantid, instructorid, certlevel, venueid, starttime, endtime, status, sessionid, applicantnote, managernote, timesubmitted, timereviewed, reviewedby, timedeleted, timecreated, timemodified` | `idx_status, idx_sessionid, idx_timedeleted` | 講師開課申請（`0=待審, 1=核准, 2=駁回`）。 |
| `local_tm_cert_app_learners` | `id, applicationid, email, firstname, lastname, institution, userid, candidateid, scenario, timecreated` | `idx_app, idx_email` | 舊版申請附掛名單（現行流程已停用，核准／駁回時刪除）。 |
| `local_tm_cert_niduniq` | `id, userid, nationalid, timemodified` | UQ `(userid)`, UQ `(nationalid)` | 身分證字號唯一表（敏感資料，**禁止匯出**）。 |
| `local_tm_cert_nidaudit` | `id, actorid, targetuserid, action, oldmasked, newmasked, timecreated, ip` | `idx_target, idx_time` | 身分證變更遮罩稽核紀錄。 |
| `local_tm_cert_acctqlog` | `id, timecreated, ip, method, querymasked, resultcount, captchaok, ratelimok, deniedreason` | `idx_time, idx_ip_time` | 公開帳號查詢稽核與限流紀錄。 |
| `local_tm_cert_pwbackup` | `id, userid, passwordhash, timecreated` | UQ `(userid)` | 密碼雜湊備份（敏感資料，**禁止匯出**）。 |
| `local_tm_cert_mig_imp` | `id, packageid, sourceurl, exporttime, datefrom, dateto, actorid, timecreated, timecompleted, status, restorestatus, ...` | `idx_packageid, idx_status` | Site A→B 遷移匯入批次紀錄。 |
| `local_tm_cert_mig_map` | `id, entitytype, naturalkey, sourceid, targetid, lastexporttime, lastrecordtime, contenthash, lastimportid, timemodified` | UQ `(entitytype, naturalkey)` | 遷移紀錄自然鍵對照表。 |
| `local_tm_cert_mig_trk` | `id, importid, groupkey, tablename, recordid, action, beforejson, afterhash, timecreated` | `idx_importid, idx_table_rec` | 遷移還原追蹤表。 |
| `local_tm_cert_orphan_log` | `id, targetuserid, accountstate, category, action, status, actorid, reason, detailsjson, ip, timecreated` | `idx_targetuserid, idx_timecreated` | 孤兒帳號清理稽核表。 |

### 核心 Moodle / 外掛關聯資料表
- `{user}`：學生／講師基本資料（`id, username, firstname, lastname, email, city, country, institution, department, deleted, suspended, timecreated`）。
- `{role_assignments}` + `{context}`（`CONTEXT_SYSTEM`）：搭配設定 `roles_examinee`、`roles_instruct` 辨識身分。
- `{customcert}` + `{customcert_issues}` + `{course}` + `{course_modules}`：證書核發事實表（`ci.id AS issueid, ci.code, ci.userid, ci.timecreated` = 核發日期；`certificate_helper.php:150-169`）。無自訂證書表；`STATUS_RECEIVABLE` 為動態計算且不在本次規格範圍內（Spec #7 排除待核發）。
- `{grade_grades}` / `{grade_items}` / `{quiz_attempts}` / `{attendance_log}`：筆試成績與出席紀錄（注意：筆試分數以 `(quiz, userid)` 為鍵，非 `sessionid`）。

---

## 5. 歷史遷移與人工補登資料盤點

1. **同表統一儲存**：Site A→B 遷移匯入（`classes/migration/importer.php`、`importer_quiz_gac.php`）將所有歷史資料直接寫入正式 Moodle 與 `local_tm_cert_*` 資料表，無獨立歷史表。
2. **原始業務日期完整保留**：匯入器保留來源站之 `user.timecreated`、`candidates.timecreated`、`venues.passedat/timecreated`、`instlvl.timecreated`、`instrcert.certifiedat/renewedat`、`sessions.starttime/endtime/timecreated`、`enrols.timecreated`、`rollcall.timemarked`、`assess_res.timemodified`、`quiz_attempts.timefinish`、`customcert_issues.timecreated`；遷移執行時間僅存於 `local_tm_cert_mig_imp/map/trk`。
3. **兩項歷史資料注意點**：
   - `legacy_name_migrator.php` Phase 1 綁定舊考生的 `local_tm_cert_candidates.timecreated` 會寫入**執行綁定當下時間**，非考生原始建立時間；學生新增時間應優先取 `{user}.timecreated`。
   - 早期未透過本外掛場次開課之舊考生，可能僅在 `{customcert_issues}` / `{quiz_attempts}` 有紀錄而無 `local_tm_cert_enrols` 紀錄。

---

## 6. 既有搜尋、篩選、分頁與 Excel 匯出機制

- **分頁**：`local_tm_certification/` 目前 **0 處使用 `paging_bar`**，多採全載入、`array_slice` 或 SQL 固定上限（如 `500`、`50`）。P1+ 實作明細頁籤時應採用 Moodle `paging_bar`（但 Excel 匯出不受分頁限制）。
- **搜尋與篩選**：
  - 伺服端 GET 篩選範例：`my_courses.php` + `classes/my_courses_view.php:36-89`（`tab`, `q`, `status`, `level`, `year`），搭配 `$DB->sql_like()`（`venue_directory.php`, `national_id_backfill.php`, `candidate_manager.php`, `account_query_service.php`）。
  - 狀態頁籤／膠囊篩選範例：`admin/review.php:124-132`。
- **匯出機制**：
  - 外掛內目前僅有 **UTF-8 BOM CSV** 匯出（`batch_helper.php`, `national_id_backfill.php`），皆使用 `national_id_helper::csv_neutralize()` 防 CSV 公式注入。
  - **尚未使用** `MoodleExcelWorkbook` / `PhpSpreadsheet` / `core\dataformat`。但 Moodle 3.10.4 核心內建 `lib/excellib.class.php`（`MoodleExcelWorkbook`，底層為 PhpSpreadsheet，相容 PHP 7.2.24），P1+ 可直接沿用核心類別產出單一工作表 `.xlsx`，無須新增任何第三方套件。

---

## 7. 既有 AICC Theme、UI 元件、微互動與圖表盤點

- **品牌與語意色（`styles/design_system.css:7-36`, `styles_dashboard.css:4-15`, `styles.css:2-13`）**：
  - 品牌藍 `--aicc-blue: #005f7e`、`--aicc-blue-mid: #0a7a9c`、`--aicc-blue-deep: #003d52`
  - 品牌綠 `--aicc-green: #74b42a`、`--aicc-green-deep: #5a8f1c`
  - 深色外框 `--aicc-frame: #0b1c24`、`--aicc-frame-2: #122832`、`--aicc-rail: #163442`
  - 工作區 `--aicc-work: #e4eaee`、卡片 `--aicc-work-card: #f5f8fa`、邊框 `--aicc-line: #c2d0d7`
  - 文字 `--aicc-ink: #102028`、`--aicc-muted: #4f646e`
  - 狀態色：有效 `#1b7a3d`（底 `#e6f5ea`）、過期／錯誤 `#b42318`（底 `#fdecea`）、警示／即將到期 `#9a5b00`（底 `#fff6e8`）、已結束 `#667985`（底 `#eef1f3`）
- **字體（`styles/fonts.css`）**：`Noto Sans TC` + `Geist` + `Geist Mono`（數字採 `tabular-nums`；嚴禁 `.aicc-shell *` 設定 `font-family` 以保護 FontAwesome 圖示）。
- **外殼與響應式**：
  - 左側導覽列寬 `248px`（收合 `76px`），`<= 900px` 轉為固定側滑抽屜（`min(280px, 88vw)` + 半透明遮罩 + 漢堡按鈕變形 `X`）。
  - KPI 網格：4 欄（`<=1100px` 轉 2 欄，`<=640px` 轉 1 欄）；圖表雙欄（`<=900px` 轉 1 欄）。
- **既有微互動（0.25.0-AICC）**：
  - `--aicc-motion: 280ms`、`--aicc-ease: cubic-bezier(0.22, 1, 0.36, 1)`、`prefers-reduced-motion` 自動歸零。
  - 卡片交錯淡入、KPI Count-Up、長條圖 `scaleX` 展開、卡片 Hover 光澤（Sheen）、按鈕按壓 `scale(0.98)`、頁籤滑動指示條、Esc 關閉下拉／抽屜。
- **圖表函式庫**：外掛目前 **未引入** Chart.js / ECharts / D3（唯一第三方視覺套件為考場地圖用 MapLibre GL）。既有講師 Dashboard 採用純 HTML/CSS 橫向長條圖（`.aicc-stat-bar`）與明細列表（`.aicc-stat-levels`）。Prototype 亦應採純 HTML/CSS + 輕量 inline SVG 圖表，確保完全離線、零外部 CDN 依賴並與既有 AICC 視覺風格一致。
