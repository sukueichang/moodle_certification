# 證據

- 純規則：`docs/aicc/material-center/evidence/policy_test.json`（35 PASS / 0 FAIL）
- BUG-001：`docs/aicc/material-center/evidence/htmlspecialchars_array_test.json`（6 PASS / 0 FAIL）
- 0.23.2：`docs/aicc/material-center/evidence/0232_regression.json`
- 0.23.3：`docs/aicc/material-center/evidence/0233_regression.json`（15 PASS / 0 FAIL）
- P4 審查：`docs/aicc/material-center/P4_REVIEW.md`
- PHP `php -l`：本次變更的 17 個 PHP 檔，0 失敗（執行環境是 PHP 8.3 CLI，語法維持 PHP 7.2 可用範圍）
- `dashboard_shell.js`：`node --check` 通過
- Moodle 3.10.4 實機：沒有。不可把純規則測試說成實機測試。

## 靜態審查

- 檔案閘道先檢查授權，再檢查模組可見、小節可見、availability，然後才 `send_stored_file`。
- 頁面不輸出 `/pluginfile.php`。
- 導向目標只有 `materials.php` 或儀表板 `/`，不會指回 `course/view.php`。
- Quiz、Attendance、AJAX、Web Service、登入、pluginfile 不在導向名單。
- 滿版選擇器都帶 `body.aicc-plugin-page` 或 `body.aicc-native-activity`。
- 沒有 `.aicc-shell * { font-family }`。
- 收合仍只用按鈕 onclick，沒有再綁一層 document listener 去呼叫 `toggleFrom`。
