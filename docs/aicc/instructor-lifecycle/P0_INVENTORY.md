# P0 盤點 — AICC 講師認證與資格生命週期

盤點日期：2026-12-23。工作樹：`aicc/aicc-main`。未操作 VM／正式站。

## 1. Git／工作區

| 項目 | 結果 |
|------|------|
| 原對話工作區 | `Moodle certification plugin`，分支 `docs/p1-instructor-integration-spec`，外掛版本 `0.26.9-AICC`。**不是** AICC 產品基準。 |
| 原工作區未提交 | `docs/FEATURE_LOG.md`、未追蹤 `customcert/`、`tools/customcert_fontbuild/`、`dist/aicc/DELIVERY_0.26.9-AICC_20261215.txt`。本次不納入、不改動。 |
| `origin/aicc/main` | `70ccad4`／`0.29.9-AICC`／Tag `aicc-v0.29.9` |
| AICC 產品工作樹 | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc\aicc-main` |
| 開工時工作樹 | `feature/aicc-session-creator-acl` `2daccf2`／`0.30.0-AICC`，工作區乾淨 |
| 0.30.0 與主線 | 超前 `aicc/main` 1 commit。Owner 2026-12-22 已回「測試ok」。FEATURE_LOG 記尚未合併主線。 |
| 本次分支 | `feature/aicc-instructor-lifecycle`，自 `0.30.0-AICC` 開出 |

**技術決策：** 以 0.30.0 為開發基準。R05 要求「建立者 ACL 不擴大、資格判定看指定講師」，0.30.0 已把管理 ACL 與統計口徑分開。若改回 0.29.9 會回退 Owner 已驗收行為。不自行合併主線。

## 2. 執行環境

| 項目 | 目標 | 本機現況 |
|------|------|----------|
| Moodle | 3.10.4 | QA 目錄 `D:\aicc-moodle-qa\moodle` 存在；目前安裝外掛 `0.29.9-AICC` |
| PHP | 7.2.24 | 主機 CLI 為 PHP 8.3.30。QA PHP 7.2 runtime **NOT VERIFIED**（本輪盤點時 `docker` 不在 PATH） |
| MariaDB | 10.3.28 | QA compose 使用 MariaDB 10.3；本輪未啟動、未連線 |

## 3. 版本與資料庫

- 外掛：`local_tm_certification` `0.30.0-AICC`／`2026121801`
- `install.xml` 23 張表，表名皆 ≤ 28
- 最近 schema savepoint：`2026121600`（講師帳號橋接表）
- 講師資格相關表：
  - `local_tm_cert_instlvl`：每人每級 `active`，無取得日、無效期欄
  - `local_tm_cert_instrcert`：每人一筆 `certifiedat`／`renewedat`
  - `local_tm_cert_sessions`：`certlevel`、`instructorid`、`createdby`、`starttime`、`endtime`、`status`（1 開放／0 結束）。**無場次類型、無取消狀態**
  - `local_tm_cert_enrols`：名冊、術科分數
- 效期目前**不落地**，每次讀取由 `catalog_manager::get_instructor_unified_status()` 計算

## 4. 權限

- 邏輯身分：`manage`／`approve`／`instruct`／`examinee`
- 角色以設定中的 role id 對應，不寫死 shortname
- 無原廠講師／預備講師角色。符合 R05
- 0.30.0：場次管理 ACL＝指定講師或建立者；Dashboard 統計只計 `instructorid`

## 5. 帳密與橋接（不得破壞）

- 名冊建帳：`enrolment_manager::provision_or_link_user()`，Email 對既有帳號；新建才給考生編號與預設密碼
- 中／高級一般檢定目前**不新建帳號**
- `bridge\idlink::owns_credentials()`：整合講師禁止重設本地密碼
- 外部 auth（非 manual／email）略過預設密碼
- 講師角色由 `bridge\entitlement::grant_instructor_role()` 或設定的 `roles_instruct` 賦予
- 禁止寫入 `$CFG->forgottenpasswordurl`

講師認證班加入名冊時必須沿用上述保護，只**增加**講師角色，不得重設既有密碼。

## 6. 證書架構

- 學員證書：Moodle `mod_customcert`，對照等級課程。查看／下載走 `certificate_helper` 與 `downloadown=1`
- 講師「證書」目前只是資格文字與效期，**沒有** PDF 模板引擎
- 公開查詢：登入頁帳號查詢（預設關閉），回傳已核發學員證書。無 Google Sheets 串接
- Customcert 中文字型與日期修正屬另一產品包 `3.10.2-tm.20261223`，本次不重做

## 7. 既有功能對照本次規格

| 規格 | 現況 |
|------|------|
| R01 學員搜尋 | Admin 已有「學生明細」搜尋。講師左側「學員」分類目前只有批次下載證書。學員端無搜尋。 |
| R02 Google Sheets | 取消。外掛內無證書用 Sheets。 |
| R03 講師證書引擎 | 無。 |
| R04 Favicon | 無。外觀設定已有登入 Logo 上傳。Moodle 3.10 `favicon()` 取 Theme 圖，不可改 Theme／Core。 |
| R05 效期 | 已有統一效期與最高等級。授課展延是「最後授課日當起算日」的即時推算，不是到期日判定。月份仍分三級設定。 |
| R06 學員證書頁按鈕 | `my_certificates.php` 對所有角色輸出「檢定儀表板」按鈕。左側 Panel 入口另存。 |
| R07 講師認證班 | 無場次類型。名冊／筆試／術科可沿用。無試教欄。 |
| R08 講師資格頁／影片 | 無獨立「講師資格」入口。無影片提交。 |
| R09 Admin 審核 | 「講師等級授權與效期」可手動授權與改日期。無影片審核。 |
| R10 待審核數字 | 無。 |

## 8. 場次資格閘門

`session_manager::validate_session_data()` 已檢查**指定講師**是否具該等級且未過期。建立者效期目前不擋建立。與 R05 方向一致。

缺口：

- 未檢查「授課期間必須落在指定講師有效期限內」
- 講師下拉仍列出已過期但已授權講師，存檔才拒絕
- pending（無日期）目前可被指定

## 9. 上傳限制

外掛既有上傳上限遠小於 500 MB（登入 Logo 500 KB、遷移包 256 MB）。500 MB 影片取決於正式站 PHP／Apache／Moodle `maxbytes`。需 Owner 實機確認，必要時由 Owner 改主機設定。
