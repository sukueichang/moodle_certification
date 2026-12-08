# 測試證據 — AICC UI Phase 5 Hotfix U22（0.17.1-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.17.1-AICC`（`2026120816`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| 前置 | P5 `0.17.0-AICC`／`46ebd04` |
| Commit | `60de2f80d7fc96925433e653e1ab2c6ea319e50a` |
| 缺陷 | U22 `account_query.php` TypeError（`role_fix_names` arg2） |

## 根因與最早版本

| 項目 | 內容 |
|------|------|
| 錯誤呼叫 | `role_fix_names(null, true)` |
| Moodle 3.10.4 | `role_fix_names($roleoptions, context $context = null, …)` — arg2 不可為 boolean |
| 最早引入 | `0.13.2-AICC`／commit `0d03b4bb`（非 Phase 5） |
| P5 關係 | 僅 UI shell；驗收才測到 U22 |

## 工程測試

| 項目 | 結果 |
|------|------|
| PHP lint `account_query.php` | Pass |
| `php tools/aicc_role_get_names_regression.php` | Pass（外掛內全部 role_*_names） |
| `php tools/aicc_account_query_load_regression.php` | Pass（模擬 TypeError＋角色 id／localname／勾選／save／隱私門檻） |
| `php tools/aicc_p5_ui_static_regression.php` | Pass |
| `php tools/aicc_p4_icon_font_regression.php` | Pass |
| 權限／公開查詢開關／隱私 ack／業務邏輯 | **未改** |

## Owner 測站焦點

| 頁 | 重點 |
|----|------|
| U22 account_query | 頁面可開啟；角色清單顯示；既有勾選保留；儲存後仍生效；隱私 ack／enabled 行為不變 |

## 未開

Phase 6 設定中心整合。
