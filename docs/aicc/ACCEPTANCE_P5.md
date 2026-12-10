# Phase 5 人工驗收紀錄（Admin 管理工具）

| 欄位 | 內容 |
|------|------|
| 狀態 | **人工驗收通過**（Owner 確認；含 U22 Hotfix） |
| 確認日期 | 2026-12-08 |
| 功能驗收版 | `0.17.0-AICC`（`2026120815`）／Commit `46ebd04` |
| 最終驗收版 | `0.17.1-AICC`（`2026120816`）／Commit `60de2f8`（U22 role_get_names Hotfix） |
| Docs commit | `c26f9b9` |
| 分支 | `feature/aicc-dashboard-ui-preview` |

## 保留產物（不得覆蓋）

| 產物 | 路徑 |
|------|------|
| P5 ZIP | `dist/aicc/local_tm_certification_AICC_UI-test-P5_v0.17.0-AICC_20261208.zip` |
| P5 SHA-256 | `87cb932194d4943a15510e9f1e878db589cc5c552988095b55025181cfbdcd7a` |
| P5 Hotfix ZIP | `dist/aicc/local_tm_certification_AICC_UI-test-P5-Hotfix_v0.17.1-AICC_20261208.zip` |
| Hotfix SHA-256 | `6ec1cdf6219f78f0a321b346324502525e004b2f590f3d9735faefdd67839d75` |
| 測試證據 | `docs/aicc/TEST_EVIDENCE_P5.md`；`docs/aicc/TEST_EVIDENCE_P5_HOTFIX.md` |
| 回歸 | `tools/aicc_p5_ui_static_regression.php`；`tools/aicc_role_get_names_regression.php`；`tools/aicc_account_query_load_regression.php` |
| 範圍 | U10–U12、U21–U23；Hotfix BUG-20261208-AICC-03 |

## 授權續行

Owner 確認後授權執行 **Phase 6＋Phase 7**（設定中心＋全站整合／回歸）。
