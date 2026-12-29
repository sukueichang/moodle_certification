# 0.32.0-AICC — 講師資格資訊及證書展示介面升級

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

基準：正式收版 `0.31.0-AICC`（`aicc/main` `6ed6bbf`）。

## Owner 回報

- 2026-12-29：「本批功能已完成 Owner 實機驗收，測試無誤，正式授權收版。」

## 本版納入

- 講師資格頁改為資格總覽、自動展延進度、本期認列授課場次與規則說明
- Admin 講師資格管理補上效期與展延說明，不新增設定
- 「我的證書」改為講師證書展示館，保留學員檢定證書列表
- Owner 實機後精簡證書操作與縮圖，並修正 Favicon 更換後的舊圖示快取
- 證書展示館改為左右雙欄：左側主證書約 750 px 寬，右側為縮圖列表，手機改上下排列
- 講師資格頁與 Admin 資格說明改用一致術語，並依實際資格狀態顯示影片操作說明
- UI 文案規範補強獨立文案品質審查，權威條文仍只維護在 `docs/aicc/UI_COPY_GUIDELINES.md`
- 修正批次證書 ZIP 下載：姓名欄位改用 Moodle 既有機制，下載內容不再混入除錯訊息

## 不改

- 資格判定、自動展延、影片審核、重新認證、資格晉升
- 講師證書模板、核發條件、存取權限
- 學員 Customcert

## 未改寫為 PASS

- 中級有效資格完整效期：本機沒有另備「中級且效期完整」講師
- 模板欄位更新後的預覽快取
- 證書背景載入失敗畫面
- `/favicon.ico` 與瀏覽器頁籤圖示延遲：外掛不能改 Moodle 根路徑
- 場次名冊 30 人批次 ZIP：本機可用場次最多 20 位已通過且可下載
- PHP 7.2.24
- Moodle 3.10.4／MariaDB 10.3.28 實機重核
- VM／正式站

## 安裝

上傳 `dist/aicc/local_tm_certification_AICC_v0.32.0_20261229.zip`，到網站管理 → 通知完成升級，再清快取。

- 檔案：`dist/aicc/local_tm_certification_AICC_v0.32.0_20261229.zip`
- 大小：36,603,682 bytes
- SHA-256：`F05DC6498866A7E15834F08761631953C999D7EDE0D0A46B78AE0668841B01CF`
- zip 內含 `\` 的路徑：0
- 根目錄：`local_tm_certification`
- 含 `version.php`：`0.32.0-AICC`（`2026122902`）
- ZIP 與工作區外掛：226/226 檔案 SHA-256 一致
- zip 不入庫

## 不做

- 不改 Moodle Core、Theme、VM、正式站
- 不合併 `master`、`site-a/main`、`auth/main`
- 不重新部署
- 不開始下一階段開發

## 收版

狀態：已結案。Owner 於 2026-12-29 回覆「本批功能已完成 Owner 實機驗收，測試無誤，正式授權收版。」已合併 `aicc/main` 並建立正式 Tag。結案不重新打包、不改已驗收產品程式、不操作 VM／正式站。

- 產品 commit：`842ad8e14ab2ebb7355ecc2831d30246d693f3b2`
- PR：[#24](https://github.com/sukueichang/moodle_certification/pull/24)，已合併至 `aicc/main`
- 合併 commit：`a389322472b7a85ebc726bdf3d79c34b56e8ea54`
- 正式 Tag：`aicc-v0.32.0`，Annotated Tag，指向同一合併 commit
- Tag object：`e650e076ebeb05e00369276bad66a67c4d820689`
- 來源分支未刪除
- 只合併 `aicc/main`。未合併 `master`、`site-a/main`、`auth/main`
