# Site B Migration Importer, Safe Restore & Admin UI — 開發進度與 Checkpoint 紀錄

- **分支**：`feature/aicc-migration-import`（基線 `e93021c` / `0.21.6-AICC` → `0.22.0-AICC` / `2026120920`）
- **對齊契約**：`docs/migration/MIGRATION_CONTRACT_V1.md`（`format_version = "1.0.0"`）與 Site A worktree（`feature/site-a-migration-export`）
- **相容限制**：Moodle `3.10.4` / PHP `7.2.24` / MariaDB `10.3.28`；不操作正式站、不操作 VM、不自行部署。

## 階段進度

| 階段 | 內容 | 狀態 | 驗證 | Checkpoint |
|------|------|------|------|------------|
| Stage 0（接手前） | `MIGRATION_CONTRACT_V1.md`、`version.php`、`install.xml`、`upgrade.php`、`archive_store.php`、`package_validator.php` | 已完成 | `php -l` PASS | `554220f` |
| Stage 1 | `archive_store.php` 補齊 `archive_exists`/`low_space_warning`、`context_matcher.php`、`preview_engine.php` | 已完成 | `php -l` PASS | `554220f` |
| Stage 2 | `importer.php`、`importer_quiz_gac.php`（匯入前加密備份、分組交易、追蹤與對照表寫入、AICC 保護） | 已完成 | `php -l` PASS | `2eac4a3` |
| Stage 3 | `restorer.php`（安全檢核與反序批次還原） | 已完成 | `php -l` PASS | `2fc4b55` |
| Stage 4 | `admin/migration_import.php`、`admin_menu.php`、`dashboard_helper.php`、`lang/{en,zh_tw,zh_cn}`（87 組語系鍵） | 已完成 | `php -l` PASS | `323e14a` |
| Stage 5 | 自動化測試套件 `tools/aicc_migration_import_test.php`（88/88 PASS）、PHP 7.2 靜態稽核（15/15 PASS、0 違規、0 缺語系） | 已完成 | `88/88 PASS` | 本次提交 |

## 驗證摘要

- **自動化測試**：`php tools/aicc_migration_import_test.php` → **88 PASSED / 0 FAILED**
  - Archive Store 加解密／HMAC 竄改偵測／路徑穿越防護／磁碟統計
  - Package Validator v1.0.0 合法包與安全性阻擋（path traversal、backslash、非白名單、錯誤版本、SHA-256 竄改）
  - Context Matcher 跨站自然鍵對應與非檢定課拒絕、狀態指紋 `compute_state_fingerprint()`
  - Preview Engine 差異分類、T19 舊資料包 `STALE_SKIP`、帳號/Email 衝突、考生編號撞號、測驗結構不符阻擋
  - Importer Groups 1–5 完整寫入、AICC 保護表 0 異動、T14 部分失敗群組回滾含 `stored_file` 清除、T15 備份失敗零寫入中止
  - Safe Batch Restorer T16 安全反序還原、T24 匯入後異動阻擋、後續批次重疊阻擋、後續相依紀錄（`local_tm_cert_niduniq`）阻擋
- **PHP 7.2.24 靜態稽核**：15/15 檔 `php -l` PASS、0 項 PHP 7.3+/8.x 語法違規、87/87 語系鍵三語（`en` / `zh_tw` / `zh_cn`）完整同步。
