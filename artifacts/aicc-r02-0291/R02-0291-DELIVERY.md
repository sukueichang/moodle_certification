# AICC 0.29.1 交付報告

日期：2026-12-16  
狀態：本機修正、專項測試與獨立審查完成，可交 Owner 最終實機複驗。尚未 push、未合併 `aicc/main`、未建正式 Tag、未部署。

本紀錄不是 Owner 最終實機複驗。先前 0.29.0 已通過的實機驗收，不視為 0.29.1 已重新實機通過。

## A. 管理摘要

- 本批四項修正完成：R02-13、R02-16、R02-17、R02-18。
- 可交 Owner 最終複驗。
- 無阻擋事項。
- Owner 需在實機安裝本 ZIP 後複驗本批四項。本機未部署正式站。
- 未驗證項目見第 D 節。

## B. 修正矩陣

| 編號 | 項目 | 狀態 |
|---|---|---|
| R02-13 | Admin Dashboard 卡片樣式 | 已修正。根因是 Admin 沒有 `aicc-plugin-page`，卡片規則未套用。 |
| R02-14 | 考場維護列表整併 | DEFERRED，維持現況 |
| R02-15 | 高級檢定成果 | CLOSED，不修改 |
| R02-16 | 刪除按鈕顯示條件 | 已修正。講師列表共用既有封鎖判定；後端拒絕保留。 |
| R02-17 | 新增場次按鈕位置 | 已修正。講師儀表板移除；我的開課頁首只留一個。 |
| R02-18 | 全站 Panel 統一調整 | 已修正。分類、名稱、順序統一；權限閘門未改。 |

## C. 修正摘要

### R02-13

Admin `/my/` 不會加上學員／講師才有的 `body.aicc-plugin-page`。既有卡片規則掛在該 class，Admin 統計卡又是連結，會套用 Boost 樣式。講師端因有該 class，卡片正常。

修正把卡片、圖示、標題、數字、可點狀態、圖表面板與手機單欄規則改掛 `#region-main .aicc-shell`／`.aicc-shell`。Admin 不改成學員滿版外框。管理統計卡補上既有 SVG 圖示；各級別場次數與各縣市考場數改為與講師圖表相同的面板層次。數字來源未改。

### R02-16

講師我的開課列表改呼叫 `session_delete_service::instructor_list_delete_visibility()`。顯示條件沿用既有 `get_block_codes()`、本人場次、講師身分與稽核表。無法確認時隱藏。列表可用 `warm_block_codes()` 批次預載；刪除頁與鎖定後重查仍每次重新計算 `get_block_codes()`。隱藏按鈕不取代後端拒絕、CAPTCHA、交易、鎖定與審計。Admin／管理者場次列表刪除入口未改。

### R02-17

講師檢定儀表板不再輸出新增場次。我的開課把既有新增場次按鈕移到時間篩選與統計卡之前，全頁只保留一個。新增表單、權限、驗證與成功導向未改。Admin Dashboard 仍保留新增場次。

### R02-18

共用選單順序：

- 總覽：檢定儀表板、合格考場、講師專屬資源、教材中心
- 個人：我的開課、我的證書
- 學員：學員證書下載

項目仍依既有 view／capability 顯示。沒有項目的分類不輸出。Admin 營運與設定維持原分類與相對順序。合格考場改到總覽後，不再於營運重複。學員不會看到講師專屬資源、我的開課或學員證書下載。Admin 專屬管理功能保留。

受影響產品檔：

- `local_tm_certification/classes/dashboard_helper.php`
- `local_tm_certification/classes/my_courses_view.php`
- `local_tm_certification/classes/session_delete_service.php`
- `local_tm_certification/styles_dashboard.css`
- `local_tm_certification/styles/my_courses.css`
- `local_tm_certification/lib.php`
- `local_tm_certification/lang/en/local_tm_certification.php`
- `local_tm_certification/lang/zh_tw/local_tm_certification.php`
- `local_tm_certification/lang/zh_cn/local_tm_certification.php`
- `local_tm_certification/version.php`

## D. 測試及獨立審查

專項與回歸見 `R02-0291-TEST.md`。審查見 `R02-0291-REVIEW.md`。截圖在 `screenshots/`（PNG 依倉庫規則不進 Git）。

| 項目 | 結果 |
|---|---|
| Admin 卡片樣式、桌面與手機 | 本機 PASS |
| 講師 Dashboard 樣式未破壞、無新增場次 | 本機 PASS |
| 我的開課頁首唯一新增場次 | 本機 PASS |
| 允許刪除顯示、禁止刪除隱藏 | 本機 PASS |
| 直接 URL 刪除禁止場次仍拒絕 | 本機 PASS |
| Admin／講師／學員選單 | 本機 PASS |
| 英文選單 | 本機 PASS |
| 學員未授權 URL | 本機 PASS |
| 程式審查 | 初審 cache 缺陷已修；複核 PASS |
| 權限及刪除安全審查 | 複核 PASS |
| Panel 完整性審查 | PASS |
| UI／UX 截圖審查 | PASS |

獨立審查初審發現列表 cache 會讓同一刪除請求的鎖定後重查沿用第一次結果。已改回刪除路徑每次重新計算，並複核通過。

