# U01–U38 規格追蹤矩陣（P6–P7 RC）

基準：`UI_UX_INVENTORY.md`。狀態定義：`SHELLED`／`PARTIAL`／`NATIVE_ONLY`／`EXCLUDED`／`NON_UI`。

| UID | 標題 | 狀態 | 主要證據 | 備註 |
|-----|------|------|----------|------|
| U01 | Full Dashboard | SHELLED | `index.php` | 內嵌等效 shell |
| U02 | Embedded Dashboard | SHELLED | `lib.php`／`dashboard_helper` | `render_home_panel` |
| U03 | 申請開課 | SHELLED | `apply.php` | P4 |
| U04 | 我的證書 | SHELLED | `my_certificates.php` | P3 |
| U05 | 成績結果 | SHELLED | `my_result.php` | P3 |
| U06 | QR 報到結果 | SHELLED | `checkin.php` | P3 |
| U07 | 場次列表 | SHELLED | `admin/sessions.php` | P4 |
| U08 | 場次編輯 | SHELLED | `admin/edit_session.php` | P4 |
| U09 | 申請審核 | SHELLED | `admin/review.php` | P4 |
| U10 | 考場管理 | SHELLED | `admin/venues.php` | P5 |
| U11 | 講師等級 | SHELLED | `admin/instructors.php` | P5 |
| U12 | 筆試術科設定 | SHELLED | `admin/assess_components.php` | P5 |
| U13 | 單筆報名 | SHELLED | `admin/enrol.php` | P4 |
| U14 | 批次報名 | SHELLED | `admin/enrol.php` | P4 |
| U15 | 場次名冊 | SHELLED | `admin/roster.php` | P4 |
| U16 | 名冊移除確認 | SHELLED | `admin/roster.php` | Confirm panel |
| U17 | 術科成績 | SHELLED | `admin/practical_scores.php` | P4 |
| U18 | 點名 QR | SHELLED | `admin/rollcall_qr.php` | P4 |
| U19 | 場次證書批次 | SHELLED | `admin/cert_batch.php` | P4 |
| U20 | 全站證書批次 | SHELLED | `admin/cert_batch_site.php` | P4 |
| U21 | 舊帳遷移 | SHELLED | `admin/legacy_name_migrate.php` | P5 |
| U22 | 帳號查詢管理 | SHELLED | `admin/account_query.php` | P5＋Hotfix |
| U23 | 身分證補登 | SHELLED | `admin/nationalid_backfill.php` | P5 |
| U24 | Dashboard 顯示設定 | SHELLED | `admin/settings_dashboard.php` | 與 Moodle native 共用 config |
| U25 | 等級對應課程 | SHELLED | `admin/settings_coursemap.php` | 同上 |
| U26 | 邏輯身分／角色 | SHELLED | `admin/settings_roles.php` | 同上 |
| U27 | 通知設定 | SHELLED | `admin/settings_notify.php` | 同上 |
| U28 | 外掛版本／關於 | SHELLED | `admin/settings_about.php` | 同上 |
| U29 | Moodle 導覽整合 | NATIVE_ONLY | `lib.php`／`admin_menu.php` | 結構保留；AICC Settings 分組已掛 |
| U30 | 共用舊樣式 | PARTIAL | `styles.css`＋DS | 舊規則並存 |
| U31 | Shell CSS／JS | SHELLED | `styles_dashboard.css`／`dashboard_shell.js` | DS 來源 |
| U32 | 通知／Alert | PARTIAL | `render_alert`＋Moodle notices | 並存 |
| U33 | 空狀態 | PARTIAL | `render_empty_state` | 多數頁已用 |
| U34 | 確認／破壞性操作 | PARTIAL | `render_confirm_panel` | 關鍵流程已用 |
| U35 | 表格 | PARTIAL | `render_data_table` | 部分手寫表殘留 |
| U36 | 表單 | PARTIAL | `ops_pages.css` mform | 不重寫核心 mform JS |
| U37 | 登入／帳號查詢 UI | EXCLUDED | Theme＋`api/v1` | 不改 Theme |
| U38 | Moodle 原生頁 | EXCLUDED | core | 不改核心 |

### 非 UI 端點（不計頁面改版）

`roster_export`／`cert_download`／`rollcall_qr_png`／`batch_template`／`check_candidateid`／`api/v1/*` → **NON_UI**（契約維持）。

### 設定雙路徑（U24–U28）

| AICC 頁 | Moodle native section | 儲存 |
|---------|----------------------|------|
| `settings_dashboard.php` | `local_tm_certification_dashboard` | 同 `dashboard_*` keys |
| `settings_coursemap.php` | `local_tm_certification_coursemap` | 同 `mapping_course_*` |
| `settings_roles.php` | `local_tm_certification_roles` | 同 `roles_*`／`auto_role_examinee` |
| `settings_notify.php` | `local_tm_certification_notify` | 同 `notify_*` |
| `settings_about.php` | `local_tm_certification_about` | 唯讀版本資訊 |
| `appearance.php` | （僅 AICC） | `appearance_settings` JSON |
| `settings_center.php` | hub | 不另存設定 |
