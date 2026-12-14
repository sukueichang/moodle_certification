# RELEASE 0.26.5-AICC

**版本：** `0.26.5-AICC`（`$plugin->version = 2026121407`）  
**分支：** `feature/aicc-r01-r07-dashboard-sessions`  
**基準：** 0.26.4-AICC（R08～R10 Owner 實機通過）  
**範圍：** 僅 R11～R13。未改 Theme／Core；未合併 `aicc/main`；未建 Tag；未部署。

## 變更摘要

| ID | 內容 |
|---|---|
| R11 | 新增學員頁顯示緊湊場次摘要（編號／等級／日期時間／講師／場地／人數）；單筆與批次共用 |
| R12 | 移除單筆／批次「預覽上傳」外層 `aicc-sticky-actions`；修正 mform submit 多餘邊框／陰影／標籤欄 |
| R13 | 批次提示改為「匯入欄位」＋「注意事項」分塊；Owner 核定文案；en／zh_tw／zh_cn |

## 視覺驗收（隔離 harness）

- 頁面：`docs/aicc/visual_harness/enrol_r11_r13_0.26.5.html`
- 桌面：`dist/aicc/evidence/0.26.5/enrol-r11-r13-desktop.png`（1280×900）
- 手機：`dist/aicc/evidence/0.26.5/enrol-r11-r13-phone.png`（390×844 @2x → 780×1988）
- 計算樣式：`afterBorder=none`、`btnH=40px`；修正前 sticky 仍有邊框對照
- Moodle 實機：**NOT VERIFIED**（本輪未授權 VM／部署）

## 回歸（程式層）

- 預覽／匯入邏輯未改（僅表單 chrome 與提示文案）
- 預覽確認多按鈕列仍使用 `aicc-sticky-actions`
- 「我的開課」「返回名單」保留
- CSS 經 `dashboard_helper::asset_url`（version／mtime）載入

## 安裝包

見 `dist/aicc/DELIVERY_0.26.5-AICC_*.txt`。
