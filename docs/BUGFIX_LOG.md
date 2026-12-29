# BUGFIX_LOG — local_tm_certification

> **文件角色：** 每次回報問題後，記錄現象／根因／解法／預防準則。  
> **使用時機：** **每次開發或修 bug 開工前**，先掃本檔「強制檢查清單」與近期條目。  
> **相關：** [`DEV_WORKFLOW.md`](DEV_WORKFLOW.md)／[`FEATURE_LOG.md`](FEATURE_LOG.md)

---

## 強制檢查清單（開工前必跑）

- [ ] 新增資料表：表名長度 **≤ 28**（Moodle XMLDB）
- [ ] 新增 CHAR 欄位：禁止 `NOTNULL + DEFAULT ''`
- [ ] 新增 `AJAX_SCRIPT`：`require_login()` 後立刻 `$PAGE->set_context()`
- [ ] `get_records_sql()`：第一欄必須唯一（通常 `id`）
- [ ] 新增 `get_string` key：至少同步 `lang/en` + `lang/zh_tw`（有維護 zh_cn 則一併）
- [ ] 破壞性操作：二次確認 + 後端驗證
- [ ] 升級期間禁止呼叫會 `rebuild_course_cache` 的 `update_course`（見 BUG-20260817-01）
- [ ] Windows 打包 zip：用 `tar.exe`，內部路徑必須是 `/` 而非 `\`（見 [`DEV_WORKFLOW.md` §4](DEV_WORKFLOW.md#4-打包外掛-zipwindows上傳-moodle)）
- [ ] 升級頁 `cURL`／遠端 plugin API 錯誤 ≠ DB 升級失敗，可繼續本地升級
- [ ] SQL `sql_like`／`sql_concat`：變數名稱與傳入欄位一致（見 BUG-20260827-01）
- [ ] 公開密碼復原：必須 session 綁定 opaque token + 原生 `core_login_process_password_reset`（見 BUG-20261207-AICC-01）
- [ ] 公開個資總開關：必須搭配可驗證隱私 ack；CAPTCHA／頻率限制不可取代
- [ ] AICC CSS：禁止 `.aicc-shell *`／`.aicc-scope *` 設定 `font-family`（會毀 Moodle／FA 圖示；見 BUG-20261208-AICC-02）
- [ ] AICC Shell 收合：必須用 document 事件委派 + `window.AICC_DASH_SHELL` 單例；禁止只綁定一次 getElementById（首頁搬移 DOM／腳本重複載入會失效；見 BUG-20261208-AICC-04）
- [ ] AICC 滿版樣式只能掛在 `body.aicc-plugin-page`／`body.aicc-native-activity`（學員、講師）。禁止全站無條件隱藏 Header／Footer
- [ ] 登入預設語系不得採用既有 `$SESSION->lang`（可能來自網站語言或瀏覽器偵測）。只有 `langset=1` 或 `aicc_lang_choice` cookie 才算主動選擇
- [ ] AICC 教材授權不得用 GET 取消 Moodle `enrol_manual` 當 ACL；外掛無法分辨自己建立的選課。原生檔案改走 `after_require_login`（見 0.23.1）
- [ ] Moodle 3.10 `html_writer::script($code, $url)` 第二參數是 URL 字串／`moodle_url`，禁止傳 attributes 陣列（見 BUG-001／BUG-20261210-AICC-02）
- [ ] 路徑結尾比對必須用實際 suffix 長度（`/course/view.php` 是 16 字元）。禁止 `substr($path, -15) === '/course/view.php'`（見 BUG-002）
- [ ] 不得寫入 `$CFG->forgottenpasswordurl` 接管忘記密碼：Moodle 3.10 會在處理 token 前整頁轉走並丢掉 token（見 ENH-002）
- [ ] 學員／講師個人設定不得授予 `moodle/user:editownprofile`；身分證／考生編號／講師資格唯讀；頭像與密碼只允許目前使用者（見 BUG-003）
- [ ] 隱藏 Moodle 首頁課程類別必須限定學員／講師的 frontpage／myhome，禁止全站 `display:none`（見 BUG-005）
- [ ] AICC 章節卡片禁止依賴父層 flex shrink + `overflow:hidden` 裁切操作按鈕（見 BUG-006）
- [ ] Moodle 3.10 `get_string()` 必須是 Core 或外掛既有 key。禁止 `moodle/newpasswordagain`；變更密碼標籤用 `local_tm_certification` 自有字串（見 BUG-007）
- [ ] 學員／講師 AICC Header 不得再放語言切換；登入頁、使用者選單、個人設定語言維持（見 UI-001）
- [ ] 講師場次名單不得輸出既有身分證（含遮罩、隱藏欄、data 屬性）；補登走 preview token，空白不得清除（見 ENH-005）
- [ ] 自訂登入頁 `errorcode` URL 參數必須照 Moodle 3.10 `login/index.php`：1 cookies／2 invalidusername／3 invalidlogin／4 sessionerroruser；`AUTH_LOGIN_*` 是另一套數值，不可混用（見 F-P6D-1）
- [ ] 注入到 `/` 與 `/my/` 的 Dashboard GET 篩選不得寫死 `dashboard_landing_url()`（`/`）。登入預設 myhome 時 Moodle 會把 `/?aicc_period=…` 轉成 `/my/` 並丟掉 query（見 BUG-20261216-AICC-R02-01）
- [ ] 各等級成果列的分子必須與該列通過率同一口径（期間首次應考母體中曾經通過）。禁止用「期間首次通過人次／期間檢定人次」當分子卻顯示 ever-pass 通過率（見 BUG-20261216-AICC-R02-02）
- [ ] 我的開課四張統計卡、明細與 Excel 必須跟隨目前時間篩選（見 BUG-20261216-AICC-R02-12）
- [ ] 講師場次管理 ACL 必須同時認 `instructorid` 與 `createdby`（`session_manager::instructor_can_manage_session`／`instructor_owns_session`）。禁止只比對授課講師；統計仍只以 `instructorid` 計
- [ ] 講師全站 Dashboard 與 Admin 共用四張卡、明細與 Excel 必須跟隨目前時間篩選；「全部」才顯示全歷史。期間統計卡不得再用「累積」字樣（見 BUG-20261217-AICC-PERIOD-01）
- [ ] 我的開課下方搜尋表單必須保留目前 `aicc_period`／`aicc_ym`／`aicc_year`／`aicc_from`／`aicc_to`（見 BUG-20261217-AICC-PERIOD-02）
- [ ] 「特定年度」必須走共用 `dashboard_date_filter`；年度選項依全站歷史檢定資料動態產生，禁止寫死年份。參數為 `aicc_year`，區間為該年 1 月 1 日至 12 月 31 日。
- [ ] 「檢定應考人次」超過 5 筆必須走共用展開／收合；展開不得重算長條比例，也不得重播前 5 筆長條動畫。首頁注入須載入 cache-bust 的 fold JS。手機按鈕高度規則必須高過 `.aicc-shell` 按鈕選擇器。收合後若圖表已離開可視範圍，須把圖表與操作按鈕捲回畫面。
- [ ] Admin 考場卡片、明細與 Excel 必須用同一實體考場口径。相同非空考場代碼合併；空白代碼不依名稱合併
- [ ] Dashboard 輸出考場縣市等使用者資料必須跳脫。管理統計、具名明細與共用 Excel 只給 `user_can_manage()`
- [ ] Admin Dashboard 卡片樣式不得只掛在 `body.aicc-plugin-page`。Admin 保留原生 chrome，統計卡仍須套用 `.aicc-shell` 卡片規則，且選擇器權重須高過 Boost `#region-main a`
- [ ] 累計學生／講師／考場在非「全部」期間必須是截至期間結束日的累計，不得改成期間新增。日期不明資料不得虛構日期，也不得納入有結束日的累計。明細與 Excel 必須與卡片母體一致
- [ ] Admin Dashboard 資格管理只顯示即將到期與已到期。不得再放「資格正常」統計卡，也不得留空白占位。底層資格正常判定、講師管理搜尋、明細與 Excel 必須保留。只有即將到期卡顯示「講師資格將於90天內到期」。資格狀態不受 Dashboard 時間篩選影響
- [ ] 講師資格只有一個統一有效期限，以最高已取得等級的效期月數計算。取得更高等級時，起算日只能來自本次輸入的取得日或展延日。禁止用存檔當天或缺少日期的歷史資料虛構取得日
- [ ] 檢定場次計入期間內未指派以外的全部有效場次；應考人次、通過人次、通過率仍只計已結束場次。檢定場次必須等於未結束場次加已結束場次
- [ ] AICC 專注模式只能改 Admin 呈現，預設關閉，偏好只屬於該使用者。禁止因此把 Admin 當講師或學員導向。切換必須驗證 sesskey。`/admin/` 原生管理流程不得被專注模式擋住
- [ ] 隱藏 Moodle `#nav-drawer` 後，必須同時清掉 Boost `body.drawer-open-left` 留下的 `margin-left`。只隱藏抽屜會留下空白占位，AICC Panel 不會貼齊左側
- [ ] Classic 主題沒有 `#nav-drawer`。AICC chrome 必須同時隱藏 `.columnleft`／`.columnright`，並清掉 Classic 主欄的 `flex-basis` 與 `max-width`。只隱藏 Boost 抽屜不能代表 Classic 實機
- [ ] AICC 左側 Panel 寬度必須共用 `--aicc-nav-w` 與 `box-sizing: border-box`，禁止各頁寫死寬度。首頁 critical CSS 不得再覆寫 `--aicc-nav-w`
- [ ] 講師場次列表刪除按鈕必須共用 `session_delete_service` 既有封鎖判定；無法確認時隱藏。隱藏按鈕不可取代後端拒絕
- [ ] `get_block_codes()` 不得用 request cache 供應刪除路徑。列表可批次預載，但鎖定後的即時重查必須重新計算，否則會漏掉確認與鎖定之間新寫入的成績／證書封鎖
- [ ] 命名空間類別呼叫 Moodle `html_writer` 必須寫 `\html_writer`。未加根前綴時，Favicon 一旦套用，`before_standard_html_head` 會讓全站 503（見 BUG-20261223-AICC-FAVICON-01）
- [ ] AICC 新增篩選列必須有 `.aicc-filter-row` 排版；只加 class 不會自動橫排。表單控制項要有可見標籤或 `aria-label`
- [ ] 證書與資格畫面用到的字串，zh_tw／zh_cn 不得留下未翻譯的英文單字（見 BUG-20261223-AICC-CERT-LANG-01）
- [ ] 講師證書欄位表與我的證書學員證書表必須 `aicc-table--nowrap`，窄螢幕用既有橫向捲動，禁止把欄名擠成逐字直排（見 BUG-20261223-AICC-CERT-TABLE-01）
- [ ] 中級講師資格授予必須再查是否曾取得初級講師資格；高級影片審核通過時必須再查有效中級講師資格（見 BUG-20261223-AICC-GRANT-GATE-01）
- [ ] 搜尋／比對讀取的 user 欄位必須出現在該名單 SQL 的 SELECT。`get_instructor_users_from_mapping()` 若要比對 username，必須一併選出 `u.username`（見 BUG-20261224-AICC-INSTR-SEARCH-01）
- [ ] Dashboard「講師認證通過人數」須同時認列講師認證班通過、高級影片審核通過、Admin 手動授權、歷史既有講師資格與資格展延。同一講師同一等級只計一次，展延不另外加人（見 BUG-20261224-AICC-INSTCERT-PASS-02）
- [ ] 講師證書正面的發證欄只印年月日，禁止再印「發證日期」四字（見 BUG-20261224-AICC-ICERT-DATE-01）
- [ ] Admin 專注模式關閉時，AICC 外殼必須收在 Moodle 主欄寬度內。證書編輯器的右側欄位不得被裁切（見 BUG-20261224-AICC-ADMIN-RIGHT-01）
- [ ] 講師證書模板預覽的字級必須依畫布寬度縮放到與 PDF 相同比例。禁止在縮小的預覽上直接使用未縮放的 pt 字級（見 BUG-20261224-AICC-ICERT-PREVIEW-01）
- [ ] 講師證書預覽落點必須與 PDF 相同：左右對齊內縮 TCPDF 預設 1 mm，文字在儲存格內垂直置中。編輯畫面必須以 PDF 的 A4 尺寸顯示（見 BUG-20261224-AICC-ICERT-POS-01）
- [ ] 證書編輯參數欄必須限制在目前工作區內。專注模式關閉或左側選單存在時，參數欄不得被選單裁切，標籤與輸入框必須留在同一格（見 BUG-20261224-AICC-ICERT-DOCK-01）
- [ ] 學員搜尋歷次筆試不得只因作答時間不在場次起迄內就丟棄已存在的筆試成績。缺筆試成績不得在搜尋層直接當成未通過。歷史術科無分數時不得虛構分數（見 BUG-20261224-AICC-STUSEARCH-SCORE-01）
- [ ] 講師場次起迄顯示必須同時使用 `starttime` 與 `endtime`，且兩邊都要有年份。禁止只顯示開始時間，或結束只顯示時刻（見 BUG-20261224-AICC-SESSION-PERIOD-01）
- [ ] 學員搜尋判定未通過前，必須先確認該場次已結束。場次未結束且尚未通過顯示檢定中。搜尋讀取場次不得呼叫會寫回狀態的 `is_ended()`／`get_session()`（見 BUG-20261224-AICC-STUSEARCH-OPEN-01）
- [ ] 使用者可見文案必須遵循 [`docs/aicc/UI_COPY_GUIDELINES.md`](aicc/UI_COPY_GUIDELINES.md)。學員搜尋成績欄不得用「檢定中」表示尚無成績，也不得把作答歸屬或判定來源寫進畫面（見 BUG-20261228-AICC-STUSEARCH-UI-01）
- [ ] UI/UX Review 必須另列文案品質審查：實際渲染的繁中與英文畫面，檢查 AI 感、重複資訊、技術說明外露、多餘標籤、術語一致性與目前資格情境。不得只以 UI/UX PASS 概括。不符合規範的文案須先修正再交付
- [ ] AICC Favicon 網址必須把檔案內容識別放進路徑。Moodle 主題仍會先輸出原生 `shortcut icon`，頁面必須改成只保留外掛設定的圖示。只改查詢字串不足以讓已快取舊圖示的瀏覽器改抓新圖（見本輪 Favicon 修正）
- [ ] 呼叫 Moodle `fullname()` 前，使用者物件必須包含 `get_all_user_name_fields()` 的全部欄位。禁止只選 `firstname`／`lastname`。批次證書下載不得把除錯訊息寫進 ZIP 或 PDF（見 BUG-20261229-AICC-ZIP-01）
- [ ] 機構版考場（`certlevel = institution`）只能出現在考場維護、合格考場查詢與公開考場 API。禁止加入 `session_manager::level_options()`。直接查 `local_tm_cert_venues` 時，場次、資格、考核、證書與統計必須排除機構版（見 `docs/aicc/venue-api-0330/SPEC.md`）
- [ ] 公開考場 API 只讀 `listed = 1` 並逐一列出輸出欄位，禁止整列輸出。免 `require_login()` 的端點必須自行檢查 `$CFG->maintenance_enabled`。PHP 7 比對 UTF-8 中文時不要用 `strtolower()`，特定 locale 下會破壞位元組

