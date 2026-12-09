# Phase 9 — 安裝、啟用與回滾 SOP

**不覆蓋** `local_tm_certification_AICC_UI-test-RC.zip`。  
交付：

- `dist/aicc/local_tm_certification_AICC_Login-RC.zip`（0.21.0-AICC）
- `dist/aicc/local_tm_certification_AICC_Login-Rollback.zip`（功能基準 0.20.0；**較高** `version` 以便 Moodle 升級安裝）

還原點 Git：`aicc-pre-phase9-0.20.0`

---

## Owner 安裝 Login-RC

1. 測站備份外掛目錄 + DB（見既有 `INSTALL_AND_ROLLBACK.md` §0）。  
2. 上傳 `local_tm_certification_AICC_Login-RC.zip` → 升級。  
3. 確認 release＝`0.21.0-AICC`。  
4. **此時仍使用原生登入**（自訂登入預設關）。  
5. 以管理員登入 → 檢定 Appearance →「登入頁」→ 預覽 → **啟用 AICC 自訂登入頁**。  
6. 另開無痕視窗驗登入／查詢／登出。

## 緊急復原（可直接複製）

在 Moodle 根目錄：

```bash
php local/tm_certification/cli/emergency_restore_login.php
php admin/cli/purge_caches.php
```

狀態檢查：

```bash
php local/tm_certification/cli/emergency_restore_login.php --status=1
```

然後開啟原生：`{wwwroot}/login/index.php`

Admin 一鍵：Appearance → 登入頁 →「關閉 AICC 自訂登入」。

## Rollback ZIP（升級相容、禁止改 DB version／禁止卸載）

適用：已裝 0.21.0 Login-RC，要回到 **0.20.0 功能集**（無登入接管程式），且 Moodle 要求 version **遞增**：

1. 先執行緊急復原 CLI（確保 `alternateloginurl` 非外掛登入）。  
2. 上傳 `local_tm_certification_AICC_Login-Rollback.zip`（內含較高 `plugin->version`，release 標示 rollback）。  
3. 網站管理 → 通知 → 升級。  
4. 確認儀表板／證書縮圖仍可用；登入為原生。  
5. **禁止**：手動改 `mdl_config_plugins` version、卸載外掛、DROP 表。

## 模擬自訂登入故障

1. 啟用自訂登入。  
2. 暫時將 `login.php` 改名（僅拋棄式測站）或 CLI 復原。  
3. 確認 CLI 可恢復原生入口。
