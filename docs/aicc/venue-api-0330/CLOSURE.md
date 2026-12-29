# 合格考場資料整合 — P4～P6 結案

日期：2026-12-29

Owner 確認 TM Academy PR #1 已合併，Firebase 自動部署成功，並完成正式網站驗收。正式授權完成 P4～P6 結案紀錄。其後確認結案內容無誤，授權將結案文件合併至 `aicc/main`。

本次只更新文件。不追加測試、不重新打包、不部署、不修改產品程式。未實測項目維持 NOT VERIFIED。

## 結論

- AICC 是合格考場資訊的唯一資料來源。
- 原 Google Sheets 停止維護，歷史資料保留。試算表未刪除：`https://docs.google.com/spreadsheets/d/1pUwzP4HqYLd3cwnMED1IPdMJAlZ7y3zTqzR_Gkwt890`。結案時該網址仍可開啟。
- 推廣網站合格場域改讀 AICC 公開 API。

## P4 跨站整合測試及 Owner 驗收

| 項目 | 結果 |
|------|------|
| TM Academy PR | [#1](https://github.com/TM-Training-Center/TM-Academy-web/pull/1) 已合併 |
| 合併 commit | `18b893ed300ea9dd7b3ca9813fd17ebf136898f3` |
| 合併時間 | 2026-12-29 08:03:17 UTC |
| Firebase 正式部署 | Owner 確認成功。GitHub Actions [`Deploy to Firebase Hosting on merge`](https://github.com/TM-Training-Center/TM-Academy-web/actions/runs/52478011873) 結果為 success |
| Fork PR 預覽流程 | 失敗。正式部署其後成功 |
| 正式網站 | `https://www.academy.tm-robot.com/certification` |
| AICC API | `https://aicc.tm-robot.com/mymoodle/local/tm_certification/api/v1/venues.php` |

Owner 正式網站驗收：

- 12 筆考場資料正常顯示
- 地區篩選正常
- 初級、中級、高級、機構版篩選正常
- 學校名稱搜尋正常
- 「台」與「臺」縣市搜尋正常

結案時另核對正式頁面原始碼：引用 AICC API 1 處，Google Sheets 查詢 0 處，舊備用清單 0 處。正式 API 當時回傳 12 筆。畫面驗收以 Owner 回覆為準。Owner 未逐項確認的畫面細節不記為通過。

## P5 版本管理及正式發布

AICC 維持已收版的 `0.33.0-AICC`（`2026122903`）。

- AICC 合併 commit：`39c79284cfd410d35a8843be89dd473466a334df`
- AICC Tag：`aicc-v0.33.0`
- 安裝包 SHA-256：`1F5138F4F7A89BF703764E486CE536C8D4BF58F89EA5CC1341C955A072485568`
- TM Academy PR #1 已合併至 `main`，正式站由 Firebase 自動部署更新

本次結案不重新打包，不改已收版程式，不重新部署。

## P6 Google Sheets 退場

- 推廣網站不再讀取 Google Sheets。
- Google Sheets 停止作為維護中的資料來源。
- 歷史試算表與本專案保存的快照 [`google_sheets_20261229.csv`](google_sheets_20261229.csv) 保留，不刪除。
- 之後考場異動只在 AICC 維護。已勾選公開的資料會出現在推廣網站。

## 未改寫為 PASS

下列項目維持原驗證狀態，不因本次結案改為通過：

- 透過 HTTP 實際觸發 API 500 與空清單
- Moodle 後台上傳 ZIP 升級
- PHP 7.2.24、MariaDB 10.3.28
- VM
- AICC 正式站外掛畫面
- Firebase 預覽網址跨來源讀取
- API 中斷時，正式網站改用 24 小時內最近資料
- 正式網站的合法空清單與讀取失敗畫面
- Owner 未逐項回覆的畫面細節，例如更新時間文字、無搜尋結果提示、名稱底線與縣市「臺」顯示

## 相關文件

- [`ACADEMY_P3.md`](ACADEMY_P3.md)
- [`ACADEMY_OWNER_UAT.md`](ACADEMY_OWNER_UAT.md)
- [`VENUE_DIFF.md`](VENUE_DIFF.md)
- [`../RELEASE_0.33.0.md`](../RELEASE_0.33.0.md)
