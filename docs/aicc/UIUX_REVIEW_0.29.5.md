# 0.29.5-AICC UI/UX 審查

範圍：本機 harness。Live Moodle 畫面 NOT VERIFIED。

瀏覽器：Cursor IDE browser。桌面 viewport `1440x900`，縮放 `devicePixelRatio = 1`。手機 viewport `390x844`。

獨立審查：[UI/UX 審查](000e1d2f-8a81-4ce5-8b05-8a8e75987fe5)。產品程式未因該審查修改。

## Panel 量測

完整數據見 `artifacts/aicc-admin-stats-0295/PANEL_MEASUREMENTS.json`。

修正前，所有 harness 頁的 computed width 都是 `248px`，bounding box 是 `249px`，因為右邊框在 content-box 外側。

修正後，`.aicc-shell__nav` 使用 `box-sizing: border-box` 與 `flex-shrink: 0`。九個頁面 computed width 都是 `248px`，bounding box 都是 `248px`。獨立審查複測結果相同。

講師、學員、合格考場、教材中心、我的開課、我的證書、學員證書下載、Admin 專注模式的主內容起點都是 `248`。

Admin 檢定儀表板在保留 Moodle 原生 chrome 時，主內容起點是 `369`，因為模擬的 `#region-main` 有內縮。這是專注模式關閉時保留原生管理介面的結果。專注模式開啟後，Admin 使用與其他 AICC 頁相同的滿版 shell，主內容起點為 `248`。

收合後合格考場 Panel 寬度 `76px`，主內容起點 `76`。

手機抽屜關閉時，各頁 computed width 都是 `280px`，且 `boxLeft` 在畫面外。診斷開啟 `is-nav-open` 後，合格考場 Panel 為 `280px`、`boxLeft` `0`。手機忽略桌面 `76px` 收合軌。

## 畫面

| 項目 | 結果 | 證據 |
|------|------|------|
| 管理統計卡不再有期間新增場次 | 本機 harness 通過 | `artifacts/aicc-admin-stats-0295/r05-r06-admin-cards-1440.png`、`review/review-desktop-1440-0295-cards.png` |
| 即將到期卡顯示「講師資格將於90天內到期」 | 本機 harness 通過 | 同上；手機 `review/review-mobile-390-0295-cards-expiring.png` |
| 資格正常、已到期卡沒有定義說明 | 本機 harness 通過 | 同上 |
| 學員證書下載頁沒有頂部搜尋／等級／返回卡片 | 本機 harness 通過 | `r08-cert-download-1440.png`、`review/review-desktop-1440-0295-cert.png` |
| 專注模式開啟顯示恢復入口 | 本機 harness 通過 | `r09-focus-on-1440.png`、`review/review-desktop-1440-0295-focus-on.png` |
| 專注模式關閉顯示「AICC 專注模式：關閉」 | 本機 harness 需 `menu=1` | `review/review-desktop-1440-0295-focus-off-menu.png` |
| 專注模式開啟顯示「AICC 專注模式：開啟」 | 本機 harness 需 `menu=1` | `review/review-desktop-1440-0295-focus-on-menu-full.png` |
| Panel 修正前 Admin／合格考場 | 已截圖 | `r10-before-admin-home-1440.png`、`r10-before-venues-1440.png` |
| Panel 修正後 Admin／合格考場／專注模式 | 已截圖 | `r10-after-*.png`、`review/review-desktop-1440-*.png` |
| 手機抽屜 | 關閉狀態與診斷開啟已截圖 | `review/review-mobile-390-venues.png`、`review/review-mobile-390-venues-drawer-open.png` |
| 0.29.4 圖表收合 | n=12 仍顯示「顯示更多」，可展開 12 列 | `0294-fold-regression-admin-n12.png`、`review/review-desktop-1440-monthly-fold-n12.png`、`review/review-desktop-1440-monthly-fold-n12-expanded.png` |

審查截圖目錄：`artifacts/aicc-admin-stats-0295/review/`。

## 審查缺口與主控複核

1. Panel harness 與 0.29.5 harness 沒有產品頁的側欄選單按鈕、關閉鈕與遮罩。獨立審查無法用使用者點擊開關抽屜。產品 `dashboard_helper` 仍輸出 `.aicc-shell__menu-btn`、`.aicc-shell__nav-close`、`.aicc-shell__backdrop`。Live Moodle 抽屜操作 NOT VERIFIED。
2. 0.29.5 harness 預設不帶 `menu=1`，帳號選單維持關閉。加上 `menu=1` 後，關閉狀態顯示「AICC 專注模式：關閉」，開啟狀態顯示恢復入口與「AICC 專注模式：開啟」。產品選單按鈕有點擊處理。
3. 手機寬度下 CSS 會把 `.aicc-user-menu__name` 做成 1px 視覺隱藏。Harness 按鈕沒有頭像，實測寬度 `8px`、高度 `36px`。產品選單會輸出 32px 頭像。主控在同一 harness 補上頭像後，按鈕實測 `40×38`。Live Moodle 手機選單 NOT VERIFIED。
4. Harness 頂部連結在手機換行。這是 harness 導覽，不是產品頁。

未確認的產品缺陷：卡片說明、期間新增場次空白卡、證書頁頂部卡片、恢復入口、桌面收合寬度、月圖「顯示更多」。

## NOT VERIFIED

- Live Moodle 三種語系瀏覽器分頁。
- Live Moodle Admin 專注模式登入、登出、重新整理、跨頁、重新登入、多管理員、角色切換。
- Live Moodle 講師與學員介面回歸。
- Live Moodle 手機側欄開關與帳號選單點擊。
- 真實 iOS／Android 與跨瀏覽器矩陣。
- Owner 提供的原始截圖未附在本次需求中，審查依規格文字與本機 harness。
