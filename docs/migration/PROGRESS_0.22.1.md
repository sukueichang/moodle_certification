# 0.22.1-AICC 開發進度與 Checkpoint 紀錄

- **分支**：`feature/aicc-migration-0.22.1`（自 `0.22.0-AICC` 基線 `0054dd2` 切出）
- **版本**：`0.22.1-AICC`（`2026121001`）
- **相容環境**：Moodle `3.10.4` / PHP `7.2.24` / MariaDB `10.3.28`
- **隔離原則**：不修改 Site A、不修改 Moodle Core/Theme、不操作 VM、不部署、不覆蓋既有 ZIP、不合併／不建正式 Tag。

## Checkpoint 進度表

| CP | 內容 | 狀態 | Commit | 驗證 |
|----|------|------|--------|------|
| C0 | 分支建立、升版 `0.22.1-AICC` (`2026121001`)、新增 `local_tm_cert_orphan_log` 稽核表（升級不自動清理）與既有鉤點盤點 | 已完成 | `c4339d8` | `php -l` PASS |
| C1 | 遷移授權略過機制（綁定站台＋套件＋Grade Item＋衝突明細）＋匯入前衝突安全閘門（前後端雙重阻擋） | 已完成 | `c062073` | `php -l` PASS |
| C2 | Dry-run 考生編號 5 類細分衝突＋6 欄一致報表（Add / Update / Skip / Stale Skip / Authorized Skip / Conflict） | 已完成 | `9c05196` | `php -l` PASS |
| C3 | 已刪除／不存在帳號殘存資料盤點與安全清理服務（`orphan_cleanup_manager.php`，原生 `quiz_delete_attempt`＋全量歷史保護＋獨立 `niduniq`/`pwbackup` 清理） | 已完成 | `31fef28` | `php -l` PASS |
| C4 | Admin 殘存資料管理 UI/UX（`admin/orphan_cleanup.php`、AICC Shell、選單與 `en`/`zh_tw`/`zh_cn` 三語） | 已完成 | `8846790` | `php -l` + 208/208 語系 PASS |
| C5 | 帳號刪除生命週期預防（`local_tm_certification_pre_user_delete`、`user_deleted` observer、`remove_from_roster` `niduniq` 清理） | 已完成 | `cf1790f` | `php -l` PASS |
| C6 | 完整自動化測試、安全審查、PHP 7.2 相容稽核、Regression 與 `TEST_REPORT_0.22.1.md` | 已完成 | `9210f68` | 226/226 模擬測試＋97/97 lint PASS |
| C7 | Windows `tar.exe` 打包 `local_tm_certification_AICC_v0.22.1.zip` 與交付清單 | 已完成 | 本次提交 | 135 entries / 0 `\` / 0 空目錄 |
