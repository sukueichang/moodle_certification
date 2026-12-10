# 證據

- 純規則：`docs/aicc/material-center/evidence/policy_test.json`（35 PASS / 0 FAIL）
- BUG-001：`docs/aicc/material-center/evidence/htmlspecialchars_array_test.json`（6 PASS / 0 FAIL）
- 0.23.2：`docs/aicc/material-center/evidence/0232_regression.json`
- 0.23.3：`docs/aicc/material-center/evidence/0233_regression.json`（15 PASS / 0 FAIL）
- 0.23.4：`docs/aicc/material-center/evidence/0234_regression.json`（15 PASS / 0 FAIL）
- P4 審查：`docs/aicc/material-center/P4_REVIEW.md`
- Owner 實機 0.23.4：30/30 PASS（2026-12-10）。細節 `docs/aicc/RELEASE_0.23.4.md`
- PHP `php -l`：0.23.4 變更檔 0 失敗（CLI 可為 PHP 8.3；語法維持 PHP 7.2）
- Moodle 3.10.4 實機：Owner 四輪驗收。靜態測試不可冒充未跑過的實機項。
- 仍為 **NOT TESTED（實機）**：無名冊 self／manual 越權、撤銷講師角色、教材操作前後 `user_enrolments` SQL。

## 靜態審查

- 檔案閘道先檢查授權，再檢查模組可見、小節可見、availability，然後才 `send_stored_file`。
- 頁面不輸出 `/pluginfile.php`。
- 導向目標只有 `materials.php` 或儀表板 `/`，不會指回 `course/view.php`。
- Quiz、Attendance、AJAX、Web Service、登入、pluginfile 不在導向名單。
- 滿版選擇器都帶 `body.aicc-plugin-page` 或 `body.aicc-native-activity`。
- 沒有 `.aicc-shell * { font-family }`。
- 收合仍只用按鈕 onclick，沒有再綁一層 document listener 去呼叫 `toggleFrom`。
