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
| C5 | Windows `tar.exe` 打包 `local_tm_certification_AICC_v0.22.2.zip` 與 `DELIVERY_0.22.2-AICC_20261210.txt` | 已完成 | `3ae4d3a` | 135 entries / 0 `\` |
| **結案** | **Owner 正式站實機驗收通過、文件結案、合併 `aicc/main`、推送遠端與標籤 `aicc-v0.22.2`** | **已完成** | **正式結案** | **實機驗收全數通過（10/10 LINKED OK）** |

---

## 資料遷移系列開發歷程（0.22.0 → 0.22.1 → 0.22.2）與 Site A 隔離紀錄

| 版本 | 分支 | 外掛版本碼 | 核心交付與修復項目 | 狀態 |
|---|---|---|---|---|
| **Site A `0.12.12`** | `feature/site-a-migration-export`（Commit `149a453`、Tag **`site-a-v0.12.12`**，獨立 worktree，與 `aicc/main` 及 `master` 完全隔離） | `2026120920` | Site A 唯讀資料遷移匯出工具（`admin/migration_export.php`、`classes/migration/*`），產出符合 `MIGRATION_CONTRACT_V1` 之正式套件 `mig_20261210_012407_d98642df`；交付包 `local_tm_certification_SiteA_v0.12.12.zip`（62/62 檔逐位元一致驗證通過）。 | **正式結案（`site-a-v0.12.12`）** |
| **AICC `0.22.0-AICC`** | `feature/aicc-migration-import`（`0054dd2`） | `2026120920` | Site B 檢定資料遷移匯入主架構（`archive_store`、`package_validator`、`context_matcher`、`preview_engine`、`importer`、`importer_quiz_gac`、`restorer`、`admin/migration_import.php`）、新增 `mig_imp`/`mig_map`/`mig_trk` 三表、Group 1–5 原子交易、加密封存與安全還原。 | **已整併至 `0.22.2-AICC`** |
| **AICC `0.22.1-AICC`** | `feature/aicc-migration-0.22.1`（`99ae30e`） | `2026121001` | Grade Item 顯式授權略過（綁定來源站台＋Package ID，實機解決 `#1163` 四筆成績）、前後端衝突安全閘門、考生編號 5 類衝突分類、6 欄一致報表、Admin 已刪除帳號殘存資料安全清理（新增 `local_tm_cert_orphan_log`、原生 `quiz_delete_attempt()` 清理 `userid 6614`／Attempt `11293` 釋放考生編號 `115475`）、帳號刪除生命週期預防（`pre_user_delete`＋`user_deleted`＋`remove_from_roster`）。實機完成批次 #1 首次正式匯入。 | **已整併至 `0.22.2-AICC`** |
| **AICC `0.22.2-AICC`** | `feature/aicc-migration-0.22.2` → 合併 `aicc/main`、Tag `aicc-v0.22.2` | `2026121002` | `attendance_sessions` 獨立遷移（Group 2b，支援 0 學員／0 點名／歷史 `#809` 與未來 `#808`、5 元組防誤合併、1x 頂層略過統計）、`local_tm_cert_sessions.attendancesessid` 關聯映射與批次 #1 缺失關聯補正（不覆蓋既有關聯、不一致列衝突阻擋）、預覽／匯入共用 15 組 `canonical_hash`（修正 `enrols` 等全實體口徑）。實機以原 ZIP 完成批次 #2 補匯入，10/10 LINKED OK，Owner 核准正式結案。 | **正式結案（`aicc-v0.22.2`）** |
