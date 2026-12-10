# 接手

- 已結案版本 `0.23.4-AICC`（`2026121007`），已驗收 Commit `3cfb97e`，Tag `aicc-v0.23.4`。紀錄：`docs/aicc/RELEASE_0.23.4.md`。
- 授權規則在 `classes/material_policy.php`；原生檔攔截在 `classes/material_guard.php`（`after_require_login`）。不得在 GET 取消 enrolment。
- 個人設定：`account.php`。不授予 `editownprofile`。
- 場次身分證補登：`admin/roster.php` + `admin/nid_roster_ajax.php` + `classes/national_id_roster.php`。名單不輸出既有字號。
- 不要改 `theme/aicc`、Moodle Core、Site A 分支。
- 不要把 NOT TESTED 改成 PASS。
- Feature Branch 與 Site A worktree 在 Owner 確認正式站部署前不要刪。
