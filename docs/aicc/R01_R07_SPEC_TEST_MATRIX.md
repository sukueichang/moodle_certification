# R01～R07 需求與測試對照矩陣

**基準：** `origin/aicc/main` @ `df982df`（`0.25.0-AICC` / `2026121113`）  
**開發分支：** `feature/aicc-r01-r07-dashboard-sessions`  
**前次盤點落差：** 工作樹曾停在 `0.23.4` 的 material-center 分支，缺少講師統計卡；實際功能在 `aicc/main` 的 `instructor_stats.php` + `dashboard_helper::render_dashboard_instruct_stats()`。

| 編號 | 既有錨點 | 主要改動檔 | 驗收重點 |
|------|----------|------------|----------|
| R01 | `appearance_manager` 單一 `login_logo`；`login_view` | appearance／login CSS／JS／語系 | TC／TM 並排（**R15 起無「｜」**）、獨立上傳移除高度、不影響 Dashboard brand |
| R02 | 無時間篩選；統計靠 `instructor_stats::summary` | 共用 date filter helper；`instructor_stats`；Dashboard instruct／examinee | 篩選同步更新四卡／月／等級／場次列表；Admin 不變 |
| R03 | 四張 `.aicc-stat-card` 不可點 | `dashboard_helper`；`instructor_stats` 明細 API | 點擊提示；明細與數值／篩選一致；僅本人成果 |
| R04 | `apply.php`＋`review.php`；Admin `edit_session.php` | 講師改走新增場次；停用申請／審核入口；通知 | 直接生效；可選其他講師；保留歷史申請；不擴大管理權 |
| R05 | 後端已驗證考場／講師／時間；前端弱 | `edit_session` 前後端一致提醒 | 指出缺欄；保留已填；Admin／講師共用 |
| R06 | 講師場次在 `my_courses`；Dashboard 學員僅本人報名 | Dashboard 全站場次列表＋R02 篩選 | 可見全站；操作權不擴大；個人統計仍本人 |
| R07 | `user.institution` 選填；無 department 寫入 | `enrol.php`；`batch_helper`；範本 | 科系必填；缺漏擋下；不補歷史 |

## 權限隔離（必測）

| 情境 | 預期 |
|------|------|
| 講師看他人場次 | 可見列表，無名單／成績／編輯 |
| 學員看未報名場次 | 可見列表，無報名外特權 |
| 講師統計卡 | 不含其他講師場次 |
| Admin Dashboard | 本版無時間篩選／無本需求改版（僅 R04 必要停用審核入口） |
