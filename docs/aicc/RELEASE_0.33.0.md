# 0.33.0-AICC — 合格考場資料整合

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

基準：正式收版 `0.32.0-AICC`（`aicc/main` `9274818`，Tag `aicc-v0.32.0`）。工作分支 `feature/aicc-venue-directory-api`。

狀態：已結案。Owner 於 2026-12-29 要求依既有規範完成正式收版。已合併 `aicc/main` 並建立正式 Tag。結案不重新打包、不改已收版產品程式、不操作 VM。

## 本版納入

- 考場維護新增「機構版」分類，可新增、編輯、公開與隱藏
- 「合格考場」查詢頁可篩選機構版
- 新增免登入、唯讀的公開考場 API `api/v1/venues.php`，允許 TM Academy 網站跨來源讀取
- 唯讀比對工具 `tools/aicc_0330_venue_compare.php`（不在安裝包內）

## 不改

- 全域檢定等級仍為初級、中級、高級；場次、講師資格、考核、證書與成果統計不使用機構版
- 資料表結構
- 既有頁面與管理功能的存取權限
- AICC 收版範圍不含 TM Academy 網站部署。網站改接其後已完成，見跨站結案

## 文件

- 規格：[`venue-api-0330/SPEC.md`](venue-api-0330/SPEC.md)
- API 串接規格：[`venue-api-0330/API_SPEC.md`](venue-api-0330/API_SPEC.md)
- 測試矩陣：[`venue-api-0330/TEST_MATRIX.md`](venue-api-0330/TEST_MATRIX.md)
- P2 差異比對：[`venue-api-0330/VENUE_DIFF.md`](venue-api-0330/VENUE_DIFF.md)
- Owner 驗收清單：[`venue-api-0330/OWNER_UAT.md`](venue-api-0330/OWNER_UAT.md)
- TM Academy 串接：[`venue-api-0330/ACADEMY_P3.md`](venue-api-0330/ACADEMY_P3.md)
- 跨站結案：[`venue-api-0330/CLOSURE.md`](venue-api-0330/CLOSURE.md)

## 未改寫為 PASS

- 透過 HTTP 觸發的 500 錯誤與空清單（僅以後端處理函式驗證）
- Moodle 後台「安裝外掛」介面上傳 ZIP（本機以 CLI 升級）
- PHP 7.2.24、MariaDB 10.3.28
- VM
- AICC 正式站外掛畫面。推廣網站正式驗收見結案紀錄

## 安裝

安裝前請先取消不想對外公開的考場。依 [`INSTALL_AND_ROLLBACK.md`](INSTALL_AND_ROLLBACK.md) 備份，上傳安裝包，到網站管理 → 通知完成升級，再清快取。退回 0.32.0 前，請先刪除機構版資料，或連同資料庫還原。

- 檔案：`dist/aicc/local_tm_certification_AICC_v0.33.0_20261229.zip`
- 大小：36,609,811 bytes
- SHA-256：`1F5138F4F7A89BF703764E486CE536C8D4BF58F89EA5CC1341C955A072485568`
- zip 內含 `\` 的路徑：0
- 根目錄：`local_tm_certification`
- 含 `version.php`：`0.33.0-AICC`（`2026122903`）
- ZIP 與工作區外掛：228/228 檔案 SHA-256 一致
- zip 不入庫

## 收版

- 產品 commit：`2b2e7e6b3197b6ce0cae067fbeb074fb1bd5fab3`
- PR：[#26](https://github.com/sukueichang/moodle_certification/pull/26)，已合併至 `aicc/main`
- 合併 commit：`39c79284cfd410d35a8843be89dd473466a334df`
- 正式 Tag：`aicc-v0.33.0`，Annotated Tag，指向同一合併 commit
- Tag object：`f4f7678f7191f0941203c3f586e3fd2bf1ea3b6f`
- 來源分支未刪除
- 只合併 `aicc/main`。未合併 `master`、`site-a/main`、`auth/main`
- 收版當時 TM Academy Pull Request 尚未合併。其後 PR #1 已合併並完成正式部署，見 [`venue-api-0330/CLOSURE.md`](venue-api-0330/CLOSURE.md)

## 不做

- 不改 Moodle Core、Theme、VM、正式站
- 不修改正式考場資料
- 不合併 `master`、`site-a/main`、`auth/main`
- 本次結案不修改產品程式，不重新打包，不重新部署
