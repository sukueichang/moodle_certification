# Moodle A 站 → AICC B 站 檢定資料遷移契約與架構規格（v1.0.0）

| 項目 | 內容 |
|------|------|
| 文件版本 | `1.0.0`（對應 ZIP `format_version = "1.0.0"`） |
| A 站開發基線 | `0.12.11 (2026092200)` — Worktree `D:\aicc-moodle-qa\worktree-site-a` / 分支 `feature/site-a-migration-export` / 基線 Commit `cdf39ebad79572fa3fd532f3b08a610e3e0d036a`（官方 tar.gz SHA-256 `e2f8e0016383d824230df384e38c9ace1936f200d30a087140bb2cbb58cdddab`）→ 升級至 **`0.12.12` (`2026120920`)** |
| B 站開發基線 | `0.21.6-AICC (2026120916)` — 分支 `feature/aicc-migration-import`（自 `hotfix/aicc-0.21.6` `e93021c` 切出）→ 升級至 **`0.22.0-AICC` (`2026120920`)** |
| 相容環境 | Moodle `3.10.4` / PHP `7.2.24` / MariaDB `10.3.28` / CentOS 8（嚴禁 PHP 7.3+ 語法如 typed properties、arrow functions、`str_contains`、`array_key_first` 等） |
| 嚴格隔離 | 不得混用 A／B 分支；不得跨站連線／自動排程；僅 Site Admin (`is_siteadmin()`) 可用 |

---

## 1. 資料遷移清單與依賴矩陣（10 項完整評估）

