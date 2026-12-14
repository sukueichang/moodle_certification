# Release 0.26.1-AICC — R01～R07 安全修補

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

承接 `0.26.0-AICC`（R01～R07），修正獨立安全性審查兩項發現。功能規格不變。

## 版本

| 項目 | 值 |
|------|-----|
| Release | `0.26.1-AICC` |
| version.php | `2026121402` |
| 開發分支 | `feature/aicc-r01-r07-dashboard-sessions` |

## 安全修補

| 嚴重度 | 問題 | 修復 |
|--------|------|------|
| High | 講師可竄改表單隱藏 `id`，覆寫他人場次後進入名冊 | `edit_session.php`：送出時要求 posted `id` 與 URL `id` 一致，並再次驗證場次歸屬 |
| Medium | 單筆／批次報名會覆寫既有帳號（含職員）的 `user.department` | `enrolment_manager::fill_department_if_empty`：僅在科系空白時寫入；新建帳號仍必填寫入 |

## 需求狀態

R01～R07 維持完成（見 `RELEASE_0.26.0.md`）。

## 升級／回滾

- 無新 DB 表；升級外掛即可
- 可自 `0.26.0` 直接升級；回滾至 `0.25.0-AICC` 或 `0.26.0-AICC` ZIP
