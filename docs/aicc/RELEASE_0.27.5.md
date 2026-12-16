# 0.27.5-AICC 正式發布紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

## Owner 結案（2026-12-16）

Owner 核准目前版本結案，並核准維持橋接現有啟用狀態。主要功能實機驗收已回報完成。未實際測試的項目保留原始紀錄，標記為 Owner 風險接受，不改寫成測試 PASS。完整區分見 `docs/p1-instructor-integration/P8_CLOSURE.md`。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.27.5-AICC` |
| Moodle version id | `2026121606` |
| 已驗收產品 Commit | `ea2659436dfdf8e0471963e550db81e4082df728` |
| Feature branch | `feature/instructor-bridge-aicc` |
| 合併目標 | `aicc/main` |
| Release Tag | `aicc-v0.27.5` |
| ZIP | `dist/release/aicc-0.27.5-AICC/local_tm_certification_AICC_0.27.5_2026121606.zip` |
| ZIP 大小 | 4,102,134 bytes |
| SHA-256 | `9F21DE0EDF84E0F92704C511127AABAD5BADE6DBEC6A49FF2D14BFFC33EDE706` |
| ZIP 反斜線路徑 | 0 |

搭配 auth：`auth_tm_instructor` `0.1.2-AICC`，正式 ZIP 在同一 AICC 交付目錄。先升 local，再裝 auth。

## 隔離

只合併 `aicc/main`。不合併 `master`、`site-a/main` 或 `auth/main`。未改 Moodle Core／Theme。結案不重包、不改產品程式。

## 已知限制

- LDAP 登入／SSO／欄位鎖定仍待實機驗證，Owner 風險接受。
- D15 掛站改密實機、D18 cron、D19 Web Service 檢查未在本次改寫為測試通過。
- Username 仍為事後還原；cron 每分鐘不是絕對時限保證。
- D19：Owner 維持目前正式站 Web Service 設定，不恢復 Token 撤銷開發。