| 類別 | 是否遷移 | 遷移原因 | 來源／目的資料表 | 日期判定依據與補償 | 唯一識別／自然鍵 | 新增／更新規則 | 相依與寫入順序 | AICC 保護欄位 | 失敗回復方式 | 不遷移理由 |
|------|----------|----------|------------------|--------------------|------------------|----------------|----------------|---------------|--------------|------------|
| **1. 帳號基本資料** | **是** | 考生／講師／審核／操作人員為所有檢定紀錄主體 | `user` | 凡被任一檢定紀錄引用（不受建立日期限制）＋具檢定角色且 `timemodified` 落於區間 | 優先 `username`（`mnethostid=localhost`），次查 `LOWER(email)`（`deleted=0`）；兩者指向不同人則列衝突 | 不存在→建立（保留原 `password` hash 與 `auth`，絕無明文密碼）；已存在→更新姓名／Email／單位／狀態（若來源較新） | 順序 1（最先） | **保留** `user_info_data`（`tmnationalid`、`tm_candidate_id`）、不刪 B 站既有帳號 | 每人一交易組；追蹤表紀錄 `beforejson` | — |
| **2. 系統檢定角色與檢定課程選課** | **是（僅檢定）** | 維持考生／講師／管理身分與檢定課程存取 | `role_assignments`、`user_enrolments`（透過 `role.shortname`、`course.shortname` 對應） | 隨使用者依賴納入（系統檢定角色＋僅限 4 門檢定對應課） | `(role.shortname, context_key, user_key)`；`(course.shortname, enrol='manual', user_key)` | 僅新增缺少的檢定角色／選課，**不刪除** B 站既有角色（尤其 AICC 專屬角色） | 順序 2（帳號之後） | **保留** AICC 專屬角色、`acctquery_roles`、`nationalid_gap_roles` | 追蹤新增列；批次還原時刪除新增列 | 非檢定課程選課與非檢定角色不遷移 |
| **3. 終身考生編號與密碼備份** | **是** | 考生檢定唯一識別與退場還原密碼用 | `local_tm_cert_candidates`、`local_tm_cert_pwbackup` | `timecreated` 落於區間 **＋補償**：凡納入之使用者一律帶出（無 `timemodified`） | `user_key` + `candidateid`（6 碼） | 不存在→新增；完全相同→略過；若 B 站已有不同 `candidateid` 或與他人撞號→**列異常阻擋不覆寫** | 順序 2（隨使用者組） | **保護 B 站既有不同 `tm_candidate_id`／`candidates` 不被強蓋** | 隨使用者交易回復 | — |
| **4. 考場／講師資格／講師證照／評量藍圖** | **是** | 場次、申請單與成績判定相依主檔 | `local_tm_cert_venues`、`local_tm_cert_instlvl`、`local_tm_cert_instrcert`、`local_tm_cert_assess_comp` | `timecreated`/`timemodified` 落於區間 **＋補償**：凡被納入場次／成績引用者一律帶出 | Venue:`(venuecode, certlevel)`；Instlvl:`(user_key, certlevel)`；Instrcert:`(user_key)`；Comp:`(certlevel, code)`（並轉譯 `quizcmid`） | 不存在→新增；相同→略過；較新→更新（`quizcmid` 依自然鍵對應 B 站 CM） | 順序 3 | B 站既有未出現在包中的資料不刪除 | 獨立交易組 | — |
| **5. 開課申請單與草稿名冊** | **是** | 保留歷史申請／審核／駁回／軟刪軌跡 | `local_tm_cert_apps`、`local_tm_cert_app_learners` | `starttime`/`timesubmitted`/`timereviewed`/`timemodified`/`timedeleted` 落於區間 | `(applicant_key, instructor_key, certlevel, venue_key, starttime, endtime)` | 不存在→新增；相同→略過；較新→更新（連結對應 `sessionid`） | 順序 4（主檔與場次） | — | 每筆申請單＋草稿名冊一組交易 | — |
| **6. 檢定場次、名冊、點名與術科分項成績** | **是** | 核心檢定業務紀錄 | `local_tm_cert_sessions`、`local_tm_cert_enrols`、`local_tm_cert_rollcall`、`local_tm_cert_assess_res` | 場次 `starttime`/`endtime`/`timecreated`/`timemodified` 落於區間，或名冊／點名／術科任一時間落於區間→整場依賴拉入 | Session:`(certlevel, venue_key, instructor_key, starttime, endtime)`；Enrol:`(session_key, user_key)`；Rollcall:`(session_key, enrol_key)`；Res:`(enrol_key, comp_key)` | 不存在→新增；相同→略過；較新→更新（轉譯 `courseid`/`attendancecmid`/`attendancesessid`） | 順序 5 | 不刪除 B 站既有場次／名冊 | 每場次（或每學員名冊組）原子交易 | — |
| **7. 測驗作答、Question Engine 與人工批改** | **是（僅檢定課）** | 完整保留筆試作答、題目作答步驟、人工評分與批改註解 | `quiz_attempts`、`quiz_grades`、`question_usages`、`question_attempts`、`question_attempt_steps`、`question_attempt_step_data` | `quiz_attempts` (`timestart`/`timefinish`/`timemodified`)、`quiz_grades` (`timemodified`)、`question_attempts` (`timemodified`) 落於區間 **＋補償**：納入之場次學員於該檢定課之紀錄 | Attempt:`(quiz_key, user_key, attempt)`；QuizGrade:`(quiz_key, user_key)`；QA:`(attempt_key, slot)`；Step:`(qa_key, sequencenumber)` | 匯入前必驗 B 站 `quiz`（grade/sumgrades/slots）及 `question(stamp, version, qtype)` 相符；異常→阻擋該組！相符→新增或較新更新 | 順序 6（與成績／附件／證書同組） | 不修改 B 站 `quiz`／`question` 定義與教材 | 與成績／附件／證書整組原子交易回復 | 非檢定課程測驗不遷移；課程題庫定義本身不覆寫 |
| **8. 成績簿、出缺席紀錄與核發證書** | **是（僅檢定課）** | 檢定成績、術科〔參〕／〔缺〕同步與證書驗證碼延續 | `grade_items`（唯讀對應）、`grade_grades`、`attendance_sessions`、`attendance_log`、`customcert_issues` | `grade_grades` (`COALESCE(timemodified,timecreated,overridden)`)、`attendance_log` (`timetaken`/`timemodified`)、`customcert_issues` (`timecreated`) **＋補償**：無 `timemodified` 或 NULL 者隨所屬學員／場次一併帶出 | Grade:`(gradeitem_key, user_key)`；AttSess:`(att_key, groupid, sessdate, description)`；AttLog:`(attsess_key, user_key)`；CertIssue:`(customcert_key, user_key)`（保留原 `code` 與 `timecreated`） | 檢驗目標 `grade_item`／`attendance_statuses`／`customcert` 存在；`statusid`/`statusset` 依狀態簡稱轉譯；`customcert_issues.code` 若與他員碰撞則阻擋 | 順序 6（與作答同組） | B 站 `certificate_thumbnail` 依 B 站新 issue id 自動快取，不覆寫 | 整組（作答＋附件＋成績＋出缺席＋證書）原子交易 | 課程／活動／範本結構本身不遷移（#2）；非檢定課不遷移 |
| **9. 檢定相關 Moodle File API 附件** | **是（僅檢定作答／批改）** | 保留申論題作答附件、富文本圖片、教師人工批改附件 | `files`（`component='question'`、`filearea IN ('response_attachments','response_answer','response_bf_comment')` 及其他 qtype `response_*`） | 隨所屬 `question_attempt_steps.id` 帶出（無須獨立日期限制） | `(target_quiz_module_ctx, component, filearea, target_step_id, filepath, filename)` | 透過 `get_file_storage()->create_file_from_string()` 寫入新 `contextid`＋新 `itemid`（自動重算 `pathnamehash`） | 順序 6（緊接 step 寫入後，同交易組） | **保護** `local_tm_certification` 的 `login_logo`、`login_bg`、`certificate_thumbnail` | 交易失敗時刪除本次新建 `stored_file`；批次還原時刪除追蹤之 `file_insert` | 教材靜態檔、非檢定課程檔案、自訂登入圖檔不遷移 |
| **10. AICC 專屬資料與設定** | **否（嚴格保護）** | B 站既有新功能與設定不可遭 A 站覆蓋 | `local_tm_cert_niduniq`、`local_tm_cert_nidaudit`、`local_tm_cert_acctqlog`、`user_info_data(tmnationalid)`、14 項 AICC `config_plugins`、`$CFG->alternateloginurl` | — | — | **永不修改／永不刪除** | — | 全部保護（詳見 §2） | — | 屬 B 站專屬功能，A 站不存在 |
| **11. 課程、教材、題庫定義與證書範本** | **否（僅檢核對應）** | #2 明定 B 站已存在，不得覆蓋 | `course`、`course_modules`、`quiz`、`question`、`customcert_templates` | — | 匯出輕量指紋供 B 站比對 | 只做唯讀指紋驗證，不寫入 B 站 | 預覽階段強制檢核 | 保護 B 站所有課程內容與教材 | 異常直接阻止受影響組匯入 | 規格 #2 禁止覆蓋 |
| **12. 一般非檢定教育訓練資料** | **否** | #1 明定排除 | 所有不在 `mapping_course_{basic,intermediate,advanced,instructor}` 的課程與模組 | — | — | 匯出端即排除；匯入端亦二次拒絕非檢定課 | — | — | — | 規格 #1 禁止混入 |