## 2026-12-29

### [BUG-20261229-AICC-ZIP-01] 批次證書 ZIP 下載在 DEVELOPER 除錯下異常
- **現象** 開啟 DEVELOPER 除錯並顯示除錯訊息後，批次證書 ZIP 可能無法正常解壓，或下載內容混入警告文字。單筆與批次檔名需要正確姓名。
- **根因** `build_zip_for_users()`、`build_zip_for_selections()`、`build_zip_for_users_all_levels()` 只讀 `id,firstname,lastname,username`，缺少 Moodle `fullname()` 要求的其他姓名欄位。DEVELOPER 模式會輸出欄位缺漏除錯訊息。下載腳本在組 ZIP 之後才清輸出緩衝，若緩衝被提前送出，除錯文字會混進下載內容。
- **修復（0.32.0-AICC／2026122902）** 三個 ZIP 函式改以 `get_all_user_name_fields()` 載入姓名欄位。下載前清除輸出緩衝，錯誤寫入錯誤日誌。公開帳號查詢的 Email 搜尋補上同一組姓名欄位。保留既有 PDF、檔名與 ZIP 規則。不關閉全站除錯，不限制批次人數。
- **Owner 結案（2026-12-29）** 「本批功能已完成 Owner 實機驗收，測試無誤，正式授權收版。」正式收版 `0.32.0-AICC`。已合併 `aicc/main`，Tag `aicc-v0.32.0`。場次名冊 30 人批次仍維持 NOT VERIFIED。
- **預防** 見強制檢查清單。

## 2026-12-28

### [BUG-20261228-AICC-FAVICON-02] 舊瀏覽器設定檔仍顯示 Moodle 原生 Favicon
- **現象** Owner 使用曾開過舊版 AICC 的 Chrome 設定檔時，頁籤仍是 Moodle 原生圖示；清除瀏覽資料後才出現新圖示。
- **根因** Boost 主題在 `<head>` 最前面輸出 `shortcut icon`。外掛其後再附加自訂圖示，形成兩套宣告。自訂網址只靠 `?t=` 區分版本，已快取舊圖示的瀏覽器不一定改抓新檔。
- **修復（0.32.0-AICC／2026122803）** 圖示網址改把檔案內容識別放進路徑。頁面載入後移除非 AICC 的 icon 宣告。更換圖示後重新整理即可取得新網址。不改 Moodle Core／Theme。
- **限制** 外掛不能接管網站根路徑 `/favicon.ico`。瀏覽器頁籤圖示本身仍可能延遲更新，不能宣稱所有瀏覽器都已強制立刻換圖。
- **預防** 見強制檢查清單。

### [BUG-20261228-AICC-STUSEARCH-UI-01] 學員搜尋成績空狀態與技術說明文案
- **現象** 筆試或術科尚無結果時，畫面用 — 或「檢定中」混用。搜尋頁還顯示資格與分數分開判定、作答歸屬等技術說明。
- **根因** 成績欄沿用整體狀態與空值符號，沒有區分「尚無成績」與「不適用／無紀錄」。頁面文案把實作規則寫進使用者介面。
- **修復（0.31.0-AICC／2026122801）** 只改學員搜尋顯示與文案。尚無成績改灰色「尚無成績」。有結果的術科顯示已通過或未通過及分數；無數字分數時分數顯示 —。無紀錄或不適用維持 —。「檢定中」只用於整體資格與檢定結果。移除技術說明並改搜尋文案。不改檢定判定、證書核發、成績來源與統計。
- **預防** 學員搜尋成績欄不得用「檢定中」表示尚無成績。使用者介面不得出現作答歸屬、判定來源等實作說明。
- **Owner 結案（2026-12-28）** 「實機驗收完成，測試無誤。」正式收版 `0.31.0-AICC`。已合併 `aicc/main`，Tag `aicc-v0.31.0`。

## 2026-12-24

### [BUG-20261224-AICC-SESSION-PERIOD-01] 講師場次介面只顯示開始時間
- **現象** 我的開課、學員名單與學員歷次檢定紀錄只顯示場次開始時間或日期，跨年度場次看不出結束時間。
- **根因** 這些畫面只格式化 `starttime`。部分頁面的結束時間只顯示時刻，沒有日期與年份。
- **修復（0.31.0-AICC／2026122412）** 講師場次相關畫面改用共用格式，同時顯示實際開始與結束時間，兩邊都含年份。
- **預防** 場次起迄顯示必須同時使用 `starttime` 與 `endtime`，且兩邊都要有年份。

### [BUG-20261224-AICC-STUSEARCH-OPEN-01] 未結束場次被提前判定未通過
- **現象** 場次 2026/12/19 08:00 至 2027/01/19 17:00，筆試 87.5、術科尚未完成，學員搜尋顯示未通過。預期為檢定中。
- **根因** 搜尋狀態沒有把場次是否結束納入。場次仍開放時，尚未通過就被顯示成未通過。
- **修復（0.31.0-AICC／2026122412）** 只改學員搜尋。已通過仍顯示已通過。場次未結束且尚未通過顯示檢定中。場次已結束且未通過顯示未通過。沒有場次的歷史資料維持原筆試與參／缺規則。搜尋讀取場次不寫回結束狀態。不改證書核發、場次考核、Dashboard 與 `evaluate_overall()`。
- **預防** 學員搜尋判定未通過前，必須先確認該場次已結束。搜尋讀取場次不得呼叫會寫回狀態的 `is_ended()`／`get_session()`。

### [NOTE-20261224-AICC-PLUGINFO-CURL-01] 安裝升級頁出現遠端 pluginfo cURL Error 6
- **現象** Owner 回報本版外掛安裝時，升級檢查頁出現 `cURL: Error 6 when calling https://download.moodle.org/api/1.3/pluginfo.php`，堆疊在 Moodle Core 的 `core\update\api`、`core_plugin_manager` 與 `/admin/index.php`。
- **目前判斷** Error 6 是主機無法解析 `download.moodle.org`。這是 Moodle 升級頁查遠端外掛資訊時的連線訊息，不是 `local_tm_certification` 的資料庫升級失敗。既有規定：升級頁遠端 pluginfo cURL 錯誤可忽略，繼續本地升級。
- **處置** Owner 指示這版先不處理，下一版再調整。本版不改外掛、不改 Moodle Core。
- **狀態** 延後。

### [BUG-20261224-AICC-STUSEARCH-SCORE-01] 學員搜尋歷次筆試與檢定狀態不符既有成績
- **現象** 學員已有筆試成績時，歷次檢定紀錄仍可能因作答完成時間不在場次起迄內而顯示 —。沒有筆試成績時，搜尋層沿用場次判定，可能把缺成績當成未通過。沒有外掛場次時，歷史術科出缺勤沒有完整呈現。
- **根因** 歷次筆試只接受場次時間窗內的完成作答。搜尋狀態直接使用 `evaluate_overall()`，而該函式把沒有筆試成績視為未通過，且 pending 優先於已確定的未通過。歷史列只補證書與筆試作答，沒有把術科「參／缺」納入搜尋成果。
- **修復（0.31.0-AICC／2026122411）** 只改學員搜尋。筆試沿用 `check_written_result()`，並依作答時間歸屬場次。搜尋層改用 Owner 確認的單次檢定規則。歷史資料讀既有筆試與出席參／缺。不改證書核發、場次考核、Dashboard 與 `evaluate_overall()`。
- **預防** 學員搜尋的歷次筆試不得只因時間窗對不到就丟棄已存在的筆試成績。搜尋層不得把缺筆試成績直接當成未通過。歷史術科無分數時不得虛構分數。

