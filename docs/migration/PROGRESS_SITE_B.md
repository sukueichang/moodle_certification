# Site B Migration Importer, Safe Restore & Admin UI — 開發進度與 Checkpoint 紀錄

- **分支**：`feature/aicc-migration-import`（基線 `e93021c` / `0.21.6-AICC` → `0.22.0-AICC` / `2026120920`）
- **對齊契約**：`docs/migration/MIGRATION_CONTRACT_V1.md`（`format_version = "1.0.0"`）與 Site A worktree（`feature/site-a-migration-export`）
- **相容限制**：Moodle `3.10.4` / PHP `7.2.24` / MariaDB `10.3.28`；不操作正式站、不操作 VM、不自行部署。

## 階段進度

| 階段 | 內容 | 狀態 | 驗證 |
|------|------|------|------|
| Stage 0（接手前） | `MIGRATION_CONTRACT_V1.md`、`version.php`、`install.xml`、`upgrade.php`、`archive_store.php`、`package_validator.php` | 已完成 | `php -l` PASS |
| Stage 1 | `archive_store.php` 補齊 `archive_exists`/`low_space_warning`、`context_matcher.php`、`preview_engine.php` | 已完成 | `php -l` PASS |
| Stage 2 | `importer.php`、`importer_quiz_gac.php`（匯入前加密備份、分組交易、追蹤與對照表寫入、AICC 保護） | 已完成 | `php -l` PASS |
| Stage 3 | `restorer.php`（安全檢核與反序批次還原） | 已完成 | `php -l` PASS |
| Stage 4 | `admin/migration_import.php`、`admin_menu.php`、`dashboard_helper.php`、`lang/{en,zh_tw,zh_cn}`（87 組語系鍵） | 已完成 | `php -l` PASS |
| Stage 5 | 自動化測試套件 `tools/aicc_migration_import_test.php`、PHP 7.2 語法稽核與審查 | 待執行 | — |