---

## 2. AICC B 站完整保護清單（不可覆蓋、不可清空）

1. **資料表（3 張）**：`local_tm_cert_niduniq`、`local_tm_cert_nidaudit`、`local_tm_cert_acctqlog`。
2. **使用者自訂欄位（2 欄）**：
   - `user_info_category`（`TM Certification`）
   - `user_info_field`（`shortname = 'tmnationalid'`）與所有 `user_info_data`
   - `user_info_field`（`shortname = 'tm_candidate_id'`）
3. **`config_plugins` (`local_tm_certification`)（15 項）**：
   - `acctquery_enabled`、`acctquery_privacy_ack`、`acctquery_email_enabled`、`acctquery_nid_enabled`、`acctquery_captcha_enabled`、`acctquery_rate_per_min`、`acctquery_rate_per_hour`、`acctquery_roles`
   - `nationalid_gap_roles`
   - `appearance_settings`、`appearance_settings_prev`
   - `aicc_custom_login_enabled`、`aicc_custom_login_prev_alturl`、`aicc_custom_login_owned_alturl`
   - `version`（保留 B 站版號）
   - 以及所有 B 站站點綁定 ID 設定（`mapping_course_*`、`roles_*`、`auto_role_examinee`）**不從 A 站覆蓋**！
4. **Moodle 核心設定（1 項）**：`alternateloginurl`。
5. **Moodle File API（3 區）**：`local_tm_certification` 之 `login_logo`、`login_bg`、`certificate_thumbnail`。
6. **既有角色與未列於遷移包的資料**：保留 B 站所有既有用戶 AICC 角色與未出現在本次遷移包的既有業務資料。

