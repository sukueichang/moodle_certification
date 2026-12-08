# 工程測試及回歸驗收報告 — P6＋P7 RC（0.18.0-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.18.0-AICC`（`2026120817`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| Commit | `9431bcfb898e248dbd5a310d5551199ef4faf30f` |
| 前置 | P5 最終驗收 `0.17.1-AICC`／`60de2f8` |

## Phase 6 交付摘要

- 新增 AICC 設定中心 hub：`admin/settings_center.php`
- U24–U28 AICC 設定頁（共用同一 plugin config；保留 `settings.php` native）
- 外觀後台納入 App Shell＋設定中心導覽
- Sidebar Settings 分組由 `admin_menu::GROUP_SETTINGS` 驅動（U29 結構保留）

## 工程套件結果

| 套件 | 結果 |
|------|------|
| PHP lint（P6 新頁＋helper＋appearance） | Pass |
| `php tools/aicc_p6_settings_center_regression.php` | Pass |
| `php tools/aicc_p4_icon_font_regression.php` | Pass（P4 圖示不得復發） |
| `php tools/aicc_role_get_names_regression.php` | Pass（P5 TypeError 不得復發） |
| `php tools/aicc_account_query_load_regression.php` | Pass |
| `php tools/aicc_p5_ui_static_regression.php` | Pass |
| `php tools/aicc_p7_full_site_regression.php` | Pass（巢狀套件＋shell 覆蓋＋anti-regression） |

## 明確未退化（靜態／契約）

| 項目 | 證據 |
|------|------|
| 個資／隱私 ack／公開查詢閘門 | account_query 頁與回歸未改業務閘門 |
| API 契約檔 | 本 RC 未改 `api/v1` 行為 |
| 權限 | 設定頁 `moodle/site:config`；外觀 `manage|site:config` |
| 雙設定儲存 | 禁止第二套；AICC 寫入與 `admin_setting_*` 相同 keys |
| Moodle 3.10.4／PHP 7.2 語法 | lint＋role API 模擬 |

## 判定邊界

本報告覆蓋**可自主執行的工程回歸**。實機瀏覽器／角色／RWD／業務流程見 `PENDING_SITE_P6_P7.md` 與 `HUMAN_ACCEPTANCE_TEST_P6_P7.md`。  
**不得**僅以 PHP lint 或靜態套件通過視為全站人工驗收完成。
