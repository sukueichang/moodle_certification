# AICC 講師認證與資格生命週期 — P0 索引

本目錄是 Owner 已確認規格（R01～R10）的 P0 盤點與後續開發依據。只適用 AICC 產品線。

| 文件 | 用途 |
|------|------|
| [P0_INVENTORY.md](P0_INVENTORY.md) | Git、版本、資料庫、權限、帳密、證書架構盤點 |
| [SPEC.md](SPEC.md) | 已確認業務規格與技術決策 |
| [DEV_PLAN.md](DEV_PLAN.md) | 分階段開發計畫與依賴 |
| [TEST_MATRIX.md](TEST_MATRIX.md) | 測試矩陣；未執行項不得標 PASS |
| [RISKS.md](RISKS.md) | 風險清單與需 Owner 操作項 |
| [OWNER_UAT.md](OWNER_UAT.md) | Owner 實機驗收清單 |

## 開發基準

- 本輪開發起點：`aicc/main`＝`0.29.9-AICC`（`70ccad4`），工作樹承接 Owner 已驗收的 `0.30.0-AICC`（`2daccf2`，場次建立者 ACL）
- 工作分支：`feature/aicc-instructor-lifecycle`
- Owner 於 2026-12-28 回覆「實機驗收完成，測試無誤。」正式收版版本為 `0.31.0-AICC`（`2026122801`）
- 已合併 `aicc/main`。產品 commit `b98d3f4`。合併 commit `93d8881`。Tag `aicc-v0.31.0`
- 不操作 VM／正式站，不合併其他產品線