### [BUG-20261224-AICC-ICERT-DOCK-01] 專注模式關閉時證書參數欄跑版
- **現象** 專注模式關閉時，證書編輯畫面下方參數欄左側被選單切掉，Y、大小、對齊與標籤錯位。
- **根因** 參數欄以整個視窗寬度置中並用 `100vw` 計算寬度。工作區比視窗窄時，參數欄伸進左側選單底下被裁切。
- **修復（0.31.0-AICC／2026122408）** 參數欄改依目前工作區的位置與寬度放置，欄位在窄寬時改為兩欄或單欄。Moodle 側板開關或 AICC 選單收合後，參數欄會重新對齊工作區。
- **不做** 不改欄位儲存與 PDF 座標。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-ICERT-POS-01] 講師證書預覽位置與 PDF 不一致
- **現象** 字級修正後，預覽上的發證日期與底圖「ISSUED DATE」的相對位置，仍和實際 PDF 不同。
- **根因** PDF 以儲存格繪字：左右對齊會內縮 TCPDF 預設 1 mm，文字在儲存格內垂直置中。預覽把欄位 X／Y 直接當成文字左上角。縮小畫布也讓對位不容易看準。
- **修復（0.31.0-AICC／2026122407）** 預覽改用與 PDF 相同的內縮與垂直置中。按下預覽證書會另開 A4 尺寸編輯畫面；點選欄位後，參數出現在畫面下方中央，完成後按儲存。
- **不做** 不改已核發證書的 PDF 座標語意。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-ICERT-PREVIEW-01] 講師證書預覽字級大於實際 PDF
- **現象** 模板預覽上的講師姓名與日期明顯大於實際產生的證書。
- **根因** 預覽畫布依寬度縮放座標，字級卻直接使用未縮放的 CSS pt。畫布小於實際 A4 時，文字相對底圖變大。
- **修復（0.31.0-AICC／2026122406）** 預覽字級依畫布寬度與 A4 寬度的比例縮放，與 PDF pt 字級對齊。
- **不做** 不改已儲存的欄位大小，也不改 PDF 繪製。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-ICERT-DATE-01] 講師證書印出「發證日期」
- **現象** 講師證書預覽與 PDF 的發證欄顯示「發證日期：2026年 12月 24日」。
- **根因** `instructor_certificate_engine` 用 `instructor_cert_issued_line` 把欄位名稱和日期接在一起。
- **修復（0.31.0-AICC／2026122405）** 證書正面只輸出年月日。編輯器右側欄位名稱仍叫發證日期。
- **不做** 不改資格效期欄的既有標示。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-ADMIN-RIGHT-01] 專注模式關閉時 Admin 右側跑版
- **現象** AICC 專注模式關閉時，Admin 講師證書模板頁最右邊的 Y、大小、對齊被裁切。
- **根因** 編輯器雙欄以視窗寬度判斷，沒有依 Moodle 主欄剩餘寬度換行。外殼 `overflow: hidden` 把超出的右側裁掉。
- **修復（0.31.0-AICC／2026122405）** 專注模式關閉時外殼限制在主欄寬度內。證書編輯器改為可換行，欄位輸入可縮小。
- **不做** 不改專注模式開啟後的滿版呈現。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-INSTCERT-PASS-02] Dashboard 講師認證通過人數漏計授權與展延
- **現象** 修正為只計講師認證班與高級影片後，Admin 手動授權、歷史既有講師資格與資格展延都沒有算進通過人數。
- **根因** `instructor_cert_stats::pass_count()` 排除了 `local_tm_cert_instlvl` 資格列。
- **修復（0.31.0-AICC／2026122404）** 通過人數改為同一等級不重複講師。來源包含認證班通過、高級影片通過、手動授權、歷史既有資格與展延。展延不另外加人。
- **不做** 不改一般檢定統計，也不改講師資格授權本身。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-INSTCERT-PASS-01] Dashboard 講師認證通過人數誤計既有講師資格
- **後續** Owner 更正口径：手動授權、歷史既有資格與展延都算通過。見 BUG-20261224-AICC-INSTCERT-PASS-02。
- **現象** Admin Dashboard「講師認證成果」在尚未辦理講師認證班時，初／中／高級通過人數都顯示同一批既有講師人數。
- **根因** `instructor_cert_stats::pass_count()` 直接統計 `local_tm_cert_instlvl` 各等級授權列。歷史手動授權與既有講師資格都被算成認證通過。
- **修復（0.31.0-AICC／2026122403）** 初／中級只計講師認證班中筆試、術科、試教皆通過的不重複講師。高級只計高級影片審核通過。同一人同一等級只計一次，展延不重複。Admin 手動授權不計入。
- **不做** 不改一般檢定統計，也不改講師資格授權本身。
- **預防** 見強制檢查清單。

### [BUG-20261224-AICC-INSTR-SEARCH-01] 講師等級授權搜尋跳出 username Notice
- **現象** Admin 在「講師資格管理」的「各講師等級授權」輸入使用者 email 搜尋後，頁面最上方出現 `Notice: Undefined property: stdClass::$username in /usr/moodle/mymoodle/local/tm_certification/classes/r02_admin_stats.php on line 238`。未搜尋時不出現。
- **根因** `r02_admin_stats::instructor_rows()` 在有搜尋字時比對 `fullname`、`email`、`username`。講師名單來自 `catalog_manager::get_instructor_users_from_mapping()`，SELECT 只有 id、email 與姓名欄，沒有 `username`。PHP 讀取不存在的屬性即發出 Notice。
- **修復（0.31.0-AICC／2026122401）** 名單查詢補選 `u.username`。搜尋改以 `isset` 讀取 username，缺欄時當空字串，不再發出 Notice。
- **不做** 不改資格判定、統計口径、搜尋列文案或講師卡片顯示。
- **預防** 見強制檢查清單。搜尋函式讀到的 user 欄位必須由產生該物件的查詢選出。

## 2026-12-23

### [BUG-20261223-AICC-GRANT-GATE-01] 資格授予未重查先修
- **現象** 獨立審查指出：名冊雖擋下不符資格者，但中級講師資格授予與高級影片審核通過時沒有再查先修。
- **根因** `maybe_grant_qualification` 只看筆試、術科、試教；`assert_pass_conditions` 只看既有高級檢定條件。
- **修復（0.31.0-AICC／2026122311）** 中級授予再查是否曾取得初級講師資格。高級影片通過再查有效中級講師資格，審核頁同步停用通過。
- **不做** 不改 Admin 手動調整資格，也不改報名預覽規則。
- **預防** 見強制檢查清單。

### [BUG-20261223-AICC-CERT-TABLE-01] 手機證書表格欄位被擠壓
- **現象** 本機 QA 390 寬畫面：講師證書模板欄位表把「講師姓名」擠成逐字直排；我的證書學員證書表的下載按鈕只露出一角。
- **根因** 兩張表只有 `aicc-table`，沒有沿用其他營運表的 `aicc-table--nowrap` 與橫向捲動提示。
- **修復（0.31.0-AICC／2026122310）** 兩張表加上 nowrap 與既有捲動提示。
- **不做** 不改證書下載網址，也不改欄位設定功能。
- **預防** 見強制檢查清單。

### [BUG-20261223-AICC-CERT-LANG-01] 中文講師證書效期待補字串夾雜英文
- **現象** 本機 QA 以繁中預覽講師證書時，缺少到期日的效期列顯示「待補取得／Renew 日期」。
- **根因** `cert_renewal_deadline_pending` 的 zh_tw／zh_cn 未完整翻譯。
- **修復（0.31.0-AICC／2026122309）** 改為「待補取得／展延日期」與「待补取得／展延日期」。
- **不做** 不改效期計算，也不把缺少日期寫進證書資料。
- **預防** 證書與資格畫面用到的字串，中文語系不得留下未翻譯的英文單字。

### [BUG-20261223-AICC-FAVICON-01] 套用 Favicon 後全站 503
- **現象** 本機 QA 在外觀設定上傳頁籤圖示後，登入頁與其他頁回 HTTP 503。錯誤為 `Class 'local_tm_certification\html_writer' not found`。
- **根因** `appearance_manager` 位於 `local_tm_certification` 命名空間。`favicon_link_tags()` 呼叫未加 `\` 的 `html_writer`。圖示未設定時函式提早回空字串，所以先前只開外觀頁不會炸；一旦檔案存在，每個頁面的 head callback 都會 fatal。
- **修復（0.31.0-AICC／2026122306）** 改為 `\html_writer::empty_tag`。
- **不做** 不改 Theme、不改網站名稱。
- **預防** 見強制檢查清單。

### [BUG-20261223-AICC-UI-01] 搜尋列直排、證書欄位無標籤、影片審核沉底
- **現象** 本機 QA：學員搜尋與學生明細的 `aicc-filter-row` 直排成整寬輸入框；講師證書模板欄位只有 `x_fullname` 這類名稱；講師資格管理的影片審核排在全部講師卡片之後。
- **根因** 頁面使用了尚未定義的 `.aicc-filter-row`；證書欄位表格沒有 wrap 與欄位標籤；審核區塊接在既有授權清單後面。
- **修復（0.31.0-AICC／2026122308）** 補上篩選列 flex 排版與標籤；證書表格加上 wrap／`aria-label`；影片審核移到頁首，歷史紀錄仍在底部。高級檢定條件未符合時停用通過按鈕，後端拒絕規則不變。
- **不做** 不改資格判定、不擴大搜尋範圍。
- **預防** 見強制檢查清單。

## 2026-12-17

### [BUG-20261217-AICC-R09B] Classic 專注模式仍留下原生左側區塊欄
- **現象** Owner 再次回報專注模式左側 Panel 還在。本機 Boost 上 `#nav-drawer` 已隱藏且 AICC Panel 貼齊左側，不能解釋這次回報。
- **根因** Moodle 3.10 Classic 主題沒有 `#nav-drawer`。原生導覽與網站管理放在 `.columnleft`。既有隱藏規則只處理 Boost 抽屜，Classic 左側區塊欄仍顯示，並把 AICC Panel 推到右側。Classic 主欄還用 `flex: 0 0 80%`／`60%` 占位。先前本機驗收只跑 Boost。
- **修復（0.29.9-AICC）** 只在 `body.aicc-plugin-page` 隱藏 Classic 左右區塊欄與 `[data-region="blocks-column"]`，並把主欄 `flex` 改為可填滿剩餘寬度。不改 Theme。恢復 Moodle 管理模式與原生 `/admin/` 不加這組規則。
- **不做** 不改 R10 已回報一致的 Panel 寬度，不改 Core／Theme，不操作 VM／正式站。
- **Owner 結案（2026-12-17）** 「這版ok了, 請收版」。正式收版 `0.29.9-AICC`。
- **預防** 見強制檢查清單。Classic 左側區塊欄必須與 Boost 抽屜分開驗證。

