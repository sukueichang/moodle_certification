# 0.29.9-AICC — Classic 專注模式隱藏原生左側區塊欄

基準：`0.29.8-AICC`。只處理 Owner 再次回報的 R09。R10 依 Owner 回報「講師檢定儀表板與合格考場的 Panel 寬度一致了」視為本次通過，沒有再改 Panel 寬度。

## Owner 回報

- 專注模式，左側 panel 還在。
- 講師檢定儀表板與合格考場的 Panel 寬度一致了。

## 為什麼 0.29.8 本機通過仍不夠

0.29.8 的本機驗收只跑 Boost。Boost 的原生左側管理區是 `#nav-drawer`。隱藏抽屜並清掉 `body.drawer-open-left` 的 `margin-left` 之後，本機 Boost 的 AICC Panel 會貼齊左側。

Moodle 3.10 也有 Classic 主題。Classic 沒有 `#nav-drawer`。原生導覽與網站管理放在 `.columnleft`。既有規則只隱藏 Boost 抽屜，Classic 左側區塊欄仍顯示。

本機把 QA Moodle 暫時切到 Classic 後，Admin 專注模式重現：

| 頁面 | Classic 左側欄 | AICC Panel 左緣 | AICC Panel 寬度 | 主內容左緣 |
|---|---:|---:|---:|---:|
| Admin 儀表板，1440 | `.columnleft` 顯示，left 0，寬 288 | 288 | 248 | 536 |
| 合格考場，clientWidth 1430 | `.columnleft` 顯示，left 0，寬 286 | 286 | 248 | 534 |

Classic 主欄還使用 `flex: 0 0 80%` 或儀表板的 `flex: 0 0 60%`。只隱藏側欄、不改 flex，主欄仍會留下側欄寬度。

正式站、VM 的主題與畫面在修正當時沒有由本次作業直接檢查，維持 NOT VERIFIED。本機 Classic 重現的是「專注模式左側原生 Panel 還在」，而且 AICC Panel 被推到右側。這與 Owner 這次回報一致。不能用 Boost 本機結果代替 Owner 再次實機驗收。

## 修正

只改 `local_tm_certification/styles/aicc_app_frame.css`，規則仍只掛在 `body.aicc-plugin-page`：

- 隱藏 `.columnleft`、`.columnright`、`.blockcolumn`、`[data-region="blocks-column"]`。
- 把 Classic 主欄 `#region-main-box` 的 flex 改為可填滿剩餘寬度。

不改 Moodle Core 或 Theme。恢復 Moodle 管理模式後不加 `aicc-plugin-page`，Classic 左側欄回來。`/admin/search.php` 不是 AICC shell，專注模式開啟時仍維持原生管理畫面。

## 本機修正後量測

環境：`http://127.0.0.1:8080`，Moodle 3.10.4，PHP 7.2.34。不是正式站，也不是 VM。量測見 `artifacts/aicc-focus-panel-0299/MEASUREMENTS.json`。

Classic，Admin 專注模式：

- 儀表板：`.columnleft` `display:none`，寬度 0。AICC Panel left 0，寬 248。主內容 left 248。
- 合格考場與教材中心：同樣 left 0 / 248。
- 恢復 Moodle 管理模式後：沒有 `aicc-plugin-page`，外框 CSS 不再載入，navbar 回來，`.columnleft` 寬 286。
- 專注模式仍開啟時的 `/admin/search.php`：沒有 AICC shell，`.columnleft` 寬 286，網站管理入口仍在。

Classic，講師與學員：

- 儀表板與合格考場的 AICC Panel 都是 left 0、寬 248，`.columnleft` 隱藏。

Boost，Admin 專注模式，這次 CSS 變更後再量一次：

- 儀表板：`#nav-drawer` 隱藏，body margin 0，AICC Panel left 0，寬 248。
- 合格考場：同樣 left 0、寬 248。
- `/admin/search.php` 仍顯示 Boost 側板與網站管理。

本機測試結束後，QA 主題已切回 Boost。

## 不做

- 不改 R03～R08、統計公式、資格制度、權限、資料庫、時間篩選、圖表收合動畫。
- 不改 R10 已回報一致的 Panel 寬度。
- 不改 Moodle Core／Theme。
- 不操作 VM、正式站、正式資料庫。

## 安裝

上傳 `dist/aicc/local_tm_certification_AICC_v0.29.9_20261217.zip`，到網站管理 → 通知完成升級，再清快取。

- 檔案：`dist/aicc/local_tm_certification_AICC_v0.29.9_20261217.zip`
- 大小：4,141,299 bytes
- SHA-256：`CCB24856E85D6EDC2AF296CB0870D0DE9D9B45BE0C748A30D554A0AF048E3DF4`
- zip 內含 `\` 的路徑：0
- 根目錄：`local_tm_certification`
- 含 `version.php`
- ZIP 與工作區外掛：196/196 位元組一致
- 是否重新打包：否

獨立程式審查與獨立 UI/UX 審查的本機結果見對應審查紀錄。

## 收版

狀態：已結案。Owner 於 2026-12-17 回覆「這版ok了, 請收版」。

- 產品 commit：`94673c732c5cd4eb9d6cbf145f5b58f84a112ef8`
- PR：[#19](https://github.com/sukueichang/moodle_certification/pull/19)，已合併至 `aicc/main`
- 合併 commit：`5d979fbe2d91548e89bcbc901dc5621030c2aacf`
- 正式 Tag：`aicc-v0.29.9`，Annotated Tag，指向同一合併 commit
- Tag object：`24c004a6b64a7d4dfc8c2eb956312d9bd8c564be`
- 來源分支未刪除
