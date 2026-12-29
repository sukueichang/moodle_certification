# P3／P4 — TM Academy 考場資料改接 AICC API

狀態：已結案。PR [#1](https://github.com/TM-Training-Center/TM-Academy-web/pull/1) 已合併，Owner 確認 Firebase 正式部署成功，並完成正式網站驗收。結案紀錄見 [`CLOSURE.md`](CLOSURE.md)。

- Repository：`TM-Training-Center/TM-Academy-web`
- 本機路徑：`C:\Users\waylon.su\Desktop\tm_course_registration\TM-Academy-web`
- 分支：`feature/aicc-venue-api`（自 `main` `b28d55c`）
- 變更檔案：`TM Academy/index.html` 的合格場域資料載入

## Owner 確認的顯示規則

1. 保留 AICC 完整考場名稱，包含科系及中心名稱。
2. 畫面顯示時，將名稱中的底線改為「 - 」。
3. 縣市顯示統一使用「臺」。搜尋同時接受「台」與「臺」。
4. 接受 API 的排序：地區、縣市、考場代碼。
5. 本次不調整 AICC Excel 匯出機構版。

## 實作

- 資料來源改為 `GET https://aicc.tm-robot.com/mymoodle/local/tm_certification/api/v1/venues.php`。
- 保留搜尋、地區篩選、認證級別篩選與既有卡片版面。
- 移除 Google Sheets 查詢與寫死的舊考場清單。
- 成功讀取後寫入瀏覽器，最長保留 24 小時。API 暫時無法讀取時，使用這份最近成功資料，並顯示原資料的更新時間。
- 合法空清單顯示「目前沒有合格場域」。連線失敗且沒有可用的最近資料時，顯示「無法載入場域資料」。
- 不建立 Google Sheets 同步，不新增 Firebase Backend。

畫面文案：

| 狀態 | 文字 |
|------|------|
| 載入中 | 場域資料載入中… |
| 成功或使用最近資料 | 共 N 個合格場域・更新於 YYYY/MM/DD HH:MM |
| 沒有考場 | 目前沒有合格場域 |
| 搜尋或篩選無結果 | 找不到符合條件的場域 |
| 無法讀取 | 無法載入場域資料／請稍後再試 |

## 文案品質審查

依據 `docs/aicc/UI_COPY_GUIDELINES.md`，以本機實際渲染畫面審查。截圖：`academy-directory.png`、`academy-directory-mobile.png`。

| 項目 | 結果 |
|------|------|
| AI 感或不自然句型 | PASS |
| 多餘或重複資訊 | PASS |
| 技術性說明外露 | PASS（沒有出現 API、快取或資料來源） |
| 不必要標籤或提示 | PASS |
| 業務術語一致 | PASS（合格場域、認證級別、機構版） |
| 符合目前情境 | PASS |
| 繁體中文 | PASS |

此區塊沒有英文介面。

## 測試

環境：本機靜態伺服器重現 `/certification` 路由。畫面資料來自正式 AICC API。localhost 不在 API 允許來源內，因此瀏覽器直連會失敗；整合測試改由測試程式代為讀取同一支正式 API。正式網域的跨來源標頭另以請求確認。

| 項目 | 結果 |
|------|------|
| 正式 API 回傳 12 筆 | PASS |
| `https://www.academy.tm-robot.com` 與 `https://academy.tm-robot.com` 可跨來源讀取 | PASS |
| 預檢請求 | PASS |
| 畫面顯示 12 筆，名稱使用「 - 」，縣市使用「臺」 | PASS |
| 搜尋「台北」與「臺北」 | PASS |
| 地區、機構版篩選，以及無結果訊息 | PASS |
| 排序與 API 一致 | PASS |
| 讀取失敗時使用 24 小時內的最近資料並顯示更新時間 | PASS |
| 超過 24 小時的資料不使用 | PASS |
| 合法空清單與讀取失敗分開顯示 | PASS |
| 從正式推廣網站網址開啟本次修改後的頁面 | Owner 已驗收。12 筆正常顯示，地區、四種認證等級、學校名稱及台／臺搜尋正常 |
| Firebase 預覽網址跨來源讀取 | NOT VERIFIED。預覽流程失敗，預覽網址不在允許來源內 |
| API 中斷後改用最近資料 | NOT VERIFIED（正式網站未實測） |
| 正式網站的空清單與讀取失敗畫面 | NOT VERIFIED |

測試紀錄：`academy-e2e-report.json`，19/19 通過。正式網站驗收以 Owner 回覆為準。
