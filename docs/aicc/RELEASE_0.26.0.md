# Release 0.26.0-AICC — R01～R07

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

## 版本

| 項目 | 值 |
|------|-----|
| Release | `0.26.0-AICC` |
| version.php | `2026121401` |
| 基準 | `aicc/main` @ `df982df`（`0.25.0-AICC`） |
| 開發分支 | `feature/aicc-r01-r07-dashboard-sessions` |

## 需求完成矩陣

| 編號 | 狀態 | 摘要 |
|------|------|------|
| R01 | 完成 | 登入頁 TC｜TM 雙 Logo，獨立上傳／移除／高度 |
| R02 | 完成 | 講師／學員共用時間篩選；Admin 本版不動 |
| R03 | 完成 | 四張統計卡可點開 Raw Data，與篩選／口徑一致 |
| R04 | 完成 | 講師直接新增場次；申請／審核入口停用；歷史保留 |
| R05 | 完成 | 必填驗證前後端一致，指出缺欄並保留已填 |
| R06 | 完成 | Dashboard 全站場次可見；操作權不擴大 |
| R07 | 完成 | 單筆／批次科系必填寫入 `user.department`；不補歷史 |

## 主要程式變更

- 新增 `dashboard_date_filter.php`；擴充 `instructor_stats` 日期與明細
- Dashboard instruct／examinee：篩選、統計明細、全站場次列表
- `edit_session.php` 開放講師新增；申請／審核停用
- Appearance／login：TM Logo filearea
- enrol／batch：科系必填

## 已知限制

- Admin Dashboard 時間篩選留待後續版本（刻意沿用本版共用元件）
- 本機無 Moodle 實機；Owner 負責安裝與三角色畫面驗收
- 雲端平行代理若另開分支，以本分支為準，勿直接合併衝突分支

## 升級／回滾

- 無新 DB 表；升級外掛即可
- 回滾至 `0.25.0-AICC` ZIP；登入 TM Logo 設定會一併消失（檔案區可殘留，不影響舊版）
