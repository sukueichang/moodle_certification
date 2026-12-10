# 測試證據 — AICC UI P1＋P2（0.14.0-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.14.1-AICC`（`2026120811`）最終驗收版 |
| 狀態 | **Owner 人工驗收通過**（見 `ACCEPTANCE_P1_P2.md`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| 基準保留 | V2 `b7e6339`／既有 V2／P1–P2 ZIP **未覆蓋** |

## 靜態／安全

| 項目 | 結果 |
|------|------|
| PHP lint（appearance_manager／appearance／index／dashboard_helper／lib／upgrade） | Pass |
| 任意 CSS／腳本注入入口 | **無**（僅 hex／clamp／白名單 enum） |
| 外觀設定與權限／通知／公開查詢混頁 | **無** |
| CSS 作用域 | `.aicc-scope`／`.aicc-shell`／`.aicc-home-wrap`／`body.aicc-dash-page` |
| 字體 CDN | **已移除**；僅站內 WOFF2 |
| 業務 API／權限／資料邏輯 | **未改** |

## 三角色 Dashboard（本機／測站 Owner 驗）

| 角色視圖 | 預期 | 證據狀態 |
|----------|------|----------|
| manage | 殼層＋KPI＋設定群「外觀」捷徑；tokens 套用 | 待 Owner 上傳測站後截圖 |
| instruct | 殼層＋講師導覽；無外觀捷徑（無 manage） | 待 Owner |
| examinee | 殼層＋學員導覽 | 待 Owner |

## Owner 最少驗收操作

1. 上傳本輪 ZIP → 升級外掛至 `0.14.0-AICC` → 清快取。
2. 以 Admin／manage 開啟首頁與 `/local/tm_certification/index.php`，確認 Dashboard V2 視覺＋字體載入（Network 見 `/fonts/*.woff2`）。
3. 開啟「外觀與設計系統」：改主色 → 預覽變色 →「確認套用」→ 重新開 Dashboard 仍為新色。
4. 「恢復原廠」→ Dashboard 回預設；「復原上一次」還原剛改的色。
5. 以講師／學員帳各看一次 Dashboard（僅視覺，業務功能不變）。
