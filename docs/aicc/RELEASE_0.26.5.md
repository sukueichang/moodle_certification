# RELEASE 0.26.5-AICC

**版本：** `0.26.5-AICC`（`$plugin->version = 2026121408`）  
**分支：** `feature/aicc-r01-r07-dashboard-sessions`  
**基準：** 0.26.4-AICC（R08～R10 Owner 實機通過）  
**範圍：** R11～R14。未改 Theme／Core；未合併 `aicc/main`；未建 Tag；未部署。

## 變更摘要

| ID | 內容 |
|---|---|
| R11 | 新增學員頁顯示緊湊場次摘要（編號／等級／日期時間／講師／場地／人數）；單筆與批次共用 |
| R12 | 移除單筆／批次「預覽上傳」外層 `aicc-sticky-actions`；修正 mform submit 多餘邊框／陰影／標籤欄 |
| R13 | 批次提示改為「匯入欄位」＋「注意事項」分塊；Owner 核定文案；en／zh_tw／zh_cn |
| R14 | 學員 Dashboard 時間篩選移入「所有檢定場次」區塊（標題下、列表上）；證書區不受影響；講師／Admin 不變 |

## 需求完成矩陣

| ID | 狀態 | 驗收重點 |
|---|---|---|
| R11 | 完成 | enrol 場次摘要；單筆／批次共用；按鈕保留 |
| R12 | 完成 | 單一「預覽上傳」無 sticky 雙重 chrome |
| R13 | 完成 | 匯入欄位／注意事項分塊；三語系 |
| R14 | 完成 | 學員篩選僅在場次區塊內；證書區上方無篩選；講師頂部篩選＋場次內無第二組 |

## 視覺驗收（隔離 harness）

- Enrol（R11～R13）：`docs/aicc/visual_harness/enrol_r11_r13_0.26.5.html`
  - 桌面／手機：`dist/aicc/evidence/0.26.5/enrol-r11-r13-*.png`
- 學員 Dashboard（R14）：`docs/aicc/visual_harness/examinee_filter_r14_0.26.5.html`
  - 桌面／手機：`dist/aicc/evidence/0.26.5/examinee-r14-*.png`
- Moodle 實機：**NOT VERIFIED**（本輪未授權 VM／部署）

## 回歸（程式層）

- 預覽／匯入邏輯未改（僅表單 chrome 與提示文案）
- 預覽確認多按鈕列仍使用 `aicc-sticky-actions`
- 「我的開課」「返回名單」保留
- R14 未改 `dashboard_date_filter` 計算；講師 `render_dashboard_instruct_stats` 仍為頂部單一篩選
- CSS 經 `dashboard_helper::asset_url`（version／mtime）載入；R14 間距限 `.aicc-panel--examinee-sessions`

## 安裝包

見 `dist/aicc/DELIVERY_0.26.5-AICC_*.txt`。
