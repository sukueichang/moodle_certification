# 0.29.1-AICC 正式發布紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

## Owner 結案（2026-12-16）

Owner 完成最終實機複驗，九項全部通過，並授權正式收版及 R02 結案。未實際測試的個別技術項保留原始紀錄，標記為 NOT VERIFIED，不改寫成測試 PASS。完整區分見 `artifacts/aicc-r02-0291/R02-CLOSURE.md`。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.1-AICC` |
| Moodle version id | `2026121612` |
| 已驗收產品 Commit | `d3057e3efdb711b4c52d5bc9bbdd9405725c36b5` |
| Feature branch | `feature/aicc-r02-dashboard-phase1` |
| 合併目標 | `aicc/main` |
| Release Tag | `aicc-v0.29.1` |
| PR | [#15](https://github.com/sukueichang/moodle_certification/pull/15) |
| 合併 Commit | `d3f9ddafd1d99da74837f85ce3b9b5187a4efb60` |
| Tag 指向 | `d3f9ddafd1d99da74837f85ce3b9b5187a4efb60` |
| ZIP | `dist/aicc/local_tm_certification_AICC_v0.29.1_20261216.zip` |
| ZIP 大小 | 4,131,228 bytes |
| SHA-256 | `94F37C9D6E45AFFF5B09B2592C0D0A3425FDC6F6E61F6BA314983805E3A563CC` |
| ZIP 反斜線路徑 | 0 |
| ZIP 與產品 Commit | 換行正規化後 193/193 |
| 是否重新打包 | 否 |

## 規格

- R02-01～R02-13：Owner 驗收通過。
- R02-14：暫緩，維持現況。
- R02-15：調查結案，不修改。
- R02-16～R02-18：Owner 實機複驗通過。

## 隔離

只合併 `aicc/main`。不合併 `master`、`site-a/main` 或 `auth/main`。未改 Moodle Core／Theme。結案不重包、不改產品程式、不操作 VM、不重新部署。

先前 `0.27.5-AICC` 密碼同步與其他既有 AICC 功能完整保留。`0.29.0` 與 `0.28.0` ZIP 未覆蓋。

## 已知限制

- R02-14 考場維護列表整併暫緩，維持 `0.29.0` 現況。
- 個別技術未驗證項見結案紀錄，不視為測試 PASS。
- 正式站安裝與升級由 Owner 另行安排；本次結案不部署。