### [BUG-20261217-AICC-R09] Admin 專注模式留下原生抽屜占位
- **現象** 專注模式已開啟，恢復入口出現，但 Moodle 原生左側管理區仍占位，AICC Panel 與主內容被向右推移。
- **根因** 學員、講師與 Admin 專注模式都走 `app_frame::uses_aicc_chrome()`，並在 shell 頁加上 `body.aicc-plugin-page`。`aicc_app_frame.css` 會把 `#nav-drawer` 設成 `display:none`。Boost `columns2.php` 在 `drawer-open-nav=true` 時仍加上 `body.drawer-open-left`，編譯後 CSS 在寬度至少 768px 時保留 `margin-left:285px`。抽屜隱藏後，這段 body margin 沒有被清掉，所以畫面留下空白占位。先前 harness 沒有 Moodle 抽屜與這段 body margin，不能代表實機。
- **修復（0.29.8-AICC）** 只在 `body.aicc-plugin-page` 清掉左右 margin／padding，包含 `drawer-open-left` 與 `drawer-open-right`。原生 `/admin/` 不在 `is_shell_page()` 範圍，不加 `aicc-plugin-page`，原生管理 Panel 維持。`is_sensitive()` 只用於課程導向，不是 chrome 隱藏開關。恢復 Moodle 管理模式後不再載入這組隱藏規則。外框 CSS 改用 cache-bust URL。
- **不做** 不改按鈕文案狀態以外的權限，不改 Moodle Core／Theme，不把 Admin 導成講師或學員。
- **預防** 見強制檢查清單。隱藏原生抽屜後必須同時清掉 Boost 留下的 body margin。

### [BUG-20261217-AICC-R10] 檢定儀表板左側 Panel 寬度與其他頁不一致
- **現象** Owner 實機截圖顯示講師檢定儀表板左側 Panel 約 213px，合格考場約 242px。先前 1px `border-box` 修正不是這次主因。
- **調查** 儀表板使用 `render_home_panel()` 與 `aicc-shell--home`，其他頁使用 `open_shell()`。兩邊都輸出同一個 `.aicc-shell__nav`，寬度來源是 `--aicc-nav-w`。首頁 critical CSS 曾寫死 `--aicc-nav-w:248px`，會讓儀表板忽略外觀設定；合格考場與教材中心則吃 appearance token。本機外觀寬度是預設 248，因此這項覆寫在本機不會造成 29px 差。
- **本機結果** Moodle 3.10.4、Boost、1440px、抽屜偏好開啟。講師、學員、Admin 專注模式的儀表板、合格考場、教材中心，Panel 寬度都是 248px，主內容起點都是 248。Owner 的 213／242 差距在本機沒有重現，當時維持 NOT VERIFIED。沒有再加一組覆寫寬度的 CSS。
- **修復範圍** 首頁 critical CSS 不再覆寫 `--aicc-nav-w`，儀表板與其他頁共用同一個外觀 token。
- **Owner 確認（2026-12-17）** 講師檢定儀表板與合格考場的 Panel 寬度一致了。其後「這版ok了, 請收版」。正式收版 `0.29.9-AICC`。本機當時未重現的 213／242 差距不改寫成本機量測 PASS。
- **預防** 見強制檢查清單。禁止用簡化 harness 的 248px 結果代替實機量測。

### [ENH-20261217-AICC-MONTHFOLD] 檢定應考人次展開／收合（0.29.4-AICC）
- **需求** Admin、講師檢定儀表板、我的開課共用圖表超過 5 筆時預設收合，可展開全部。
- **做法** 共用 `render_stat_monthly()`、`stat_monthly_fold.js`、`styles_dashboard.css`。長條寬度仍用完整序列最大值。高度動畫用量測 `max-height`。
- **審查修正** 手機 40px 點擊區被 shell 選擇器蓋掉；收合後若圖表已離開畫面，改捲回整張圖表與按鈕。
- **Owner 結案（2026-12-17）** 實機確認展開／收合及 UX 動畫流暢。正式收版 `0.29.4-AICC`。
- **預防** 見強制檢查清單。

### [ENH-20261217-AICC-YEARPICK] 時間篩選新增特定年度（0.29.3-AICC）
- **需求** 七種模式含「特定年度」；圖表標題改為「檢定應考人次」。
- **做法** 共用 `dashboard_date_filter` 新增 `yearpick`／`aicc_year`。年度選項由場次、證書與完成測驗的最早紀錄至目前年動態產生，最新年在上。區間為該年 1 月 1 日至 12 月 31 日。Admin、講師檢定儀表板、我的開課、管理列表搜尋與 Excel 沿用既有 `from_request()`／`url_params()`。
- **不做** 不改首次應考、等級去重、通過率公式、角色權限，也不改 Admin 額外管理卡口径。
- **結案** 併入 `0.29.4-AICC` 正式收版。0.29.3 當時 Moodle 實機畫面維持 NOT VERIFIED。
- **預防** 見強制檢查清單。

### [BUG-20261217-AICC-PERIOD-01] 全站共用統計卡未跟隨時間篩選
- **現象** 講師檢定儀表板與 Admin Dashboard 切換「本月」後，每月應考人次、各等級成果與場次清單會變，前三張共用卡仍顯示全歷史場次／人次／通過人次；通過率會變。
- **根因** `r02_stats::summary()` 已能算期間卡，但講師全站與 Admin 呼叫時未開 `$periodcards`。明細與 Admin 共用 Excel 也對人次／通過忽略期間。
- **修復（0.29.2-AICC）** 兩頁改呼叫 `summary(0, from, to, true)`；Admin 明細改 `details(..., false)`；共用 Excel 帶目前期間。期間卡改用「檢定場次／檢定人次／通過人次」，「全部」仍用累積名稱。不改首次應考、等級去重、跨年通過歸戶與期間通過率公式。
- **結案** 併入 `0.29.4-AICC` 正式收版。0.29.2 當時 Moodle 實機畫面維持 NOT VERIFIED。
- **預防** 見強制檢查清單。全站共用卡、明細、Excel 必須同一期間口径。

### [BUG-20261217-AICC-PERIOD-02] 我的開課搜尋送出後時間篩選被清除
- **現象** 我的開課已選本年／本月後，送出下方搜尋／狀態／等級／年度，期間回到「全部」。
- **根因** 清單篩選 GET 表單只送 `q`／`status`／`level`／`year`，沒有帶目前日期篩選參數。
- **修復（0.29.2-AICC）** 搜尋表單補上目前 `dashboard_date_filter::url_params()`。個人統計范围與權限不變。
- **結案** 併入 `0.29.4-AICC` 正式收版。
- **預防** 見強制檢查清單。

## 2026-12-16

### [BUG-20261216-AICC-R02-13] Admin Dashboard 統計卡樣式異常
- **現象** Owner 實機：Admin Dashboard 卡片標題過小、數字未放大、Icon 與內距異常；講師 Dashboard 正常。
- **根因** 卡片視覺規則掛在 `body.aicc-plugin-page`。Admin 不是 learner audience，`/my/` 不會加上該 class。統計卡又是 `<a>`，會吃到 Boost 連結樣式。
- **修復（0.29.1-AICC）** 沿用講師卡片規則，改掛 `#region-main .aicc-shell`／`.aicc-shell`。Admin 仍保留原生 chrome。管理卡補上既有圖示；級別與縣市改為既有圖表面板層次。不改統計口径。
- **預防** 見強制檢查清單。刪除列表可批次預載封鎖碼，但 `get_block_codes()` 的鎖定後重查必須重新計算。

### [BUG-20261216-AICC-R02-01] 講師儀表板時間篩選在 /my/ 失效
- **現象** 本機 QA：登入後儀表板停在 `/my/`。點「本年」晶片連到 `/?aicc_period=year`，Moodle 把已登入使用者從 `/` 轉到 `/my/` 並丟掉查詢字串，畫面仍是「全部」。直接開 `/my/?aicc_period=year` 則篩選正確。
- **根因** 首頁／我的首頁注入的 Dashboard 時間篩選一律以 `dashboard_landing_url()`（`/`）當 action。登入預設首頁是 myhome 時，查詢參數無法存活。
- **修復（0.28.0-AICC）** 篩選改用目前頁：`mydashboard`／`my-index` 用 `/my/`，frontpage 仍用 `/`。登入／側欄落地網址不變。
- **預防** 注入到 `/` 與 `/my/` 的 GET 篩選、明細、晶片不得寫死站首；必須跟實際渲染頁走。Moodle 把 `/` 轉 `/my/` 時不會保留 query。

### [BUG-20261216-AICC-R02-12] 我的開課統計卡未跟隨時間篩選
- **現象** Owner 實機：切換時間篩選後，我的開課四張卡仍顯示該講師 overall 數據。每月應考人次與各等級成果已正確跟隨。
- **根因** 個人統計沿用講師全站 Dashboard 的累積卡口径，場次／人次／通過人次固定全歷史；明細也對累積卡忽略期間。
- **修復** 僅我的開課改為期間卡：場次依場次開始時間、人次依首次應考日、通過人次依首次通過日、通過率仍用期間首次應考母體的最終通過結果。卡片名稱改為檢定場次／檢定人次／通過人次／通過率。講師全站 Dashboard 不改。
- **預防** 我的開課卡片、明細、Excel 與目前時間條件必須同一口径；全站講師頁的累積卡規則不可被個人頁修正覆寫。

### [BUG-20261216-AICC-R02-02] 各等級成果列分子與通過率口径不一致
- **現象** 獨立審查：若 2025 首次應考未通過、2027 才首次通過，2025 期間通過人次為 0、期間通過率可更新為 100%。等級列若顯示 `0/1 · 100%`，會把兩種口径混在同一列。
- **根因** `render_stat_levels()` 用期間首次通過人次當分子，通過率卻用 ever-passed／期間首次應考母體。
- **修復（0.28.0-AICC）** 等級列改顯示 `ratepassed/attempts · rate`。期間首次通過人次仍只用於累積／期間通過人次卡，不拿來當等級列分子。
- **預防** 各等級成果列分子必須與該列通過率同一口径。

### [F-P6D-1] AICC 自訂登入頁錯誤碼對調，錯誤密碼顯示「cookies 未啟用」
- **現象** P6 round-2 2.6：自訂登入 ON 時對 Core `/login/index.php` POST 錯誤密碼（或未知帳號）→ `login.php?errorcode=3` → 顯示 cookies 未啟用。TM 斷線時同一路徑蓋掉「無法連線至 TM Online Training」營運訊息（4.1b）。
- **根因** `login.php` 的 URL `errorcode` switch 把 1／3 對調（0.21.0-AICC 引入）。另外 Core 在讀取 `$SESSION->loginerrormsg` 之前就轉址到 `alternateloginurl`，橋接營運訊息留在 session 未被顯示。
- **修復（0.27.3-AICC）** 依 Core 對應 1 cookiesnotenabled／2 invalidusername／3 invalidlogin，補 4 sessionerroruser；未知碼仍 fail-closed 為 invalidlogin。GET 帶 errorcode 且 `$SESSION->loginerrormsg` 有值時優先顯示該訊息並清除。
- **未修** 1.11（自訂登入 OFF）「switched off」重複兩次：來自 Core `loginform.mustache` 同時輸出 `accesshide` 讀屏連結與可見 alert，非外掛重複 echo；畫面上只顯示一次，不覆寫 Core 樣板。
- **預防** 見強制檢查清單 errorcode 條目。

## 2026-12-14

