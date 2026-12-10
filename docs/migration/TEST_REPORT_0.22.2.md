# 0.22.2-AICC 測試與安全審查報告

- **版本**：`0.22.2-AICC`（`version = 2026121002`）
- **基線**：`0.22.1-AICC`（`99ae30e`）
- **分支**：`feature/aicc-migration-0.22.2`
- **日期**：2026-12-10
- **目標環境**：Moodle `3.10.4` / PHP `7.2.24` / MariaDB `10.3.28`

> **測試類型嚴格區分聲明**：本報告明確區分「模擬自動化測試（Simulated）」、「靜態檢查與安全審查（Static）」與「真實 Moodle 環境 E2E（Real Moodle Environment）」，絕不混為一談。

---

## 1. 模擬自動化測試（Simulated — 313 / 313 PASS，0 FAILED）

| 測試套件 | 結果 | 驗證涵蓋範圍 |
|---|---|---|
| `tools/aicc_0222_regression_test.php` | **87 / 87 PASS** | T1 零學員／零點名／歷史（#809）與未來（#808）`attendance_sessions` 獨立遷移與 `attendancesessid`/`attendancecmid` 映射；T2 同日／同名場次 5 元組防誤合併；T3 批次 #1 → 批次 #2 同 ZIP 補匯入（不還原批次 #1）、`attendance_sessions` 1x 計數、`TOP_VS_SUMMARY_DIFF == 0`、補匯入後二次 Dry-run 零非預期新增／更新、批次 #2 安全還原不影響批次 #1；T4 來源 `attendancesessid = NULL` 保護既有有效關聯；T5 異常關聯衝突前後端雙重阻擋；T6 目標場次較新時僅補回缺失 `attendancesessid` 不覆寫較新欄位；T7 `enrols` `practicalscore`/`practicalpass` 預覽與實跑一致；T8 點名與術科出席分項關聯一致；T9 未對應 Attendance 活動之安全閘門阻擋。 |
| `tools/aicc_migration_import_test.php` | **93 / 93 PASS** | 0.22.0 既有全量遷移、加解密封存、結構檢查、Group 1–5 交易保護、防重／過期保護、備份失敗零寫入、安全還原回歸。 |
| `tools/aicc_0221_regression_test.php` | **133 / 133 PASS** | 0.22.1 既有 Grade Item #1163 授權略過、跨套件綁定防偽造、5 類考生編號衝突、6 欄統計、孤兒資料 A/B/C/Missing User 清理與原生 `quiz_delete_attempt`、帳號刪除生命週期回歸。 |

---

## 2. 靜態檢查與安全審查（Static — ALL PASS）

- **PHP 語法檢查（`php -l`）**：`local_tm_certification/` 全數 **95 / 95** 支 PHP 檔零語法錯誤。
- **PHP `7.2.24` 相容性掃描**：**0 違規**（確認無 `??=`、arrow function `fn(...)`、PHP 8 `match(...)`、`str_contains`/`str_starts_with`/`str_ends_with`、`readonly` 等語法；註：`context_matcher::match()` 為靜態方法定義非 PHP 8 表達式）。
- **資料庫與升級安全**：`0.22.2-AICC` 未異動 DB schema，未新增升級時自動修改正式資料的動作（嚴格遵守「不得在外掛升級時自動批次修改正式資料」）。
- **關聯與衝突安全審查**：
  - `local_tm_cert_sessions.attendancesessid` 嚴格透過 `$attsessidmap[$sattsessid]` 轉譯，絕不直接寫入來源站 ID。
  - 若目標站既有 `attendancesessid` 非空且與來源映射不一致，`preview_engine` 列為衝突（`can_import = false`）且 `importer` 拋例外回滾，無法繞過。
  - 既有正確關聯與較新欄位皆受保護不被覆蓋；所有 `attendance_sessions` 新增與 `local_tm_cert_sessions.attendancesessid` 補正均寫入 `local_tm_cert_mig_trk`，完整支援安全還原。
- **環境與版本隔離**：未修改 Site A、未修改 Moodle Core/Theme、未操作 VM、未修改線上資料庫、未還原批次 #1、未覆蓋既有保留 ZIP、未合併或建立正式 Tag。

---

## 3. 真實 Moodle 3.10.4 環境 E2E（Real Moodle Environment — PASS，Owner 實機驗收通過）

- **狀態**：**PASSED**（2026-12-10，由 Owner 於 AICC 正式站實機完成並核准結案）。
- **實機驗收結果**：
  1. `0.22.2-AICC`（`2026121002`）於 AICC 正式站安裝升級成功，未自動異動既有資料。
  2. 使用原始正式資料套件 `mig_20261210_012407_d98642df` 完成批次 #2 補匯入（不需還原批次 #1）。
  3. 來源 Attendance 場次 `#808`（初級 2026/12/19 14:03–18:03）與 `#809`（中級 2026/12/03 15:44–19:44）成功補建。
  4. 三筆檢定場次之 Moodle Attendance 關聯（`local_tm_cert_sessions.attendancesessid`）補正成功。
  5. 線上唯讀 CLI 抽查十筆檢定場次，全部 `LINKED OK`。
  6. Dry-run 預覽與實際匯入統計完全一致。
  7. AICC 前台 Attendance 場次顯示正常。
  8. 講師點名及出席型術科分項（〔參〕）同步正常。
  9. 相同 ZIP 重複匯入防重驗收通過（無非預期新增或更新）。
  10. 安全還原檢查通過（僅驗證未實際執行還原）。
  11. 批次 #1 與批次 #2 正式資料完整保留。
