# P4 補充審查（0.23.1-AICC）

基準：`aicc/main` `3edbe7f`（0.22.2-AICC）。審查對象：`feature/aicc-material-center-layout-language`。

獨立審查：[Security Review](a2eb68da-845d-4108-a66e-7210b9b1c057)、[Bugbot](e3c19c70-b156-47ff-aba8-cb03a6e3379f)。

## 1. Enrolment 路徑

建立：`enrolment_manager::sync_moodle_enrolment(..., 'enrol')`，由核准名冊 `add_to_session`、講師 `unlock_level_course`／`sync_instructor_access` 呼叫。

取消：同一函式 `'unenrol'`，由名冊 `cancel_enrolment($id, true)`／`remove_from_roster`、以及講師區撤銷時取消 instructor zone。

識別：無法識別外掛自己建立的 enrolment。查詢是「該課任何 `enrol=manual` 的 user_enrolments」。0.23.0 GET reconcile 會誤拆既有選課，0.23.1 已刪除。

教材清單、預覽、下載：0.23.1 不再寫入 enrolment。

## 2. 原生檔案

`after_require_login`（Moodle 3.7+）攔截 mapped 課程的 pluginfile、tokenpluginfile、resource／folder／url。Quiz、Attendance、未對應課程、管理員不攔截。

## 3. 永久授權 `status = 1`

場次結束只改 `local_tm_cert_sessions.status`。通過／未通過只改 `practicalpass`。遷移／差異匯入寫入來源 status，缺值預設 1。同一等級多筆名冊：取消其中一筆，其餘 status 1 仍授權。會撤銷授權的既有流程只有名冊取消／移除。

## 4. 本機 Moodle

本機無 Docker、無 PHP 7.2、無 MariaDB 10.3、無 Moodle 3.10.4 原始碼樹。未建立實機環境，未使用正式資料。

## 5. 修復

- 刪除 GET enrolment 寫入。
- 新增 `material_guard` + `after_require_login`。
- 未對應課程不再導向。
- Quiz／Attendance 不隱藏 drawer。
- 講師身分撤銷不再 bulk unenrol 等級課程。