### [BUG-20261214-AICC-R12] 預覽上傳按鈕雙重 chrome
- **現象** 新增學員單筆／批次「預覽上傳」左右多餘藍色區塊，外層有邊框與陰影。
- **根因** 單一 submit 被包進 `.aicc-sticky-actions`（多按鈕列用的 sticky 底欄），再疊 Moodle `btn-primary`／空白標籤欄。
- **修復（0.26.5-AICC）** 單筆／批次表單改為純 mform submit；ops CSS 清掉 submit 列容器邊框／陰影／空白 `col-md-3`。預覽確認多按鈕列仍用 sticky。未改預覽／匯入邏輯。
- **預防** `aicc-sticky-actions` 僅用於「兩個以上」操作並排；單一主按鈕不要包 sticky。

### [BUG-20261214-AICC-UI-01] 時間篩選器像純文字、Dashboard 區塊緊貼
- **現象** 0.26.2 實機：篩選選項擠成無樣式連結；區塊垂直間距消失。
- **根因** 首頁注入的 `styles_dashboard.css` 無版本 query，易吃到升級前舊檔；critical CSS 未含篩選器；chip 選擇器權重敵不過 Boost `#region-main a`；區塊靠分散 margin，CSS 失效時全變 0。
- **修復（0.26.3-AICC）** `asset_url(?v=&m=)`；critical CSS 補 date-filter／stack；高權重 chip 規則；`.aicc-dash-stack{gap:16px}`。未改篩選計算邏輯。
- **預防** 凡非 Theme CSS 管線的外掛 stylesheet，必須帶 plugin version／mtime；新增 UI 元件時同步寫入 critical CSS；區塊間距優先用單一 stack gap。

### [BUG-20261214-AICC-F01-F04] 0.26.1 實機驗收四項修正
- **現象** 登入雙 Logo 上下排／高度不一；時間篩選僅自訂區間且過密；「全部場次」文案與間距；講師新增場次仍見狀態欄。
- **修復（0.26.2-AICC）** Logo `nowrap` 並排＋共用高度＋「｜」；Dashboard 快速期間選項；「所有檢定場次」＋上間距；講師隱藏狀態並後端強制 OPEN／保留原狀態。
- **預防** 雙 Logo 勿用 `flex-wrap`＋`max-width:100%`；狀態欄隱藏必須搭配後端忽略 posted status。

### [BUG-20261214-AICC-SEC-01] 講師編輯場次可竄改隱藏 id；報名覆寫既有科系
- **現象** 獨立安全審查：講師 POST 竄改隱藏 `id` 可更新非本人場次並進入 roster；`provision_or_link_user`／先修路徑／批次會覆寫既有帳號 `user.department`（含職員）。
- **根因** 權限只檢查 URL `$id`，儲存使用 posted `$data->id`；科系寫入採「有值就覆蓋」。
- **修復（0.26.1-AICC）** 送出時強制 `posted id === URL id`，更新前再驗 instructor 歸屬。既有帳號僅在科系空白時填入（`fill_department_if_empty`）；新建帳號仍必填寫入。
- **預防** 任何 create/edit 表單：URL 與隱藏主鍵必須交叉驗證；既有 user 欄位更新預設「空白才補」，勿無條件覆蓋。

## 2026-12-11

### [BUG-20261211-AICC-07] 場次申請表單日期控制項直排、必填圖示貼右緣
- **現象** 正式環境「我的開課 > 場次申請」的日、月、年、時、分各自直排，日期區與按鈕區留白很大，必填圖示在畫面最右側。結束時間顯示「標示已結束」。初級已選，考場仍寫「請先選擇等級」。
- **根因** 外掛 CSS 與 Moodle Form API／Bootstrap 衝突，不是 Theme 或 Core 缺陷。`styles/my_courses.css` 把表單內每個 `.fitem`（含日期群組的每一段）設成整行寬。`styles/ops_pages.css` 用 `!important` 框住所有 `fieldset`，蓋過日期群組的 `border-0`。必填圖示的 `ml-md-auto` 在滿寬標籤列上被推到右緣。語系檔 `session_end` 先寫「結束」，後一行又寫成「標示已結束」，PHP 以後者為準；結束場次按鈕與結束時間欄位共用這個鍵。考場腳本在已有等級時仍放入「請先選擇等級」那一項，而且它是預設選取。
- **修復（0.24.4-AICC）** 只在 `.aicc-shell` 內把日期片段改回橫向、可換行；日期與按鈕的 `fieldset.border-0` 不再加框；必填圖示改貼欄名；送出與取消同一列。結束時間用回「結束／End／结束」，結束場次按鈕改呼 `session_close`。等級已選時提示改為「請選擇考場」。未改 Theme、Core、資料表與申請查詢。
- **預防** 外掛不得把 `.mform .fitem` 設成 `width:100%` 而不排除 `.fdate_time_selector > .fitem`。不得用會覆寫既有鍵的第二個 `$string['session_end']`。

### [BUG-20261211-AICC-04] 正式環境講師看不到歷史場次與統計（調查中）
- **現象** 0.24.2 驗收帳號的 Dashboard 四項皆為 0，我的開課也沒有歷史場次。
- **目前判斷** 兩個畫面都只認 `local_tm_cert_sessions.instructorid`。有效帳號 1585（firstname 郭軒宏、lastname 高雄高工）名下只有場次 25、26，皆為未結束且無名冊。Dashboard 為零符合這份資料。我的開課預設 `status=all`，以 1585 登入應列出這兩筆。`login_username matches=0` 只代表傳入字串不是 username 或 email，尚未證明驗收當時的瀏覽器就是 1585。匯出範圍已確認為 2026-11-30～2026-12-10，套件內場次 4 筆，`stale_skipped=0`、`failed=0`。其餘 14 筆是 AICC 站上既有場次，不是這包匯入的。不改統計公式、不補正歸屬。補移轉 SOP 待 Owner 審查後才執行。
- **結案** Owner 已比對：1585 的兩筆未結束場次與三筆未軟刪申請在新舊站一致。不補移轉、不改統計。全站歷史尚未全面比對。

### [BUG-20261211-AICC-05] 講師 Dashboard 統計卡貼邊，且工作區重複批次下載
- **現象** 0.24.2 正式畫面四張統計卡沒有內距；工作區上方與側欄都有證書批次下載。
- **根因** `.aicc-stat-card` 同時是 `.aicc-panel`。`styles_dashboard.css` 的 panel 規則沒有 padding，且載入順序讓它蓋過其他頁的 panel 內距。圖表面板沿用同一個沒有內距的 panel。
- **修復（0.24.3-AICC，已驗收）** 統計卡與圖表面板使用 `body.aicc-plugin-page` 下更高優先權的 padding。講師工作區不再放批次下載按鈕，側欄入口保留。

### [BUG-20261211-AICC-06] 正式環境地址定位失敗，並新增 Google Maps 網址帶入座標
- **現象** Owner 在正式環境輸入地址後無法取得經緯度。原因可能是對外 HTTPS、DNS、憑證、Proxy 或 Nominatim 回應，尚未取得該主機的診斷輸出。
- **處理（0.24.3-AICC，已驗收）** 既有地址定位保留。另加 Google Maps 網址：網址裡已有地點座標時不對外連線；只有畫面中心時提示確認；短網址只允許 `https://maps.app.goo.gl/`，最多四次轉址，不讀 HTML、不寫地址。診斷腳本 `tools/aicc_0243_geocode_diag.php`。
- **待追蹤** 正式環境地址定位失敗的網頁端根因尚未確認。不阻擋 0.24.4 結案。

### [BUG-20261211-AICC-01] 檢定人次未計入已有結果但沒有點名的學員
- **現象** 0.24.1 只計算點名 `present`／`late`。已有通過或未通過、但現場沒有簽到或點名的學員不會出現在人次。
- **修復（0.24.2-AICC）** 缺考仍優先排除。沒有點名列時，既有 `evaluate_overall()` 已完成判定的名冊計入人次與通過率分母。未完成判定且沒有出席點名者不計。未加欄位、未補點名、未改歷史資料。

### [BUG-20261211-AICC-03] 撤銷講師後原生教材頁拋出型別錯誤
- **現象** `require_login` 傳入的 `$cm` 是 `cm_info`。`material_access::may_read_cm()` 要求 `stdClass`，撤銷講師角色後開啟教材頁會中斷，而不是拒絕存取。
- **修復（0.24.2-AICC）** 守衛先轉成只含 id、course、modname 的物件再判斷。檔案閘道本來就回 404。選課列不因讀取而改變。

### [BUG-20261211-AICC-02] 英文角色設定標題出現問號
- **現象** `setting_roles_heading` 英文為 `Logical identity ? Moodle roles`。
- **修復（0.24.2-AICC）** 改為 Owner 核定的 `Logical identity and Moodle roles`。繁中原文不改。

## 2026-12-10

### [BUG-20261210-AICC-11] BUG-0240-001 Admin 考場表單沒有地圖與拖曳標記
- **現象** 0.24.0 考場維護只有地址定位按鈕與經緯度欄，沒有地圖預覽，也不能拖曳標記。
- **根因** 實作時把規格第 4 項與開發指令 7.4 的拖曳調整誤判為範圍外。
- **修復（0.24.1-AICC）** 同一張表單載入既有 MapLibre／OpenFreeMap。定位或既有座標會移動標記；拖曳與手動經緯度雙向同步。未按儲存不寫資料庫。地圖或定位失敗時仍可手動輸入。

### [BUG-20261210-AICC-12] BUG-0240-002 檢定人次含未點名名冊
- **現象** 0.24.0 把「不是缺考」的核准名冊都算檢定人次，沒有點名列也會計入。
- **根因** 統計把缺考當成唯一排除條件。Owner 確認人次只計算已確認出席。
- **修復（0.24.1-AICC）** 只計 `local_tm_cert_rollcall.status` 為既有值 `present` 或 `late` 的核准名冊。`absent`、沒有點名列、待審、已移除都不計。通過人次與通過率分母仍只含已完成判定者。未改點名、評分或歷史資料，未加欄位。

### [BUG-20261210-AICC-13] BUG-0240-003 地址定位沒有站台頻率控制
- **現象** 定位按鈕可連續送出，相同地址也會重複打公開 Nominatim。
- **修復（0.24.1-AICC）** 按鈕在請求中停用。伺服器用既有 lock 把對外查詢隔開約 1.1 秒，並用 application cache 記住相同地址。失敗時保留手動輸入。公開考場頁不呼叫定位。

### [BUG-20261210-AICC-09] BUG-007 變更密碼頁 Invalid get_string newpasswordagain
- **現象** Owner 以 0.23.3-AICC（`2026121006`）實機開個人設定「變更密碼」出現 `Invalid get_string() identifier: 'newpasswordagain' or component 'moodle'`，stack 指向 `account.php` 約第 280 行。
- **根因** Moodle 3.10.4 核心沒有 `newpasswordagain`。`oldpassword`／`newpassword` 存在，但本頁需要「目前密碼／新密碼／確認新密碼」三個標籤，不宜綁死 Core 用詞。
- **修復（0.23.4-AICC）** 改用外掛字串 `aicc_account_password_current_label`／`new_label`／`confirm_label`（en＋zh_tw＋zh_cn）。未關 debug、未改 Core 語系。密碼驗證仍走 auth plugin、`check_password_policy`、`user_update_password`。
- **預防** 個人設定頁所有 `get_string` 必須存在於外掛語系；靜態測試 `tools/aicc_0234_regression_test.php`。

