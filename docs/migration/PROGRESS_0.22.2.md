# 0.22.2-AICC 開發與 Checkpoint 進度追蹤

- **版本**：`0.22.2-AICC`（`version = 2026121002`）
- **基線**：`0.22.1-AICC`（`feature/aicc-migration-0.22.1` @ `99ae30e`）
- **分支**：`feature/aicc-migration-0.22.2`
- **主控**：GM（Checkpoint 開發模式）
- **環境相容目標**：Moodle `3.10.4` / PHP `7.2.24` / MariaDB `10.3.28`
- **補匯入目標套件**：`mig_20261210_012407_d98642df`（Source Attendance Session ID `808`、`809` 與批次 #1 檢定場次 `attendancesessid` 關聯補正，不還原批次 #1）

## Checkpoint 總表

| CP | 範圍 | 狀態 | Commit | 驗證摘要 |
|---|---|---|---|---|
| C0 | 建立 `feature/aicc-migration-0.22.2`、升版 `0.22.2-AICC` (`2026121002`)、初始化紀錄 | 已完成 | `c9e3668` | version.php 2026121002 |
| C1 | 共用 `canonical_hash` 邏輯與全實體預覽／匯入比對口徑對齊（`enrols` 等） | 已完成 | `29add35` | 15 組共用 hash helper，php -l PASS |
| C2 | `attendance_sessions` 獨立遷移、`local_tm_cert_sessions.attendancesessid` 關聯回填／補正／衝突保護與 1x 統計修正 | 已完成 | `8df59f9` | Group 2b 獨立交易＋attendancesessid 回填/衝突保護＋1x 統計，php -l PASS |
| C3 | Dry-run 預覽完整對齊（獨立 `attendance_sessions`、`sessions` 關聯補正與衝突阻擋、`app_learners`、`attachments`） | 已完成 | `d487206` | 226/226 既有回歸全數通過 |
| C4 | 自動化測試（`aicc_0222_regression_test.php`＋既有回歸）、PHP 7.2／安全審查與 `TEST_REPORT_0.22.2.md` | 已完成 | `8487195` | 313/313 模擬測試＋95/95 lint PASS |
| C5 | Windows `tar.exe` 打包 `local_tm_certification_AICC_v0.22.2.zip` 與 `DELIVERY_0.22.2-AICC_20261210.txt` | 已完成 | 本次提交 | 135 entries / 0 `\` |