---

## 3. 共用 ZIP 遷移封裝契約（`format_version = "1.0.0"`）

### 3.1 檔案結構
```text
manifest.json
checksums.json
data/site_context.json
data/users.json
data/cert_catalog.json
data/cert_sessions.json
data/quiz_attempts.json
data/grades_attendance_certs.json
data/attachments_index.json
attachments/<sha1_contenthash>   (0..N files)
```

### 3.2 `manifest.json` 必要欄位
```json
{
  "schema": "tm_cert_migration",
  "format_version": "1.0.0",
  "package_id": "mig_20261209_xxxxxxxxxxxx",
  "source_site": {
    "wwwroot": "https://moodle.tm-robot.com/mymoodle",
    "site_shortname": "TM Moodle",
    "moodle_release": "3.10.4",
    "plugin_release": "0.12.12",
    "plugin_version": 2026120920
  },
  "export_time": 1796800000,
  "timezone": "Asia/Taipei",
  "date_from": "2026-01-01",
  "date_to": "2026-12-09",
  "ts_from": 1767196800,
  "ts_to": 1796831999,
  "counts": {
    "users": 0,
    "venues": 0,
    "instlvl": 0,
    "instrcert": 0,
    "assess_comp": 0,
    "apps": 0,
    "sessions": 0,
    "enrols": 0,
    "rollcall": 0,
    "assess_res": 0,
    "candidates": 0,
    "quiz_attempts": 0,
    "quiz_grades": 0,
    "grade_grades": 0,
    "attendance_sessions": 0,
    "attendance_log": 0,
    "customcert_issues": 0,
    "attachments": 0
  },
  "payload_sha256": "<sha256 of canonical checksums.json>"
}
```