### NOT VERIFIED

- Owner 正式站／VM 實機複驗。
- 本機未安裝 `zh_cn` 語言包，簡中畫面。
- 純審核、非管理帳號的選單與合格考場 ACL 既有差異。本機 QA Approver 實際具管理身分。
- 除網站管理員外的多角色組合。
- CAPTCHA 拼圖完成、實際刪除交易、Excel 匯出、名冊成績寫入、教材檔案內容、密碼同步。
- 真實 iOS／Android 與其他瀏覽器。
- 學員手機選單。
- 先前 0.29.0 Owner 實機驗收項目，未在本版重新宣稱通過。

## E. 實際 UI 截圖

本機 QA 實機頁，不是 Prototype：

- `screenshots/admin-dashboard-desktop.png`
- `screenshots/admin-dashboard-panel-desktop.png`
- `screenshots/admin-dashboard-mobile-top.png`
- `screenshots/admin-dashboard-mobile.png`
- `screenshots/admin-mobile-menu-open.png`
- `screenshots/instructor-dashboard-desktop.png`
- `screenshots/instructor-dashboard-mobile.png`
- `screenshots/instructor-my-courses-top.png`
- `screenshots/instructor-my-courses-mobile.png`
- `screenshots/instructor-my-courses-mobile-delete.png`
- `screenshots/instructor-delete-visibility.png`
- `screenshots/instructor-delete-blocked-direct-url.png`
- `screenshots/instructor-create-session-form.png`
- `screenshots/instructor-mobile-menu.png`
- `screenshots/student-panel-desktop.png`

## F. 版本及 ZIP

- Branch：`feature/aicc-r02-dashboard-phase1`
- Worktree：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02`
- Base：`8ea8f783c9b705beef565f86edb25083e00d8588`
- 上次產品 commit：`b3bd5da0a5c4e9bd5fba50e2d5749bb170267850`
- 上次交付 HEAD：`4c7fc7385bf62937a0cf4c96596240b8232d9c0d`
- 外掛版本：`0.29.1-AICC`
- Moodle plugin version：`2026121612`
- 產品 commit：`d3057e3efdb711b4c52d5bc9bbdd9405725c36b5`
- ZIP：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02\dist\aicc\local_tm_certification_AICC_v0.29.1_20261216.zip`
- 大小：4,131,228 bytes
- SHA-256：`94F37C9D6E45AFFF5B09B2592C0D0A3425FDC6F6E61F6BA314983805E3A563CC`
- ZIP 結構：單一根目錄 `local_tm_certification`，217 entries，193 個檔案，0 筆 `\`，含 `version.php`（`2026121612`／`0.29.1-AICC`）
- 打包工具：`tar.exe`
- 與目前已提交工作樹外掛目錄比對：193/193 檔逐位元一致
- 與產品 commit 外掛目錄比對：換行正規化後 193/193 一致。本機 `core.autocrlf=true`，Git 物件為 LF，工作樹與 ZIP 為 CRLF；原始位元一致的是 10 個無換行轉換檔。此差異只在換行，內容未另改。
- 以同一方法重驗 0.29.0 ZIP：換行正規化後亦為 193/193；ZIP 本身雜湊未變。
- 0.29.0 ZIP 仍在，4,128,884 bytes，SHA-256 `E9B46DC9AF48BDA7DD8AA37B92A56C7EEECDE0B045E6C6E2654E2A41821460A7`
- 0.28.0 ZIP 仍在，SHA-256 `24F786F4C653104DB8D4A608E4D262139C530E3FCA5B568025194D6C7DD67129`
- 未 push、未合併、未 Tag、未操作 VM、未部署、未產生 Site A 安裝包。後續文件 commit 只補本節，不改外掛目錄。

## G. Owner 最終複驗清單

1. 安裝本 ZIP 後，用 Admin 開 Dashboard。確認統計卡標題、數字、圖示、內距正常；管理統計卡與各級別／各縣市面板可讀。手機同樣檢查。
2. 對照講師 Dashboard，確認卡片樣式仍正常，且沒有「新增場次」。
3. 講師開「我的開課」。頁首應直接看到唯一的「新增場次」，不必先捲過統計卡。點進去應仍是既有建立場次表單。
4. 講師我的開課：可刪場次顯示「刪除場次」；已有點名、成績、證書等既有封鎖的場次不顯示該按鈕。直接開禁止刪除場次的刪除網址，仍應被拒絕。
5. 分別用 Admin、講師、學員看左側選單。分類應為總覽／個人／學員；名稱與順序符合本批規格。沒有權限的項目不出現，沒有空白分類。Admin 營運與設定仍在。
6. 學員直接開我的開課、學員證書下載、場次管理網址，仍應被拒絕。
7. 切換英文，確認選單名稱。手機開啟選單，確認可操作。

## 既有功能回歸（本機抽查）

- 講師全站 Dashboard 累積卡仍為 15／40／26／65.0%。
- 我的開課個人卡仍顯示既有數字與時間篩選。
- Admin 共用卡與講師全站在相同資料下一致。
- 合格考場、教材中心、我的證書、學員證書下載頁可開。
- 建立場次表單可開。未在本批重新送出新增或刪除。
- 統計計算、考場整併、歷史成果補列程式未改。