### [BUG-20261210-AICC-10] UI-001 Header 頂端語言切換重複
- **現象** 學員／講師所有 AICC 頁 Header 左上有「繁體中文 English」，與登入頁、使用者選單、個人設定語言重複。
- **修復（0.23.4-AICC）** 共用 `dashboard_helper::shell_header_tools()` 只保留手機選單鈕。桌面隱藏 `.aicc-shell__tools`，避免空白。登入頁 `aicc-login__lang`、個人設定語言、預設繁中與 cookie、Admin 原生語言不變。

### [ENH-20261210-AICC-04] ENH-004 場次名單所屬單位
- **需求** 講師檢定場次學員名單新增唯讀「所屬單位／Institution」，位置在身分證欄與電子郵件之間，來源 `user.institution`，空白顯示「—」。
- **實作** `enrolment_manager::get_session_roster()` 已 SELECT `u.institution`；名單一次讀出，不另查。未改匯出格式。

### [ENH-20261210-AICC-05] ENH-005 身分證補登改 Modal
- **現象** 每一列都有身分證輸入框與儲存，名單可能暴露資料。
- **修復（0.23.4-AICC）** 名單只顯示已登錄／未登錄；`has_value_map()` 一次查 `niduniq` 且不回傳字號。補登按鈕開三步驟 Modal（輸入／預覽／確認）。預覽只寫 `$SESSION` token，確認才 `national_id_manager::set_for_user`。空白不清除。不擴大 `can_edit`。AJAX `nid_roster_ajax.php` 含 sesskey、roster ACL、預覽與確認皆重驗權限與重複。

### [BUG-20261210-AICC-08] BUG-006 講師專屬資源章節卡片裁切按鈕
- **現象** 0.23.2 實機：章節卡片高度不足，說明文字與下載按鈕被裁切。
- **根因** `.aicc-page-work` 為 column flex；`.aicc-panel` 預設 `flex-shrink:1` 且 `overflow:hidden`。工作區高度被 100vh shell 限制後，多張章節卡互相擠壓。
- **修復（0.23.3-AICC）** 章節／等級卡 `flex: 0 0 auto; overflow: visible; height: auto`。講師庫改為只顯示原生 Section 標題與支援教材（不含摘要、Label、說明、修訂日期）。空白章節不顯示。

### [BUG-20261210-AICC-07] BUG-005 手機版底部仍見 Moodle 課程類別
- **現象** 學員／講師在首頁向下捲動仍看到原生課程類別。
- **根因** Dashboard 注入 `#region-main` 第一個子節點後，Boost 仍輸出 frontpage 課程清單／類別於後方卡片。滿版 CSS 只藏 Header／Footer。
- **修復（0.23.3-AICC）** 僅 `body.aicc-plugin-page` 且 frontpage／myhome：隱藏 `#region-main` 中非 Dashboard 的兄弟節點，並以 JS 加上 `hidden`。Admin 無 `aicc-plugin-page`，不受影響。Quiz／Attendance／教材頁不是 frontpage，規則不套用。

### [BUG-20261210-AICC-06] BUG-003 原生個人設定 cannotedityourprofile
- **現象** 語言設定與頭像開原生 `/user/language.php`、`/user/edit.php` 出現權限錯誤；個人資料與改密跳出 AICC。
- **根因** Moodle 3.10 這些頁需要 `moodle/user:editownprofile`。學員／講師角色通常沒有此權限。不得為了讓功能可用而授予完整個資編輯權。
- **修復（0.23.3-AICC）** 共用 `account.php`：資料唯讀、頭像走 `process_new_icon`、密碼走 auth plugin `user_login`／`check_password_policy`／`user_update_password`、語言只寫 `user.lang`。選單不再連原生 profile／edit／language。登出仍 `/login/logout.php?sesskey=`。Posted `userid` 不符即拒絕。

### [BUG-20261210-AICC-05] BUG-004 手機版 Sidebar 橫向排列與空白
- **現象** UI08 FAIL：群組間大量空白、選單變橫向、出現水平捲軸、Header 過高、各頁 Layout 不一致；講師資源截圖看不到 Sidebar。
- **根因** `styles_dashboard.css` `@media (max-width:900px)` 把 `.aicc-shell__menu` 設成 `flex-direction:row; flex-wrap:wrap`，Dashboard 與教材中心各用一套規則。Dashboard 沒有抽屜按鈕。
- **修復（0.23.2-AICC）** 共用抽屜：預設收合、垂直項目、關閉鈕、遮罩、精簡 Header、右上角使用者選單。教材中心與講師庫走同一 `open_shell`。
- **預防** 禁止手機版把導覽改成 row wrap。

### [BUG-20261210-AICC-04] BUG-003 滿版後沒有使用者選單／登出
- **現象** 隱藏 Moodle Header 後無法開個人資料、頭像、改密、語言、登出。
- **根因** 滿版 CSS 關掉原生 usermenu，外掛未提供替代入口。
- **修復（0.23.2-AICC）** 共用 `dashboard_helper::shell_user_menu()`：連到 Moodle `/user/profile.php`、`/user/edit.php`（頭像）、`/login/change_password.php`、`/user/language.php`、`/login/logout.php?sesskey=`。桌面右上、手機圖示。不另建帳號後台。
- **預防** 滿版頁必須走共用 shell 元件，含使用者選單與 Sidebar。

### [BUG-20261210-AICC-03] BUG-002 原生課程網址未導回 AICC
- **現象** T08／S10 FAIL：學員與講師直接開檢定課程 `course/view.php` 仍停在原生課程頁。
- **根因** `is_course_home()` 寫成 `substr($path, -15) === '/course/view.php'`。needle 長度 16，比對永遠為假。`after_require_login` 只攔 pluginfile／resource／folder／url，不管課程首頁。`before_http_headers` 因此從未 redirect。
- **修復（0.23.2-AICC）** `request_path::ends_with()` 用 suffix 實際長度。`after_require_login` 對學員／講師的 mapped `course/view.php` 立刻 redirect（`$courseorid`，`preventredirect` 時不轉）。講師資源課轉 `materials.php?scope=instructor`，等級課轉 `materials.php?level=`。Admin、未對應課程、Quiz、Attendance、AJAX、檔案、登入不轉。未授權原生檔仍 deny，不寫 enrolment。
- **預防** 路徑比對測試見 `tools/aicc_0232_regression_test.php`。

### [BUG-20261210-AICC-02] BUG-001 Dashboard 頂端 htmlspecialchars array warning

### [BUG-20261210-AICC-02] BUG-001 Dashboard 頂端 htmlspecialchars array warning
- **現象** Owner 以講師帳號驗收 `0.23.1-AICC`（`2026121004`）時，AICC Dashboard 最上方出現 `Warning: htmlspecialchars() expects parameter 1 to be string, array given in /usr/moodle/mymoodle/lib/weblib.php on line 100`。滿版、教材中心與講師專屬資源入口仍可顯示。
- **比對** `0.22.2-AICC`（`3edbe7f`）→ `0.23.1-AICC` 新增 Layout／語言切換／教材導覽皆把字串傳入 `html_writer`。本 warning 來自更早（`0.13.6-AICC`）的 Dashboard 注入，`0.22.2` 亦含同一呼叫；本輪開啟 PHP Warning 後才被看到。
- **根因** Moodle 3.10.4 `html_writer::script($jscode, $url)` 第二參數是 script URL。`lib.php` `before_standard_top_of_body_html` 寫成 `html_writer::script('', ['src' => $jsurl])`。空字串 `$jscode` 為 falsy，函式把整個陣列當 `$url` 再包成 `['src' => $array]`，`html_writer::attribute()` 對非 `moodle_url` 的值呼叫 `s()`，`s()` 再呼叫 `htmlspecialchars()`。GitHub `v3.10.4` 的 `htmlspecialchars` 在 `s()`（約第 86 行），`p()` 在第 100 行；測站 weblib 行號可能因註解差異落在 100。不得把 Array 強制轉成 String，也不得關 Warning。
- **影響角色** 任何會注入 Dashboard 的帳號：學員、講師、Admin（只要看得到網站首頁儀表板）。語言切換僅學員／講師，不是本 warning 來源。
- **修復（0.23.2-AICC / `2026121005`，尚未封 ZIP）** 改為 `html_writer::script('', $jsurl)`。未改 Core／Theme，未關 debug。
- **預防** `tools/aicc_htmlspecialchars_array_regression.php`。禁止 `html_writer::script('', ['src' => …])`。

### [BUG-20261210-AICC-01] 教材中心 GET 會誤取消既有 manual 選課
- **現象** 0.23.0 在學員／講師每次 HTML 請求呼叫 `material_access::reconcile()`，對應不到核准名冊就 `unenrol` 任何 `enrol=manual` 列。
- **根因** 外掛沒有自己的 enrolment 標記；`sync_moodle_enrolment(..., 'unenrol')` 會拆掉該課所有 manual 選課，連帶 Quiz／Attendance／角色。`pluginfile.php` 也不走 `before_http_headers`，用選課當 ACL 無效。
- **修復（0.23.1-AICC / `2026121004`）** 刪除 GET reconcile。原生 resource／folder／url／pluginfile／tokenpluginfile 在 `after_require_login` 依 AICC 授權拒絕。既有選課只由原本名冊／講師區路徑處理。Quiz／Attendance CSS 不再隱藏 `#nav-drawer`。
- **預防** 禁止以 GET 寫入 `user_enrolments` 作為檔案權限。

---

## 2026-12-09

### [BUG-20261209-AICC-01] 0.21.6-AICC 集中 Hotfix（DEF-01／02／04／05＋身分證一致性）
- **現象**  
  1. DEF-01：`admin/review.php` 於 ≤1440px 時 Actions 欄被裁切需橫向捲動。  
  2. DEF-02：無效 `sessionid` 經 `session_manager::get_session()` 觸發 `MUST_EXIST` 例外並暴露表名 `local_tm_cert_sessions`。  
  3. DEF-04：`admin/enrol.php` 單筆新增／加入既有學員表單缺少身分證字號欄位，且單筆與 CSV 批次對既有不同身分證會自動覆寫，失敗時單筆亦未降級為警告。  
  4. DEF-05：批次匯入說明漏列選填身分證與 CSV／TXT 規格，與範本不一致。
- **修復（0.21.6-AICC / `2026120916`）**  
  1. `admin/review.php`＋`styles/ops_pages.css`：固定欄寬百分比（1920／1440／1280 零橫向捲動）並於 ≤1120px 改為帶標籤卡片式排列（1024／768／390 零橫向捲動）。  
  2. `session_manager::get_session()`／`reopen_session()`、`rollcall_manager.php`、`admin/cert_download.php`：改用 `IGNORE_MISSING`＋後端 `error_log`＋友善 `moodle_exception('error_session_not_found')`（不暴露表名／SQL／路徑，原權限檢查不放寬）。  
  3. `admin/enrol.php`＋`classes/batch_helper.php`：單筆表單補齊 `nationalid`（選填）並與 CSV 共用 `national_id_manager`；統一預覽與寫入規則（留空不清除、空白可補登、相同不異動、不同提示衝突不自動覆寫、重複拒絕、預覽與結果分離顯示並以 `NOTIFY_WARNING` 呈現失敗）；`admin/roster.php` 人工修正權限／遮蔽／稽核保留不變。  
  4. `lang/{en,zh_tw,zh_cn}` 同步更新批次說明與新增字串。