### 3.3 安全驗證規則（ZIP 防護）
1. 副檔名與魔術位元組（`PK\x03\x04`）檢核；大小上限（預設 256MB，並檢核 `$CFG->dataroot` 可用磁碟空間 ≥ `max(500MB, 3 * zip_size)`）。
2. **防 Path Traversal**：逐筆檢查 `ZipArchive::getNameIndex($i)` — 禁止 `..`、反斜線 `\`、開頭 `/`、磁碟機代號 `:`、控制字元、或白名單以外路徑（僅允許 `manifest.json`、`checksums.json`、`data/*.json`、`attachments/[0-9a-f]{40}`）。
3. **防 Zip Bomb**：限制最大檔案數（≤ 20,000）、單檔解壓上限（≤ 128MB）、總解壓上限（≤ 512MB）、壓縮比異常警戒（總解壓 > 100x 且 > 50MB 拒絕）。
4. **防 Symlink**：檢查外部屬性（Unix mode `0120000` symlink）即拒絕。
5. **完整性驗證**：驗證 `checksums.json` 內每個檔案的實際 SHA-256 與 `manifest.payload_sha256` 完全一致；核對 `schema === "tm_cert_migration"` 與 `format_version === "1.0.0"`。

---

## 4. 舊資料包防護、預覽一致性、交易分組與安全還原

1. **防止舊資料包覆蓋較新資料（#8, T19）**：
   - 每個同步實體在 B 站 `local_tm_cert_mig_map` 記錄 `(entitytype, naturalkey, lastexporttime, lastrecordtime, contenthash)`。
   - 若 `package.export_time < map.lastexporttime`（或來源紀錄 `timemodified < target.timemodified`），該紀錄判定為 **STALE_SKIP**（不覆寫、不報錯崩潰，於預覽與結果明細明確標示原因）。
2. **預覽與執行一致性（#9）**：
   - 上傳後先儲存至暫存並寫入加密封存候選，解析產生預覽報告與 `state_fingerprint`（相關表計數與最大 `timemodified` 雜湊），存於 `$SESSION`（綁定 `$USER->id`）。
   - 管理員點擊「確認匯入」時，重新驗證鎖定（`\core\lock`）、磁碟容量、ZIP 校驗與即時比對；若 `state_fingerprint` 已變更則重跑比對或提醒重新預覽，絕不使用過期預覽直接寫入。
3. **交易分組與部分失敗回復（#10, T14）**：
   - 每個獨立單位各自使用 `$DB->start_delegated_transaction()`：
     - 單一使用者組（`user`＋檢定系統角色＋檢定課選課＋`candidates`＋`pwbackup`）
     - 單一主檔項（`venue`/`instlvl`/`instrcert`/`assess_comp`）
     - 單一申請單組（`app`＋`app_learners`）
     - 單一場次組（`session`＋其 `enrols`＋`rollcall`＋`assess_res`）
     - 單一學員測驗成績證書組（該學員於該檢定課之 `quiz_attempts`＋`question_usages`＋`question_attempts`＋`question_attempt_steps`＋`question_attempt_step_data`＋`files` 附件＋`quiz_grades`＋`grade_grades`＋`attendance_sessions`/`attendance_log`＋`customcert_issues`）。任一環節失敗即整組 Rollback（含已寫入 `stored_file` 清除），不留半殘紀錄！
4. **匯入前自動備份與安全批次還原（#11, T15, T16, T24）**：
   - 正式寫入前先將所有受影響既有列快照加密寫入 `$CFG->dataroot/tm_cert_migration/backups/imp_<id>.enc`；**備份寫入失敗則立即中止匯入（零資料異動）**。
   - 寫入期間每筆 insert/update/file_insert 記入 `local_tm_cert_mig_trk`（含 `beforejson` 與寫入後 `afterhash`）。
   - 執行批次還原前先做安全檢核：
     - 檢查是否有較晚且未還原的匯入批次碰過同一 `(tablename, recordid)`；
     - 檢查每一筆受影響列目前資料庫雜湊是否仍等於 `afterhash`（若否代表匯入後已被人為或業務流程修改）；
     - 檢查該批次新增之 `user` 或 `session` 是否有後續新產生的相依紀錄（如後續新增的 `enrols`、`quiz_attempts`、`customcert_issues`、`local_tm_cert_niduniq`）。
     - 任一不安全條件成立→**拒絕還原並列出阻塞原因**；全部安全→反序交易還原 DB 列與刪除新增 `stored_file`。
5. **永久安全封存與退場設計（#12, #15）**：
   - 封存目錄：`$CFG->dataroot/tm_cert_migration/{exports,imports,backups}/`（不在 Web 目錄；目錄 0700 + `.htaccess` 禁止存取；封存檔以 AES-256-CBC + HMAC-SHA256 靜態加密，金鑰存於 `$CFG->dataroot/tm_cert_migration/.archive.key`）。
   - 敏感欄位（密碼雜湊、Email 等）嚴禁寫入一般錯誤日誌。
   - **退場機制**：將「執行匯出／執行匯入」集中於獨立 feature flag（`MIGRATION_EXECUTION_ENABLED`）與入口函式；未來結案退場只需關閉／移除執行入口與表單，即可完整保留 `local_tm_cert_mig_*` 紀錄表、加密封存檔、歷史查詢與安全還原功能。
