# 接手

- 分支 `feature/aicc-material-center-layout-language`，版本 `0.23.3-AICC`（`2026121006`）。供 Owner 第三輪實機驗收。
- 個人設定：`account.php` + `classes/account_settings.php`。不授予 `editownprofile`。登出仍原生 sesskey。
- 授權規則在 `classes/material_policy.php`，資料庫查詢在 `classes/material_access.php`。原生檔案攔截在 `classes/material_guard.php`（`after_require_login`）。不得在 GET 取消 enrolment。
- 頁面 `materials.php`，檔案 `material_file.php`，導向與 body class 在 `classes/app_frame.php`。
- 登入語言在 `login.php` + `classes/login_language.php`。登入後切換是 `lang_switch.php` 或個人設定語言分頁。
- 不要改 `theme/aicc`、Moodle Core、Site A 分支。
- 不要把 NOT TESTED 改成 PASS。
- Owner 驗收步驟在 `OWNER_ACCEPTANCE.md`。預設不需把 CSS 貼進 Theme；若 Theme 蓋過外掛樣式，把 `local_tm_certification/styles/aicc_app_frame.css` 整份追加到 Theme 進階自訂 CSS，並先備份原欄位。還原時刪掉該段。套用後到「網站管理 → 開發 → 清除所有快取」。