- **驗證**  
  PHP 7.2.34 & 7.4.33 語法檢查 84／84 PASS；真實瀏覽器＋PHP 7.2.34 Moodle E2E（含登入頁身分證查詢啟用→實測→還原及檢定主路徑回歸）34／34 PASS（見 `docs/aicc/qa/HOTFIX_0.21.6_REPORT.md`）。

---

## 2026-12-08

### [BUG-20261208-AICC-04] Sidebar 收合按鈕首次載入無反應
- **現象**  
  任意頁首次載入點擊 Sidebar 收合無反應；切換頁後才正常。0.18.1 實機仍失敗。
- **執行期重查（不得沿用 0.18.1 結論）**  
  1. Harness：單一路徑時事件有觸發且 width 249→77。  
  2. document capture + button onclick 同時呼叫 `toggleFrom` 會連觸發兩次互相抵銷（＝第一次沒反應）——0.18.2 試作已復現。  
  3. 測站可能仍用舊 `dashboard_shell.js`（Moodle jsrev／瀏覽器快取）。  
  4. Theme 覆寫 width 或 ≤900px 舊 CSS 可造成「有 class 無視覺」。
- **修復（0.18.2）**  
  PHP 內嵌 bootstrap + **僅** `onclick`；外檔不再加 document listener；JS URL version/mtime cache-bust；collapsed width `!important`；nav z-index；手機收合隱藏 menu。
- **預防**  
  `tools/aicc_shell_toggle_runtime_harness.html` + regression；禁止同時綁 document listener 與 onclick 到同一 `toggleFrom`。

### [BUG-20261208-AICC-03] U22 帳號查詢管理無法開啟（role_fix_names TypeError）
- **現象**  
  `admin/account_query.php` 載入失敗：`Argument 2 passed to role_fix_names() must be an instance of context or null, boolean given`。
- **根因**  
  自 `0.13.2-AICC`（commit `0d03b4bb`）起誤寫 `role_fix_names(null, true)`。Moodle 3.10.4 中 `role_fix_names($roleoptions, context $context = null, …)` 的第 2 參數必須是 context；`true` 觸發 TypeError。Phase 5 僅改 UI 包裝，**未引入**此錯誤，但 P5 驗收才測到 U22。
- **修復**  
  改為 `role_get_names($context, ROLENAME_ORIGINAL)`（與 `permissions_manager::role_options()` 一致）；回傳帶 `localname` 的角色物件，勾選／儲存邏輯不變。
- **預防**  
  `tools/aicc_role_get_names_regression.php`；禁止 `role_fix_names(null, true)`／`role_get_names(..., true)` 作 arg2。

### [BUG-20261208-AICC-02] AICC shell 內 Moodle 圖示變成方框叉叉
- **現象**  
  申請開課等表單頁：必填標記、日期選擇器日曆圖示顯示為紅／黑色方框叉叉。
- **根因**  
  `styles_dashboard.css` 使用 `.aicc-shell * { font-family: var(--aicc-font) }`，覆寫 Font Awesome（`.fa` 繼承文字字體後 `:before` 無法顯示圖示碼點）。外觀後台切換 `--aicc-font` 時同樣會污染圖示。
- **修復**  
  移除萬用 `*` 字體規則；於 `design_system.css` 對 `.fa`／`.icon` 等恢復 icon font stack（`!important`）。
- **預防**  
  禁止對 `.aicc-shell *`／`.aicc-scope *` 設定 `font-family`；文字字體只落在容器或明確文字元件。

### [BUG-20261208-AICC-01] Moodle 上傳外掛 ZIP 驗證失敗（空 tools/）
- **現象**  
  網站管理「從 ZIP 安裝外掛」回報：沒有找到提取出來的檔案 `tm_certification/tools/`，放棄安裝。
- **根因**  
  打包時 `tar` 把本機空目錄 `local_tm_certification/tools/` 寫進 ZIP；Moodle `tool_installaddon` 驗證解壓結果時對該目錄項目失敗。
- **修復**  
  刪除空 `tools/` 後重打 ZIP（`…_20261208.zip`）；版本仍為 0.13.4-AICC，不覆蓋舊 ZIP。
- **預防**  
  打包前確認外掛目錄無空資料夾；上傳前 `tar -tf` 檢查無孤立 `…/tools/` 等無檔案子路徑。

---

## 2026-12-07

### [BUG-20261207-AICC-01] 公開密碼復原信任前端身份／未走完整原生流程
- **現象**  
  `password_reset.php` 接受可任意竄改的 `usernameOrEmail`；僅呼叫 `send_password_change_confirmation_email($user)`，未建立／重用 `user_password_resets`，亦未完整走 auth／capability／原生重複申請邏輯。
- **根因**  
  查詢結果與復原請求之間缺少 session 綁定憑證；實作誤以為寄信函式即等於 Moodle 忘記密碼流程。
- **修復**  
  查詢成功時核發短效單次 `resetToken`（綁 session＋userid）；復原 API 只接受 token；後端呼叫 `core_login_process_password_reset`；並加隱私 ack 門檻與契約／回滾文件修正（0.13.4-AICC／2026120704）。
- **影響檔案**  
  `classes/account_query_service.php`、`api/v1/*`、`admin/account_query.php`、`docs/aicc/API_INTERFACE_CONTRACT.md`、`docs/aicc/INSTALL_AND_ROLLBACK.md`
- **預防**  
  凡跨請求授權公開動作，不得信任前端身分欄位；密碼復原必須對齊核心 `login/lib.php` 流程。

---

## 2026-08-31

### [BUG-20260831-01] 外掛寫〔參〕後成績簿空白，需手動重勾才有分數
- **現象**  
  外掛術科達標後出缺席畫面已勾〔參〕、備註有分數，但課程成績簿該出缺席項目仍空白；在 Moodle 出缺席頁再勾一次〔參〕並儲存後成績才出現。
- **根因**  
  `upsert_practical_mark` 只寫 `attendance_log`／`lasttaken`，未呼叫 `mod_attendance` 的 `attendance_update_users_grade()`（點名頁儲存才會觸發）。
- **修復**  
  寫入 log 後 best-effort 呼叫 `attendance_update_users_grade`（0.11.10／2026083101）。
- **影響檔案**  
  `classes/attendance_helper.php`、`version.php`
- **結果**  
  之後由外掛存術科即可同步成績簿；歷史已寫〔參〕但未進成績簿者，需重存術科或進出缺席頁再存一次補齊。
- **預防**  
  代理寫入 `mod_attendance` 時，行為需對齊該模組正式儲存路徑（含成績重算），不可只改資料表欄位。

---

## 2026-08-27

### [BUG-20260827-01] 全站證書搜尋噴 LOWER() / Undefined variable nameconcat
- **現象**  
  證書批次下載搜尋考生編號時：`Incorrect parameter count in the call to native function 'LOWER'`，且 notice `Undefined variable: nameconcat`。
- **根因**  
  `candidate_manager::search_examinees` 將姓名串接存成 `$fullnameconcat`，但 `sql_like` 誤用未定義的 `$nameconcat`，產生空的 `LOWER()`。
- **修復**  
  改為使用 `$fullnameconcat`（0.10.3／2026073049）。
- **影響檔案**  
  `classes/candidate_manager.php`、`version.php`
- **結果**  
  搜尋應可正常回傳列。

---

## 2026-08-26 — Windows 打包 zip 上傳 Moodle「無法偵測到外掛類型」（對齊 register）

### 問題現象
- 在 Windows 用 PowerShell `Compress-Archive`／`ZipFile::CreateFromDirectory` 打包後，Moodle 安裝頁顯示「無法偵測到外掛類型」。

