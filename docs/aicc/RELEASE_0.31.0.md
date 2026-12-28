# 0.31.0-AICC — 講師認證、資格生命週期與學員搜尋

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

基準：`aicc/main` 原為 `0.29.9-AICC`。本輪承接 Owner 已驗收的 `0.30.0-AICC` 場次建立者 ACL，再完成講師認證與資格生命週期。

## Owner 回報

- 2026-12-28：「實機驗收完成，測試無誤。」

## 本版納入

- 0.30.0 場次建立者與指定講師同等管理權；統計仍只計指定講師
- 講師認證班、資格效期、影片審核、講師證書引擎與相關修正
- 講師學員搜尋改為全站唯讀查詢，並修正筆試歸屬、未結束場次狀態、場次起迄顯示
- 學員搜尋成績空狀態與文案：尚無成績、檢定中只用在資格與檢定結果
- UI 文案規範寫入 `docs/aicc/UI_COPY_GUIDELINES.md`，並納入後續 UI/UX Review

## 未改寫為 PASS

- 歷史參／缺：本機 QA 未安裝出席模組
- 術科已有結果但無數字分數：本機沒有可歸屬實機列
- PHP 7.2.24、正式站 SSO／帳密同步、正式站 500 MB 上傳容量：本次作業未重跑
- R04 母子站四格比對：未實作
- 待審核且高級條件未符合時停用通過：本輪結束時無待審影片可重跑

## 延後

- 安裝升級頁遠端 pluginfo `cURL Error 6`：Owner 指示下一版再處理

## 安裝

上傳 `dist/aicc/local_tm_certification_AICC_v0.31.0_20261228.zip`，到網站管理 → 通知完成升級，再清快取。

- 檔案：`dist/aicc/local_tm_certification_AICC_v0.31.0_20261228.zip`
- 大小：36,591,041 bytes
- SHA-256：`BFB905B4FA4E4E3C293424E2D9C4AA4334610EB6E74986C6DF6FE33CCA3EE228`
- zip 內含 `\` 的路徑：0
- 根目錄：`local_tm_certification`
- 含 `version.php`：`0.31.0-AICC`（`2026122801`）
- ZIP 與工作區外掛：223/223 檔案大小一致
- zip 不入庫

## 不做

- 不改 Moodle Core、Theme、VM、正式站
- 不合併 `master`、`site-a/main`、`auth/main`
- 不重新部署

## 收版

狀態：已結案。Owner 於 2026-12-28 回覆「實機驗收完成，測試無誤。」已合併 `aicc/main` 並建立正式 Tag。結案不重新打包、不改已驗收產品程式、不操作 VM／正式站。

- 產品 commit：`b98d3f4d2294b4ccdb6182c62ba7625bb3d667b9`
- 0.30.0 產品 commit：`2daccf2fb3e21dc7d7b399da3563cceac6732e8c`（已包含於本版）
- PR：[#22](https://github.com/sukueichang/moodle_certification/pull/22)，已合併至 `aicc/main`
- 合併 commit：`93d888180e3547888ad4b0043ea551a1c7009f76`
- 正式 Tag：`aicc-v0.31.0`，Annotated Tag，指向同一合併 commit
- Tag object：`865245a6467b71e739c42fb3f8f8247db4900c0d`
- PR [#21](https://github.com/sukueichang/moodle_certification/pull/21)（0.30.0）因 `2daccf2` 已隨本版進入 `aicc/main`，由 GitHub 標為已合併。未另開合併 commit，也未改寫 Tag。
- 來源分支未刪除
- 只合併 `aicc/main`。未合併 `master`、`site-a/main`、`auth/main`
