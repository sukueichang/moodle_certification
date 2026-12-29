# 規格 — AICC 0.33.0 合格考場資料整合

Owner 已確認規格。本檔記錄 P0 盤點結果與實作決策。使用者可見文案遵循 [`../UI_COPY_GUIDELINES.md`](../UI_COPY_GUIDELINES.md)。

## 範圍

- 開發當時授權 P0～P2。其後 Owner 授權 P3、P4，並於正式網站驗收後授權 P4～P6 結案。結案紀錄見 [`CLOSURE.md`](CLOSURE.md)。
- AICC 本版只改 `local_tm_certification`。不改 Moodle Core、Theme、TM／auth 產品線。推廣網站改接在 `TM-Training-Center/TM-Academy-web` 另行處理。
- 基準：正式收版 `0.32.0-AICC`（`aicc/main` `9274818`；PR #24、#25；Tag `aicc-v0.32.0`）。
- 工作分支：`feature/aicc-venue-directory-api`。目標版本：`0.33.0-AICC`（`2026122903`）。

## P0 盤點

| 項目 | 現況 |
|------|------|
| 資料表 | `local_tm_cert_venues`。一列代表「一個考場的一個等級」，唯一鍵 `(venuecode, certlevel)`。`certlevel` 為 CHAR(20)。 |
| 合併規則 | 相同非空考場代碼（去空白、轉大寫）視為同一考場；空白代碼各自獨立，不依名稱合併（`r02_admin_stats`）。 |
| 全域等級 | `session_manager::level_options()`：`basic`、`intermediate`、`advanced`。場次、資格、考核、證書、統計皆使用。 |
| 管理介面 | `admin/venues.php`，限 `user_can_manage()`。寫入走 `catalog_manager::save_venue()`。清單取自 `r02_admin_stats::venue_rows()`。 |
| 公開設定 | 每列 `listed`（公開於考場一覽），預設 1。依 0.24.0 規格，公開與否不看 `active` 與 `passedat`。 |
| 資料服務 | `venue_directory::search()` 只回傳 `listed = 1`。`catalog_manager::get_venues()` 供場次選項與統計。 |
| 考場查詢頁 | `venue_directory.php`，須登入且具學員、講師或管理權限。 |
| API 架構 | `api/v1/` 加 `api_lib.php`，外層欄位 `ok`、`code`、`message`、`apiVersion`、`resultCount`、`results`。免 session 端點前例為 `bridge/v1/index.php`（`NO_MOODLE_COOKIES`）。 |
| 缺少 | 機構版分類、免登入考場 API、地區分類、手動排序。 |

## 實作決策

### D1 機構版分類

- 沿用同一張表，`certlevel = institution`，不改 schema。
- 新增考場專用 `catalog_manager::venue_level_options()`。全域 `session_manager::level_options()` 維持三級。
- `catalog_manager::get_venues()` 預設排除機構版，因此場次選項、場次白名單與成果統計都看不到機構版。`venue_matches_level()` 一律拒絕機構版。
- 已有場次或開課申請的考場資料，不能改成機構版。
- 站內「合格考場」查詢頁屬考場展示，會顯示已公開的機構版。

### D2 管理清單與成果統計

- Dashboard 考場卡、明細與 Excel 維持只計初、中、高級。
- 一般的考場維護清單會併入機構版，讓 Admin 能編輯。同一代碼若已有其他等級，名稱、縣市與統計欄仍以既有等級為準。只有機構版的考場，活躍度、場次與應考人次顯示 —。
- 從 Dashboard 明細進入，或套用活躍度、期間新增篩選時，與統計使用同一母體。
- Excel 匯出維持統計口徑。

### D3 公開 API

- `GET /local/tm_certification/api/v1/venues.php`。不建立 session，不發 cookie，不讀登入身分。
- 沿用 `api/v1` 路徑、回應外層與 `api_lib.php` 的 `no-store` 快取標頭。伺服器端不快取，修改後下一次讀取即生效。
- 公開與否只看 `listed`。合併時只用已公開的列。
- 只輸出考場代碼、名稱、國家、縣市、地區、認證等級。地址、座標、網站與聯絡資訊原本只給登入使用者看，推廣網站目前也用不到，本版不對外提供。
- 允許 TM Academy 正式網域與 Firebase 預設網域跨來源讀取，不允許帶憑證。
- 失敗回 4xx／5xx，讓 P3 能區分連線失敗與合法空清單。這點與帳號查詢 API 用 200 表示業務拒絕不同。
- Moodle 開啟「強迫登入」時，API 仍可免登入讀取。後台開啟維護模式時回 503。
- 「公開於考場一覽」沿用 0.24.0 已審定的文案，升級前須確認的事項寫在 Owner 驗收清單。

### D4 地區與排序

- 地區由縣市推導，縣市無法判斷時再看地址開頭。不新增欄位，既有資料不必補填。對照表見 [`API_SPEC.md`](API_SPEC.md)。
- 非台灣或無法判斷時地區為空字串。
- 排序：北部、中部、南部、東部及離島、未分類；同地區依固定縣市順序；同縣市依考場代碼。不新增 Google Sheets 的手動排序欄。