### 根因
- ZIP 規範要求內部路徑用 `/`；上述 .NET Framework API 在 Windows 會寫入 `\`，Moodle 的 `ZipArchive` 無法辨識目錄結構與 `version.php`。

### 解法／預防
- 一律 `tar.exe -a -c -f local_tm_certification.zip -C "<專案根>" local_tm_certification`；上傳前檢查 0 筆含 `\` 的條目。細節見 `DEV_WORKFLOW.md` §4。

---

## 2026-08-25

### [BUG-20260825-01] 外掛上架前已通過術科者無法加入中／高級
- **現象**  
  上傳中級名單時，外掛上架前已在初級出缺席勾選〔參〕的學員被標「前一等級術科未通過」，無法送出。
- **根因**  
  前置檢查只認外掛 `practicalpass=1`，未認舊制以 `mod_attendance`〔參〕為術科通過的紀錄。
- **修復**  
  `evaluate_level_pass`：外掛術科通過 **或** 該等級對照出缺席活動任一時段有〔參〕／Present，皆算術科達標。
- **影響檔案**  
  `classes/prerequisite_helper.php`、`classes/attendance_helper.php`、語系、`version.php`（0.9.9／2026073041）
- **結果**  
  舊制已勾〔參〕的學員可通過中／高級前置檢查（仍須帳號、考生編號、筆試若必要）。

## 2026-08-17

### [BUG-20260817-01] 升級時「更新時無法執行」／rebuild_course_cache
- **現象**  
  升級 `local_tm_certification` 時出現多筆 debugging：`更新時無法執行`，堆疊含 `update_course` → `rebuild_course_cache` → `upgrade_ensure_not_running`（測試站／正式站皆有）。
- **根因**  
  `2026073037` 在 upgrade 中呼叫 `harden_all_mapped_courses()` → `update_course()`；Moodle 升級期間禁止重建課程快取。
- **修復**  
  `harden_mapped_course()` 偵測 `$CFG->upgraderunning` 時改為只寫 `course`／`enrol` 欄位，不呼叫 `update_course`／enrol `update_status`；`2026073039` 再安全重套一次。
- **影響檔案**  
  `classes/course_access_helper.php`、`db/upgrade.php`、`version.php`（0.9.7／2026073039）
- **結果**  
  後續升級不應再出現該警告；升級 savepoint 仍會成功。

## 2026-07-29

### [BUG-20260729-01] 建立場次頁 fullname() debugging
- **現象**  
  開啟 `admin/edit_session.php` 出現：  
  `You need to update your sql to include additional name fields in the user object.`
- **根因**  
  講師下拉查詢僅選到部分姓名欄位，`fullname()` 需要完整 name fields。
- **修復**  
  補齊使用者姓名相關欄位查詢，避免 fullname debugging。
- **影響檔案**  
  `local_tm_certification/admin/edit_session.php`  
  `local_tm_certification/classes/enrolment_manager.php`
- **結果**  
  訊息消失，頁面可正常載入。

### [BUG-20260729-02] XMLDB CHAR NOT NULL DEFAULT '' 警告
- **現象**  
  升級時出現：  
  `XMLDB has detected one CHAR NOT NULL column (name) with '' (empty string) as DEFAULT value...`
- **根因**  
  `db/upgrade.php` 建立 `local_tm_cert_venues.name` 時，將 `CHAR NOT NULL` 欄位預設值設為空字串 `''`。
- **修復**  
  將該欄位 default 改為 `null`（不使用空字串預設值），符合 XMLDB 規範。
- **影響檔案**  
  `local_tm_certification/db/upgrade.php`
- **結果**  
  `php -l` 通過；重新升級後不應再出現該警告訊息。

### [BUG-20260729-03] 升級錯誤：Call to undefined method database_manager::key_exists()
- **現象**  
  升級到含 `venuecode` 的版本時中斷：  
  `Call to undefined method database_manager::key_exists()`
- **根因**  
  `db/upgrade.php` 使用了較新版本才有的 `database_manager::key_exists()`，在 Moodle 3.9 不存在。
- **修復**  
  改為相容寫法：  
  - 若方法存在才使用 `key_exists()`  
  - 否則直接 `add_key()`，並容錯處理重跑時的重複 key 例外
- **影響檔案**  
  `local_tm_certification/db/upgrade.php`
- **防再發準則**  
  新增 upgrade API 時先確認最低支援版（Moodle 3.9）的方法可用性；遇到差異一律採 `method_exists + fallback`。

### [BUG-20260729-04] 左側「檢定管理」快捷入口未出現（暫緩）
- **現象**  
  首頁左側導覽可見「網站管理」「課程報名管理」，但「檢定管理」未出現。  
  網站管理原有項目已可正常展開／進入（先前干擾已排除）。
- **已嘗試**  
  1. `extend_settings_navigation` 掛節點 → 曾干擾網站管理，已還原為空實作。  
  2. 改以 `extend_navigation` + `showinflatnavigation = true`（比照 `local_tm_course`）。  
  3. 語系 `nav_main`（檢定管理）已存在；清除快取後仍未顯示。
- **現況**  
  `settings.php` 已有 `localplugins` → `local_tm_certification_cat`（與課程報名管理同結構）。  
  `lib.php` 的 global navigation 節點仍保留，但左側快捷入口**暫不繼續修改**，改記錄為已知問題。
- **影響檔案（現況）**  
  `local_tm_certification/lib.php`  
  `local_tm_certification/settings.php`  
  `local_tm_certification/lang/*/local_tm_certification.php`
- **待辦（之後再開）**  
  對照線上 Moodle 實際版／佈景與 `local_tm_course` 生效差異；必要時改掛 `root` admin category 或查 flat navigation 顯示條件。
  狀態：**OPEN / DEFERRED**

### [BUG-20260729-05] 審核開課申請按鈕點擊 HTTP 500
- **現象**  
  Dashboard「審核開課申請」點擊後出現 HTTP ERROR 500，頁面無反應／無法開啟審核列表。
- **根因**  
  `admin/review.php` 載入 Moodle `config.php` 路徑少了一層目錄：  
  誤用 `__DIR__ . '/../../config.php'`（指向 `local/config.php`），應為 `__DIR__ . '/../../../config.php'`。
- **修復**  
  與其他 `admin/*.php` 一致，改為三層上層路徑。
- **影響檔案**  
  `local_tm_certification/admin/review.php`
- **結果**  
  重新部署該檔後應可開啟審核頁（無需升版；若已快取可清快取）。

### [BUG-20260730-01] 下載學員登入名單 CSV 只見 debugging 一行
- **現象**  
  點「下載當次學員登入名單 CSV」後內容異常，出現  
  `Coding problem: $PAGE...` 之類 notifytiny debugging HTML。
- **根因**  
  `roster_export.php` 未先 `$PAGE->set_context()`，且 `roster_login_csv()` 呼叫 `fullname()`／檔名用 `format_string()`，在下載腳本中觸發 Moodle coding debug，HTML 混入 CSV。
- **修復**  
  匯出前設定 system context；姓名改組 `lastname+firstname`；清除 output buffer 後再送檔。
- **影響檔案**  
  `admin/roster_export.php`、`classes/batch_helper.php`（0.4.7）

### [BUG-20260730-02] 場次學員數含已移除名冊；講師場次缺人數／名單
- **現象**  
  1. Dashboard「已開場次」顯示學員數 3，實際現有名單僅 1（另 2 人已移除／刪帳）。  
  2. 講師視圖「我的授課場次」沒有學員數統計，也沒有「學員名單」按鈕。
- **根因**  
  1. `session_manager::count_enrols()` 預設 `count_records` 含 `status=cancelled` 列。  
  2. 講師 Dashboard 場次卡片未顯示人數、未放 roster 連結（管理視圖才有）。
- **修復**  
  1. `count_enrols()` 預設只計非 cancelled（現行名冊）。  
  2. 講師場次卡片對齊管理視圖：顯示人數＋學員名單／安插／術科按鈕。
- **影響檔案**  
  `classes/session_manager.php`、`index.php`（0.5.1）

### [BUG-20260730-03] 講師同時勾選多等級後頁面 debugging／無法儲存顯示
- **現象**  
  「講師等級授權」同時勾選兩個以上等級並儲存後，頁面出現  
  `Duplicate value '…' found in column 'userid'`（`instructor_level_matrix`）。
- **根因**  
  `get_records_select(..., 'userid,certlevel')` 以首欄 `userid` 當陣列鍵；同一講師多筆 active 等級列時鍵重複。儲存邏輯本已支援多等級，阻斷來自讀取而非寫入。
- **修復**  
  改選 `id, userid, certlevel`；明示多等級可同時持有；「我的證書」／講師封面改讀採認結果。
- **影響檔案**  
  `classes/catalog_manager.php`、`admin/instructors.php`（文案）、`my_certificates.php`、`classes/dashboard_helper.php`、語系（0.5.2）

### [BUG-20260730-04] 講師效期逾一年仍顯示有效；需依等級可設定月數
- **現象**  
  取得證書日設為 1 年以上仍顯示 Valid（因「一年內有授課」會自動延長）。且效期寫死 1 年，無法依等級調整。
- **根因**  
  `get_instructor_certificate_status()` 以 YEARSECS 或近期授課判定 Valid。
- **修復**  
  改為：錨點＝取得／Renew 較晚日＋Admin 各等級「效期月數」設定即時計算；拿掉授課自動延長；「我的證書」依等級顯示狀態／到期日。
- **影響檔案**  
  `classes/catalog_manager.php`、`settings.php`、`my_certificates.php`、`dashboard_helper.php`、`admin/instructors.php`、申請／場次閘門、語系（0.6.1）

### [BUG-20260730-05] 授課延長改為 Admin 開關；顯示「更新效期期限」
- **需求**  
  授課自動延長改為設定勾選；勾選後即時追溯重算。過期顯示「需立即更新」，有效顯示截止日。
- **修復**  
  新增 `instructor_extend_by_teaching`；錨點可含最後授課日。我的證書／封面顯示「更新效期期限：…」。
- **影響檔案**  
  `classes/catalog_manager.php`、`settings.php`、`my_certificates.php`、`dashboard_helper.php`、語系（0.6.2）

### [BUG-20260730-06] 關閉場次誤擋講師過期；文案與 CSV 表頭
- **現象**  
  關閉場次因講師效期過期噴錯；提示用語偏硬；登入名冊 CSV 表頭為英文。
- **修復**  
  `close_session()` 不再走完整驗證；效期閘門僅在新建／改講師或等級時檢查。文案改白話。CSV 表頭改走語系字串（中文站＝帳號／姓名／預設密碼／所屬單位）。
- **影響檔案**  
  `classes/session_manager.php`、`classes/batch_helper.php`、語系（0.6.3）

### [FEAT-20260730-07] 場次「關閉」改「已結束」＋自動結束＋刪除
- **規則**  
  結束時間到 → 自動「已結束」；講師仍可見，不可再加學員；僅 Admin 可重開／刪除（刪除＝資料移除）。
- **影響檔案**  
  `session_manager.php`、`sessions.php`、`roster.php`、`index.php`、`enrolment_manager.php`、`batch_helper.php`、語系（0.6.4）

### [FEAT-20260730-08] 儀表板 UI v3「檢定管理中心」
- **變更**  
  標題改為檢定管理中心；封面事實 pill／KPI／場次列版面；拿掉長說明文。
- **影響檔案**  
  `index.php`、`styles.css`、`dashboard_helper.php`、語系、`docs/dashboard_preview_v3.html`（0.6.5）

### [FEAT-20260730-09] 名單／新增學員分頁
- **規則**  
  「名單」只看表＋下載＋成績＋移除；「新增學員」獨立頁（單筆／批次分頁）。
- **影響檔案**  
  `admin/roster.php`、`admin/enrol.php`、`index.php`、`styles.css`、語系（0.6.6）

### [FEAT-20260730-10] 輸入成績頁 UI
- **變更**  
  封面 pill、成績表 status pill、不需筆試隱藏筆試欄、文案縮短。
- **影響檔案**  
  `admin/practical_scores.php`、`styles.css`、語系、`docs/scores_preview.html`（0.6.7）

### [FEAT-20260730-11] P7 通知（審核／指派／建帳）
- **規則**  
  核准：申請者＋（不同人時）開課講師分文案；駁回只通知申請者；新建帳寄密碼；既有加入預設不寄；刪帳不寄。失敗不擋主流程。
- **影響檔案**  
  `classes/notification_helper.php`、`application_manager.php`、`enrolment_manager.php`、`batch_helper.php`、`settings.php`、語系（0.7.0）

### [BUG-20260730-12] 申請開課換等級後考場驗證失敗
- **現象**  
  已選符合中級的考場／講師，送出卻顯示「所選考場與此等級不符或未啟用」。
- **原因**  
  表單選項只載入初始等級；JS 換成其他等級後，Moodle 送出／驗證與等級對照不一致。
- **修復**  
  考場／講師選項改載入全部啟用項作 whitelist，畫面仍由 JS 依等級過濾；伺服端用 `venue_matches_level()` 驗證。
- **影響檔案**  
  `apply.php`、`edit_session.php`、`catalog_manager.php`、`application_manager.php`、`session_manager.php`、語系（0.7.1）

### [FEAT-20260730-13] 申請／審核備註顯示 + 申請學員名單預覽
- **現象／需求**  
  1. 申請備註、審核備註寫入後列表／儀表板無處可見。  
  2. 申請開課附帶 CSV 時希望先預覽人數與姓名，確認後再送出。
- **修復**  
  - 審核列表與確認頁、儀表板「待審／我的申請」顯示申請／審核備註。  
  - 申請頁有 CSV 時先進預覽（課程資訊＋名單），確認後才寫入申請。
- **影響檔案**  
  `apply.php`、`admin/review.php`、`index.php`、語系、`version.php`（0.7.2）

### [FEAT-20260730-14] P8 中／高級前置資格檢查
- **規則**  
  中／高級不新建帳；Email 優先查找；須已通過前一等級（筆試若必要＋術科）；summary 顯示編號或不合格原因；申請／單筆／批次同一邏輯。
- **影響檔案**  
  `classes/prerequisite_helper.php`、`batch_helper.php`、`enrolment_manager.php`、`admin/enrol.php`、`apply.php`、語系、`styles.css`、`version.php`（0.8.0）

### [BUG-20260812-15] 既有編號帳號無法加入場次（無法核發考生編號）
- **現象**  
  預覽顯示既有編號，確認／單筆加入卻「無法核發考生編號」；名單仍為 0 人。
- **原因**  
  帳號 username 已是考生編號，但 `local_tm_cert_candidates` 仍被已刪除／不存在使用者佔用；綁定時直接失敗且批次不顯示細節。
- **修復**  
  佔用者已刪除或不存在時自動釋放並綁給現有帳號；若被有效帳號佔用則顯示明確錯誤；批次失敗附帶第一筆原因。
- **影響檔案**  
  `classes/candidate_manager.php`、`admin/enrol.php`、語系、`version.php`（0.8.1）

