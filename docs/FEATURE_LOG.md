# FEATURE_LOG — 檢定外掛

## 已結案（合格考場跨站整合）

### 2026-12-29 — P4～P6 跨站結案**【已結案】**

- **Owner 指示：** 「正式授權完成 P4～P6 結案紀錄。」確認 AICC 為合格考場資訊的唯一資料來源；原 Google Sheets 停止維護，但保留歷史資料。
- **Owner 正式網站驗收：** 「12 筆考場資料正常顯示，地區篩選、四種認證等級篩選、學校名稱搜尋及台／臺縣市搜尋皆正常。」
- **部署：** Owner 確認 TM Academy PR [#1](https://github.com/TM-Training-Center/TM-Academy-web/pull/1) 已合併，Firebase 自動部署成功。合併 commit `18b893ed300ea9dd7b3ca9813fd17ebf136898f3`。正式部署流程 `52478011873` 結果為 success。
- **狀態：** 已結案。結案紀錄見 `docs/aicc/venue-api-0330/CLOSURE.md`。
- **未改寫為 PASS：** Owner 未逐項回覆的畫面細節、正式網站 API 中斷與空清單畫面、Firebase 預覽網址跨來源讀取、HTTP 層 500 與空清單、後台上傳 ZIP 升級、PHP 7.2.24、MariaDB 10.3.28、VM、AICC 正式站外掛畫面。
- **Owner 確認：** 「結案內容確認無誤。」授權將結案文件 commit、push，並合併至 `aicc/main`。
- **不做：** 不追加測試、不重新打包、不部署、不修改產品程式。未實測項目維持 NOT VERIFIED。只合併 `aicc/main`。

## 已結案（0.33.0-AICC）

### 2026-12-29 — Owner 授權正式收版**【已結案】**

- **Owner 指示：** 「另請依既有規範完成 AICC 0.33.0-AICC 的正式收版。」
- **版本：** `0.33.0-AICC`（`2026122903`）。
- **基準：** 正式收版 `0.32.0-AICC`（`aicc/main` `9274818`）。工作分支 `feature/aicc-venue-directory-api`。不合併 `master`、`site-a/main` 或 `auth/main`。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.33.0_20261229.zip`（36,609,811 bytes，SHA-256 `1F5138F4F7A89BF703764E486CE536C8D4BF58F89EA5CC1341C955A072485568`）。
- **收版：** 產品 commit `2b2e7e6b3197b6ce0cae067fbeb074fb1bd5fab3`。PR [#26](https://github.com/sukueichang/moodle_certification/pull/26) 已合併至 `aicc/main`。合併 commit `39c79284cfd410d35a8843be89dd473466a334df`。Annotated Tag `aicc-v0.33.0`（object `f4f7678f7191f0941203c3f586e3fd2bf1ea3b6f`）指向同一合併 commit。
- **未改寫為 PASS：** HTTP 層 500 與空清單、後台上傳 ZIP 升級、PHP 7.2.24、MariaDB 10.3.28、VM。
- **TM Academy：** 收版當時 PR 尚未合併。其後 PR #1 已合併，Owner 確認正式部署與正式網站驗收完成。P4～P6 結案見上方紀錄。

## 已完成（AICC 0.33.0）

### 2026-12-29 — 合格考場資料整合（0.33.0-AICC）**【已收版】**

- **需求：** Owner 已確認 R01～R03，授權 P0～P2。其後確認 P2 比對無誤，並授權 P3、P4。考場管理新增機構版分類，並提供免登入、唯讀的公開考場 API。
- **基準：** 正式收版 `0.32.0-AICC`（`aicc/main` `9274818`，Tag `aicc-v0.32.0`）。工作分支 `feature/aicc-venue-directory-api`。
- **決策：** 機構版沿用 `local_tm_cert_venues.certlevel`，只列入考場專用分類；全域 `session_manager::level_options()` 不變。場次選項與成果統計排除機構版。公開範圍沿用 `listed`。地區由縣市對照推導。詳見 `docs/aicc/venue-api-0330/SPEC.md`。
- **狀態：** 已收版。P2 已確認正式 API 與 Google Sheets 各 12 筆一致。P4～P6 已結案，AICC 為合格考場唯一資料來源。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.33.0_20261229.zip`（36,609,811 bytes，SHA-256 `1F5138F4F7A89BF703764E486CE536C8D4BF58F89EA5CC1341C955A072485568`）。
- **目標版本：** `0.33.0-AICC`（`2026122903`）。

## 已結案（0.32.0-AICC）

### 2026-12-29 — Owner 驗收與正式收版**【已結案】**

- **Owner 結論：** 「本批功能已完成 Owner 實機驗收，測試無誤，正式授權收版。」
- **版本：** `0.32.0-AICC`（`2026122902`）。
- **基準：** 正式收版 `0.31.0-AICC`（`aicc/main` `6ed6bbf`）。工作分支 `feature/aicc-0320-qual-cert-gallery`。不合併 `master`、`site-a/main` 或 `auth/main`。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.32.0_20261229.zip`（36,603,682 bytes，SHA-256 `F05DC6498866A7E15834F08761631953C999D7EDE0D0A46B78AE0668841B01CF`；反斜線條目 0；與工作區外掛 226/226 檔案 SHA-256 一致）。zip 依 `.gitignore` 不入庫，交付紀錄見 `dist/aicc/DELIVERY_0.32.0-AICC_20261229.txt`。
- **未改寫為 PASS：** 中級有效資格完整效期、模板欄位更新後預覽快取、證書背景載入失敗畫面、`/favicon.ico` 與瀏覽器頁籤圖示延遲、場次名冊 30 人批次 ZIP、PHP 7.2.24、Moodle 3.10.4／MariaDB 10.3.28 實機重核、VM／正式站。詳見 `docs/aicc/qual-cert-0320/TEST_MATRIX.md`。
- **不做：** 不重新部署，不操作 VM 或正式站。不開始下一階段開發。
- **收版：** 產品 commit `842ad8e14ab2ebb7355ecc2831d30246d693f3b2`。PR [#24](https://github.com/sukueichang/moodle_certification/pull/24) 已合併至 `aicc/main`。合併 commit `a389322472b7a85ebc726bdf3d79c34b56e8ea54`。Annotated Tag `aicc-v0.32.0`（object `e650e076ebeb05e00369276bad66a67c4d820689`）指向同一合併 commit。只合併 `aicc/main`。來源分支未刪除。不合併 `master`、`site-a/main` 或 `auth/main`。

## 已驗收（AICC 0.32.0）

### 2026-12-29 — 批次證書 ZIP 下載修正**【已驗收】**

- **需求：** Owner 已確認本版先前介面及功能改善。正式收版前修正批次證書 ZIP 下載異常。傳入 `fullname()` 的使用者資料須包含 Moodle 必要姓名欄位。檢查下載輸出緩衝與 HTTP Header，避免除錯訊息混入 ZIP。不關閉全站除錯，不限制批次人數。
- **決策：** 三個 ZIP 組裝函式改用 Moodle `get_all_user_name_fields()` 取得姓名欄位。保留既有 PDF 產生、檔名與打包規則。下載過程的錯誤寫入錯誤日誌。一併修正外掛內同類姓名欄位缺漏。不改 Moodle Core／Theme。不操作 VM 或正式站。
- **狀態：** 本機 QA 已在 DEVELOPER 除錯下完成單筆、場次批次、學員證書下載 10 人與 30 人 ZIP。ZIP 可解壓，PDF 數量與中英文檔名正確。下載內容無除錯文字。場次名冊 30 人批次維持 NOT VERIFIED。Owner 其後回覆測試無誤。
- **目標版本：** `0.32.0-AICC`（`2026122902`）。

### 2026-12-28 — 講師資格資訊及證書展示介面升級（0.32.0-AICC）**【已驗收】**

- **需求：** Owner 已確認 R01、R02。R01 優化講師資格頁的效期、展延條件、規則說明，並同步 Admin 講師資格管理說明。R02 將「我的證書」改為講師證書展示館。不改資格判定、展延、證書核發與存取規則。
- **基準：** 正式收版 `0.31.0-AICC`（`aicc/main` `6ed6bbf`）。工作分支 `feature/aicc-0320-qual-cert-gallery`。不合併 `master`、`site-a/main` 或 `auth/main`。
- **決策：** 資格與展延只讀既有 `catalog_manager`／影片上傳矩陣，不另建判定。效期月數讀最高持有等級設定。證書預覽沿用既有講師證書引擎的模板欄位與背景，PDF 下載仍走 `instructor_cert.php`。
- **狀態：** 本機 QA 已完成 R01／R02 專項畫面與操作檢查。獨立 UI/UX Review 與 Code Review 均為 PASS WITH NOTES。測試矩陣見 `docs/aicc/qual-cert-0320/TEST_MATRIX.md`。Owner 其後確認本批功能實機驗收無誤。
- **目標版本：** `0.32.0-AICC`（`2026122802`）。

### 2026-12-28 — Owner 實機驗收修正：證書展示館精簡與 Favicon 舊快取**【已驗收】**

- **需求：** Owner 實機後要求兩項修正。講師證書主展示區保留，操作只留「下載 PDF」；證書自動適應展示區；切換只更新主展示、不重載、不重置捲動。縮圖比照學員證書預設尺寸與排列，只留等級名稱，並以品牌色外框標示目前選取。另調查舊 Chrome 設定檔仍顯示 Moodle 原生 Favicon、清除瀏覽資料後才出現新圖示。
- **決策：** 不改資格判定、證書核發與存取。不改 Moodle Core／Theme。Favicon 改以檔案內容識別放進網址路徑，並在頁面移除主題原生圖示宣告。
- **狀態：** 本機 QA 已完成本輪專項檢查。`/favicon.ico` 與瀏覽器頁籤圖示延遲維持未完全排除。Owner 其後確認本批功能實機驗收無誤。
- **目標版本：** `0.32.0-AICC`（`2026122803`）。

### 2026-12-28 — 講師證書展示館最終版面調整**【已驗收】**

- **需求：** Owner 確認左右雙欄。左側主展示區、右側縮圖列表。主證書縮至約 750 px 寬，深色容器隨證書縮小。標題改為「○級講師證書」，移除所有「目前展示」。選取縮圖用品牌色外框與淡色背景。手機改上下排列。
- **決策：** 只調整展示尺寸、版面與文案。保留上一輪 Favicon 修正。不改證書引擎、核發、資格管理與權限。
- **狀態：** 本機 QA 專項檢查 18 項通過，見 `docs/aicc/qual-cert-0320/layout-report.json`。Owner 其後確認本批功能實機驗收無誤。
- **目標版本：** `0.32.0-AICC`（`2026122804`）。

### 2026-12-29 — 介面文案修正及開發規範強化**【已驗收】**

- **需求：** Owner 實機後要求修正講師資格頁文案，並強化既有 UI 文案規範。保留現有版面及功能。須一併檢查 Admin 資格及展延說明。
- **決策：** 只改受影響介面的文案與必要標籤。日期、月份、等級、上傳容量依實際資料呈現。不改資格判定、展延機制、權限或證書引擎。不另建文案規範文件，只補強 `docs/aicc/UI_COPY_GUIDELINES.md` 與既有引用。
- **狀態：** 本機 QA 已完成講師資格頁、我的證書效期標籤與 Admin 資格說明的繁中／英文實際畫面檢查。文案品質審查獨立記錄於 `docs/aicc/qual-cert-0320/TEST_MATRIX.md`。Owner 其後確認本批功能實機驗收無誤。
- **目標版本：** `0.32.0-AICC`（`2026122901`）。

## 已結案（0.31.0-AICC）

### 2026-12-28 — Owner 驗收與正式收版**【已結案】**

- **Owner 結論：** 「實機驗收完成，測試無誤。」正式授權 commit、push、PR、合併 `aicc/main` 與正式 Tag。
- **版本：** `0.31.0-AICC`（`2026122801`）。
- **基準：** 含 Owner 已驗收的 `0.30.0-AICC` 場次建立者 ACL。不合併 `master`、`site-a/main` 或 `auth/main`。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.31.0_20261228.zip`（36,591,041 bytes，SHA-256 `BFB905B4FA4E4E3C293424E2D9C4AA4334610EB6E74986C6DF6FE33CCA3EE228`；反斜線條目 0；與工作區外掛 223/223 檔案大小一致）。zip 依 `.gitignore` 不入庫，交付紀錄見 `dist/aicc/DELIVERY_0.31.0-AICC_20261228.txt`。
- **UI 文案規範：** 權威條文在 `docs/aicc/UI_COPY_GUIDELINES.md`。`.cursor/rules/aicc-ui-copy.mdc` 為 alwaysApply。`AGENTS.md`、開發流程與 UI/UX Review 只引用該文件。
- **未改寫為 PASS：** 歷史參／缺、術科有結果但無數字分數、PHP 7.2.24、正式站 SSO／上傳容量、R04 母子站四格比對、待審核停用通過表單。詳見 `docs/aicc/instructor-lifecycle/TEST_MATRIX.md`。
- **延後：** 安裝升級頁遠端 pluginfo `cURL Error 6` 依 Owner 指示留待下一版。
- **不做：** 不重新部署，不操作 VM 或正式站。
- **收版：** 產品 commit `b98d3f4d2294b4ccdb6182c62ba7625bb3d667b9`。PR [#22](https://github.com/sukueichang/moodle_certification/pull/22) 已合併至 `aicc/main`。合併 commit `93d888180e3547888ad4b0043ea551a1c7009f76`。Annotated Tag `aicc-v0.31.0`（object `865245a6467b71e739c42fb3f8f8247db4900c0d`）指向同一合併 commit。只合併 `aicc/main`。來源分支未刪除。不合併 `master`、`site-a/main` 或 `auth/main`。PR #21 的 `0.30.0-AICC` commit 已包含於本版。

## 已驗收（AICC 0.31.0）

### 2026-12-28 — 學員搜尋成績顯示、文案與 UI 文案規範**【已驗收】**

- **需求：** Owner 授權 R01～R03。學員搜尋的筆試／術科空狀態改為一致顯示；「檢定中」只用於整體資格與檢定結果。修正搜尋頁文案。將 UI 文案原則寫入持久開發規範，供後續 Agent、Subagent 與 UI/UX Review 遵循。
- **決策：** 只改學員搜尋的顯示與文案，不改檢定判定、證書核發、成績來源與統計。文案規範以單一權威文件維護，其他 Agent 指引只引用。本次不全面重寫其他既有頁面。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 回覆實機驗收完成、測試無誤。本機 QA：筆試或術科尚無結果顯示灰色「尚無成績」；有結果的術科顯示已通過／未通過及分數。場次未結束時，檢定資格與檢定結果仍顯示檢定中，成績欄不顯示檢定中。無紀錄或不適用項目維持 —。搜尋頁文案已改，技術說明已移除。繁中與英文畫面已核對。測後暫改的場次與成績已還原。本機 QA 無出席模組，也沒有可歸屬的「有結果但無數字分數」術科列，該分數「—」實機列為 NOT VERIFIED。
- **版本：** `0.31.0-AICC`（`2026122801`）。

### 2026-12-24 — 場次起迄時間與未結束場次不得提前判定未通過**【已驗收】**

- **需求：** Owner 實機驗收 R01、R02。講師端場次介面須同時顯示開始與結束時間，資料取自實際場次，跨年度也要完整顯示。場次尚未結束且尚未通過時，學員搜尋總覽與歷次不得提前顯示未通過。已通過仍顯示已通過；場次已結束且未通過才顯示未通過；沒有紀錄顯示 —。高級只判斷術科。沒有場次的歷史資料維持筆試與參／缺規則。
- **決策：** 場次時間顯示只改講師相關頁面的呈現，不改 Dashboard 統計公式。搜尋狀態只改搜尋層，不改證書核發、考核成績與 `evaluate_overall()`。判斷場次是否結束只讀 `status` 與 `endtime`，搜尋過程不寫回場次狀態。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：我的開課、學員名單、術科成績、新增學員與簽到 QR 都顯示含年份的開始與結束時間；跨年度場次顯示 `2026/12/19 08:00 – 2027/01/19 17:00`。暫把單場學員筆試設為 87.5、術科未完成且場次未結束時，搜尋總覽與歷次都是檢定中；場次結束後改為未通過。已通過維持已通過。沒有紀錄顯示 —。高級未完成術科且場次未結束為檢定中。場次名冊仍用原本判定。Dashboard 場次與學生總數測後不變。本機 QA 未安裝出席模組，歷史「參／缺」實機列為 NOT VERIFIED。測後暫改的場次與成績已還原。
- **版本：** `0.31.0-AICC`（`2026122412`）。

### 2026-12-24 — 學員搜尋筆試歸屬、檢定狀態與歷史出缺勤**【已驗收】**

- **需求：** Owner 確認 R01～R03。歷次紀錄在已有筆試成績時不得只因作答時間不在場次起迄內就顯示 —。多次作答與多個場次須有歸屬，不得把最新成績套到每一次。單次檢定：必要項全過為已通過；任一必要項確定未通過為未通過；尚無結果且沒有確定未通過為檢定中；全無紀錄為 —。沒有筆試成績不等於筆試未通過；術科已確定未通過時，即使沒有筆試也是未通過。已取得資格不因後續未通過失效。歷史資料讀既有筆試與術科出缺勤：參為通過、缺為未通過、未勾選為無結果；無術科分數時顯示 —。
- **決策：** 只改講師學員搜尋的顯示與搜尋層判定。證書核發、場次考核、Dashboard 統計與 `evaluate_overall()` 維持原判定。筆試分數沿用既有 `check_written_result()`（成績簿優先，否則完成作答）。場次筆試先依作答完成時間歸屬：落在場次起迄內，或落在本場開始後、下一場開始前。只有一場時，才把該級目前筆試成績放到該場。多場且沒有可歸屬作答時，目前成績只放到最近一場，不複製到全部歷史場次。歷史術科讀既有出席「參／缺」，與登錄術科後自動寫入參／缺的機制一致。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。其後搜尋顯示規則以 2026122412 與 2026122801 為準。本機 QA：單場且已有成績簿分數時，歷次筆試顯示該分數；多場且沒有可歸屬作答時，目前筆試只出現在最近一場。已通過資格維持已通過。場次名冊仍用原本未判定。Dashboard 統計可重算。本機 QA 未安裝出席模組，歷史「參／缺」實機列為 NOT VERIFIED。
- **版本：** `0.31.0-AICC`（`2026122411`）。

### 2026-12-24 — 講師學員搜尋擴大為全站並重做結果介面**【已驗收】**

- **需求：** Owner 確認講師可搜尋全站學員，查看基本資料、各級檢定資格、筆試成績、術科結果與歷次紀錄。不開放 Email、電話等聯絡資訊，也不擴大編輯、改成績或名冊管理。結果以學員為單位，並區分「我的學員」。
- **決策：** 只改講師學員搜尋與唯讀明細。通過判定沿用既有 `evaluate_level_pass`、證書與場次考核結果；已取得資格不因後續未通過而改寫。Admin 仍走既有學生明細。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：講師可搜到其他講師的學員；結果一人一列；「我的學員」只依指定授課講師；未通過仍顯示最近筆試；重複應考保留歷次紀錄且已取得資格不因後續未通過改寫；學員開啟搜尋被拒；Admin 仍進既有學生明細。其後顯示規則以 2026122801 為準。桌面與手機、繁中與英文截圖見 `docs/aicc/instructor-lifecycle/student-search/`。
- **版本：** `0.31.0-AICC`（`2026122410`）。

### 2026-12-24 — 專注模式關閉時證書參數欄跑版**【已驗收】**

- **現象：** Owner 回報 AICC 專注模式關閉時，證書編輯畫面下方的參數欄被左側選單切掉，欄位標籤與輸入框錯位。
- **決策：** 參數欄限制在目前可見的工作區內，欄位標籤與輸入框維持同一格。不改欄位儲存與 PDF 座標。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：專注模式關閉且 Moodle 側板開啟時，參數欄完整落在工作區內；1280 寬時 X／Y／字體／大小／顏色／對齊都看得到。專注模式開啟時參數欄也完整可見。
- **版本：** `0.31.0-AICC`（`2026122408`）。

### 2026-12-24 — 講師資格上傳區預設收合，並修正關閉原因說明**【已驗收】**

- **現象：** Owner 回報講師資格頁的上傳區預設就展開。中級有效講師看到「目前開放高級資格認證，此等級不開放提交。」，無法判斷是否還要 Admin 另外開放。
- **決策：** 可提交的上傳區預設收合，點選後才展開。關閉原因改寫成講師自己的資格狀態，不暗示需要 Admin 另外開放。不改上傳矩陣、審核與資格判定。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：中級有效講師的高級認證上傳預設收合，點一下才出現影片檔與外部連結。初級／中級關閉原因改為「資格已取得且仍有效……不必另外申請開放。」中級過期講師的展延上傳同樣預設收合。繁中、英文、桌面與手機都已看過。
- **版本：** `0.31.0-AICC`（`2026122409`）。

### 2026-12-24 — 講師資格頁 UI/UX 重構**【已驗收】**

- **需求：** Owner 認為講師資格頁過於陽春。需重做資格總覽、自動展延、影片提交、進度與歷史紀錄，並提供改版前後桌面與手機截圖。繁中與英文都要驗證。不改業務規則、權限、資格判定與證書核發。
- **決策：** 只改講師資格頁的呈現與上傳互動。送出仍走既有影片或連結擇一、500 MB 上限與審核流程。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA 已看過尚未取得、初級有效／過期、中級有效／過期、高級有效／過期、待審核與未通過。手機表格改為不換行並可橫向捲動，狀態不再逐字直排。截圖在 `docs/aicc/instructor-lifecycle/qual-ui/`。
- **版本：** `0.31.0-AICC`（`2026122408`）。

### 2026-12-24 — 講師證書預覽位置與 PDF 不一致，編輯器改為 PDF 尺寸畫面**【已驗收】**

- **現象：** Owner 回報字級修正後，預覽與實際證書的位置仍對不準。並建議按下預覽後另開畫面，版面與 PDF 同尺寸；參數不要常駐右側，改為點選欄位後在中間下方顯示，完成後按儲存。
- **決策：** 預覽落點改與 PDF 的儲存格垂直置中同一套座標。模板頁保留背景與等級；預覽改開 PDF 尺寸編輯畫面。點選欄位後，參數出現在畫面下方中央，儲存後才寫入模板。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：預覽證書另開編輯畫面，證書畫布約 297×210 mm。發證日期預覽框與 PDF 文字框同為上緣 166.68 mm、左緣 41.00 mm。點選發證日期後，下方中央出現參數，畫面捲到該欄位不被面板擋住。方向鍵右移後 X 由 40 變 40.5。儲存後五個欄位座標維持原值。
- **版本：** `0.31.0-AICC`（`2026122407`）。

### 2026-12-24 — 講師證書預覽字級與實際 PDF 不一致**【已驗收】**

- **現象：** Owner 回報模板預覽上的文字比實際產生的講師證書大。
- **決策：** 預覽畫布依 A4 實際寬度縮放字級，與 PDF 的 pt 字級同一比例。不改已儲存的欄位大小。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：預覽畫布字級依 A4 寬度縮放；視窗改變後字級跟著畫布重算。同一中文預覽字串的文字寬度相對證書寬，畫布與 PDF 一致（姓名 0.121／0.122，發證日期 0.117／0.118）。
- **版本：** `0.31.0-AICC`（`2026122406`）。

### 2026-12-24 — 講師證書日期、方向鍵微調與 Admin 右側跑版**【已驗收】**

- **需求：** 證書上不要出現「發證日期」四字，只留年月日。選取欄位後可用鍵盤上下左右微調位置。AICC 專注模式關閉時，Admin 畫面最右邊會跑版。
- **決策：** 證書正面發證欄只輸出日期。編輯器在選取欄位且焦點不在其他輸入框時，方向鍵微調座標。專注模式關閉時，Admin 外殼與證書編輯器收在 Moodle 主欄寬度內，右側欄位不再被裁切。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：專注模式關閉、視窗 1280 且 Moodle 側板開啟時，證書預覽只顯示「2026年 12月 24日」；右側 Y／大小／對齊完整可見；選取發證日期後按右方向鍵，X 由 40 變 40.5。
- **版本：** `0.31.0-AICC`（`2026122405`）。

### 2026-12-24 — Dashboard 講師認證通過人數改計授權與展延**【已驗收】**

- **需求：** Owner 要求 Admin 手動授權、歷史既有講師資格、資格展延都算講師認證通過。
- **決策：** 通過人數改為同一等級不重複講師。來源包含講師認證班通過、高級影片審核通過、Admin 手動授權、歷史既有資格，以及資格展延後仍持有或曾經取得的該級資格。同一人同一等級只計一次，展延不另外加一人。期間篩選用該等級最早通過或授權時間；沒有時間的資料只留在「全部」。不改一般檢定統計。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA Dashboard：初級場次 4、中級場次 1、初級通過 8、中級通過 4、高級通過 3，與資格列一致。`qa_inst_a` 展延後通過人數不變。
- **版本：** `0.31.0-AICC`（`2026122404`）。

### 2026-12-24 — Dashboard 講師認證通過人數口径修正**【已驗收】**

- **現象：** Owner 回報 Dashboard 初／中／高級講師認證通過人數三組都有問題。
- **決策：** 通過人數改認講師認證成果，不再把既有講師等級授權列算進去。初／中級認列講師認證班筆試、術科、試教皆通過；高級認列高級影片審核通過。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。其後通過人數改認授權與展延，以 2026122404 為準。本機 QA：既有資格列仍是初級 8、中級 4、高級 3；修正後通過人數為初級 1、中級 1、高級 1。115023 兩筆初級認證班通過只計一次。Admin Dashboard HTML 已核對：初級場次 4、中級場次 1、初／中／高級通過皆為 1。
- **版本：** `0.31.0-AICC`（`2026122403`）。

### 2026-12-24 — 講師證書模板改為畫面預覽與拖曳欄位**【已驗收】**

- **需求：** Owner 要求講師證書模板比照 Customcert，可在畫面上預覽並拖曳資料欄位；可決定是否顯示欄位；字體選擇比照已調整的 Customcert（微軟正黑、Noto Sans TC，以及既有 TCPDF 字體清單）。
- **決策：** 只改 AICC 講師證書模板頁與引擎。欄位顯示開關寫入既有 `fieldsjson`，不新增資料表。預覽畫布使用背景圖與範例文字，拖曳後寫回 X／Y。隱藏欄位不出現在 PDF。不改 Customcert、Moodle Core、Theme、VM 或正式站。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。其後預覽字級、位置與參數欄以 2026122406～2026122408 為準。
- **版本：** `0.31.0-AICC`（`2026122402`）。

### 2026-12-24 — 講師等級授權搜尋跳出 username Notice**【已驗收】**

- **現象：** Admin 在「各講師等級授權」用電子郵件搜尋後，頁面最上方出現 `Notice: Undefined property: stdClass::$username in .../r02_admin_stats.php on line 238`。
- **決策：** 講師名單查詢補選 `username`；搜尋比對只讀已存在欄位。不改資格判定、搜尋範圍文案或統計口径。
- **範圍：** 僅 AICC `local_tm_certification`。驗收前不 commit／push。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。本機 QA：修正前 CLI 搜尋 `qa_inst_a@example.test` 發出 11 次 `username` Notice；修正後 0 次，且仍只列出該講師。瀏覽器搜尋 email／username 皆無 Notice。
- **版本：** `0.31.0-AICC`（`2026122401`）。

### 2026-12-23 — AICC 0.31.0-AICC 補強 R01～R07**【已驗收】**

- **授權：** Owner 已針對開發回報完成決策，要求在 `feature/aicc-instructor-lifecycle`、Build `2026122308` 上補強。只改 AICC。不改 Moodle Core、Theme、VM、正式站、母站正式版本。驗收前不 commit／push／merge／Tag。
- **R01：** 缺資格到期日不推算、不補填。Admin 講師清單顯示「！」與「尚未設定資格到期日」。補填走既有日期欄。補填前維持 Pending，不具備開課資格。
- **R02：** 一般檢定統計認列講師認證班場次、應考與檢定通過；不得因參加講師認證班排除原有歷史檢定成果。另增講師認證成果統計。
- **R03：** 中級講師認證班須曾取得初級講師資格，過期仍可參加。只通過初級學員檢定者不可參加。高級影片仍須有效中級講師資格。
- **R04：** 先盤點母子站 API。若需改母站外掛，只回報必要變更，不自行改母站。
- **R05～R07：** 本機上傳上限、完整功能測試、測試用證書背景。未跑項目不標 PASS。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。R04 停在 API 盤點，未改母站，四格比對維持 NOT VERIFIED。獨立審查後補上中級授予與高級影片審核的先修重查。手機證書表改為可橫向捲動。本機結果見 `docs/aicc/instructor-lifecycle/TEST_MATRIX.md`。
- **版本：** `0.31.0-AICC`（`2026122311`）。

### 2026-12-23 — AICC 講師認證、資格生命週期、講師證書引擎與介面改善**【已驗收】**

- **授權：** Owner 已確認 R01～R10。只開發 AICC。不操作 VM／正式站。驗收前不合併主線、不建正式 Tag。
- **基準決策：** `aicc/main` 仍為 `0.29.9-AICC`。本輪自 Owner 已驗收、尚未合併的 `0.30.0-AICC` 開分支 `feature/aicc-instructor-lifecycle`，避免回退場次建立者 ACL。
- **P0：** 盤點與規格見 `docs/aicc/instructor-lifecycle/`。
- **R02：** Google Sheets 同步取消，不刪既有 Sheets 資料。
- **狀態：** Owner 於 2026-12-28 一併驗收通過。P6 審查缺陷已修：試教後筆試通過可補授資格、講師不可改場次類型、Dashboard 歷史回填不計講師認證班、授課認列改認本場次應考、缺儲存到期日維持 pending、講師認證名冊套用同級先修。Favicon 套用後全站 503 已修（命名空間 `html_writer`）。講師認證名冊提示、批次說明與登入清單不再宣稱重設既有密碼。場次名稱預覽可顯示自動產生名稱。UI 審查後補修：搜尋列與證書欄位標籤、篩選列排版、講師資格管理把影片審核提前、高級檢定條件未符合時停用通過。本機 QA 結果見 `docs/aicc/instructor-lifecycle/TEST_MATRIX.md`。正式站／PHP 7.2.24 仍為 NOT VERIFIED。
- **版本：** `0.31.0-AICC`（`2026122308` 初版；補強後以 `2026122311` 為準）。
- **測試包：** `dist/aicc/local_tm_certification_AICC_v0.31.0_20261223.zip`（12,980,164 bytes，SHA-256 `F08D87033B84521E4621CEC59A468954571D70C7835C361DEC2E3E7C4160D96C`；反斜線條目 0）。

## 已驗收（場次建立者 ACL 0.30.0）

### 2026-12-22 — 場次建立者與授課講師同等管理權**【已驗收】**

- **Owner 結論（2026-12-22）：** 「這已經ok了, 測試ok」。
- **需求：** 講師建立場次時若把授課講師設成別人，建立者（`createdby`）仍須能匯入學員、名冊、key 成績等；「我的開課」也要列出這類場次。建立者與被 assign 者**雙方都能管**。
- **範圍：** 僅 AICC。統計卡／通過率仍只以 `instructorid`（授課講師）計，避免雙重計入。
- **作法：** `session_manager::instructor_can_manage_session`／`instructor_owns_session` 含 `instructorid` 或 `createdby`；列表 filter `instructor_or_createdby`；enrol／roster／scores／QR／證書／NID／刪除／Dashboard 操作鈕／建立後導向同步。
- **版本：** `0.30.0-AICC`（`2026121801`）。分支 `feature/aicc-session-creator-acl`。
- **測試包：** `dist/aicc/local_tm_certification_AICC_v0.30.0_20261218.zip`（4,141,512 bytes，SHA-256 `23E85D386200238CA52D755C61B4E28377FB6972E75775955C271EC579DA73A4`；反斜線條目 0）。
- **收版：** 0.30.0 當時未單獨合併。場次建立者 ACL 已納入 `0.31.0-AICC`。PR [#22](https://github.com/sukueichang/moodle_certification/pull/22) 合併後，`2daccf2` 已在 `aicc/main`。PR #21 因此由 GitHub 標為已合併。

## 已完成（本機 AICC 安裝包與 worktree 收斂）

### 2026-12-18 — 本機目錄區分與 bridge worktree 移除

- **目錄：** `aicc/aicc-main`（`aicc/main`）、`aicc/auth-main`（auth 線）、母站／文件線維持 `Moodle certification plugin`。
- **auth zip：** 移至 `aicc/auth-main/dist/auth/`。
- **bridge：** 已確認 `feature/instructor-bridge-aicc` ⊆ `aicc/main`、`feature/instructor-bridge-tm` ⊆ `site-a/main`；移除本機 `worktree-bridge-aicc`、`worktree-bridge-tm`。遠端 feature 分支／Tag 未刪。
- **未做：** 未改產品程式、未重包、未 commit、未操作 VM／正式站。

### 2026-12-17 — 歷史 AICC ZIP 與舊 worktree 收斂

- **ZIP：** 本機只留 `dist/aicc/local_tm_certification_AICC_v0.29.9_20261217.zip`（4,141,299 bytes，SHA-256 `CCB24856E85D6EDC2AF296CB0870D0DE9D9B45BE0C748A30D554A0AF048E3DF4`）。
- **worktree：** 已移除 `aicc-0240`、`aicc-0250`、`aicc-0260`、`aicc-r02`、`aicc-period-filter`。`aicc/main` 已快轉至 `70ccad4`／`0.29.9-AICC`。
- **當時保留（後已調整）：** 見上條 2026-12-18。
- **未做：** 未改產品程式、未重包、未 commit、未操作 VM／正式站。

## 已結案（AICC Admin Dashboard 0.29.5～0.29.9）

### 2026-12-17 — 0.29.9-AICC Admin Dashboard 系列**【已結案】**

- **Owner 結論（2026-12-17）：** 「這版ok了, 請收版」。正式授權收版結案 `0.29.9-AICC`。
- **正式版本：** `0.29.9-AICC`（`2026121708`）。
- **系列內容：**
  - `0.29.5`：R03～R10 初版。Owner 其後完成實機驗收，R03～R08 通過，R09、R10 失敗。
  - `0.29.6`：R05 統一講師資格有效期限。R06 結案，只做回歸。
  - `0.29.7`：Admin Dashboard 移除「資格正常」統計卡。Owner 實機確認 R03～R08、時間篩選、圖表展開／收合通過。
  - `0.29.8`：修正 Boost 專注模式抽屜占位，並讓儀表板與其他頁共用 Panel 寬度 token。
  - `0.29.9`：Owner 回報專注模式左側 Panel 還在，並確認講師檢定儀表板與合格考場 Panel 寬度已一致。本機 Classic 重現原生 `.columnleft` 仍占位後修正。
- **不得改寫為通過的項目：** 先前各版紀錄的 PHP 7.2.24、其他 viewport、zh_cn、完整權限矩陣，以及未由 Owner 本次確認擴大的項目，維持 NOT VERIFIED。本機 harness 結果不改寫成正式站 PASS。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.29.9_20261217.zip`，4,141,299 bytes，SHA-256 `CCB24856E85D6EDC2AF296CB0870D0DE9D9B45BE0C748A30D554A0AF048E3DF4`。結案不重包。ZIP 與工作區外掛 196/196 位元組一致。zip 內含 `\` 的路徑 0。
- **文件：** `docs/aicc/RELEASE_0.29.5.md`～`RELEASE_0.29.9.md`、`docs/aicc/UIUX_REVIEW_0.29.5.md`、`UIUX_REVIEW_0.29.8.md`、`UIUX_REVIEW_0.29.9.md`、`artifacts/aicc-admin-stats-0299/ADMIN-STATS-CLOSURE.md`。
- **收版：** PR [#19](https://github.com/sukueichang/moodle_certification/pull/19) 已合併至 `aicc/main`。合併 commit `5d979fbe2d91548e89bcbc901dc5621030c2aacf`。Annotated Tag `aicc-v0.29.9` 指向同一合併 commit。產品 commit `94673c732c5cd4eb9d6cbf145f5b58f84a112ef8`。只合併 `aicc/main`。來源分支未刪除。不合併 `master`、`site-a/main` 或 `auth/main`。不操作 VM、正式站、正式資料庫。

### 2026-12-17 — 0.29.8-AICC 修正 R09 專注模式與 R10 Panel 寬度**【已結案・併入 0.29.9】**

- **授權：** Owner 完成 `0.29.7-AICC` 實機驗收。R03～R08 及時間篩選、圖表展開／收合通過。R09、R10 失敗。本次只修 R09、R10。
- **後續：** Owner 回報講師檢定儀表板與合格考場 Panel 寬度已一致；專注模式左側 Panel 仍在。正式收版以 `0.29.9-AICC` 為準。

### 2026-12-17 — 0.29.7-AICC 移除資格正常統計卡**【已結案・併入 0.29.9】**

- **授權：** Owner 追加 Admin Dashboard 卡片精簡需求。Owner 實機確認 R03～R08、時間篩選、圖表展開／收合通過。正式收版以 `0.29.9-AICC` 為準。

### 2026-12-17 — 0.29.6-AICC R05 統一講師資格有效期限**【已結案・併入 0.29.9】**

- **授權：** Owner 已確認 R05 最終規格，並採納 R06 唯讀調查結果。正式收版以 `0.29.9-AICC` 為準。

### 2026-12-17 — 0.29.5-AICC R03～R10**【已結案・併入 0.29.9】**

- **授權：** Owner 已確認 R03～R06，並追加 R07～R10。當時 Live Moodle 紀錄維持原判定，不因系列結案改寫。正式收版以 `0.29.9-AICC` 為準。

## 已結案（AICC Dashboard 期間篩選 0.29.2～0.29.4）

### 2026-12-17 — 0.29.4-AICC 期間篩選系列**【已結案】**

- **Owner 結論（2026-12-17）：** 已完成 `0.29.4-AICC` 實機操作驗收，確認展開／收合功能及 UX 動畫流暢，正式授權收版結案。
- **正式版本：** `0.29.4-AICC`（`2026121703`）。
- **範圍：**
  - `0.29.2`：統一講師與 Admin Dashboard 時間篩選、統計卡片、明細及 Excel 匯出邏輯。
  - `0.29.3`：新增特定年度篩選，圖表標題統一為「檢定應考人次」。
  - `0.29.4`：圖表預設顯示前 5 筆，新增顯示更多／收合及 UX 微互動。
- **Owner 實際確認：** 展開／收合功能及 UX 動畫流暢。
- **本機測試通過：** 日期邊界、cohort、期間卡靜態檢查、fold markup／靜態檢查、本機瀏覽器 harness UI/UX 審查。結案前複跑仍為 FAIL=0／PASS。
- **不得改寫為通過的項目：** 0.29.2／0.29.3 當時紀錄的 Moodle 實機畫面 NOT VERIFIED，不因本次系列結案改寫成測試 PASS。0.29.4 本機 harness 未覆蓋的真實 iOS／Android、跨瀏覽器矩陣、連續 60fps 錄影維持 NOT VERIFIED。Owner 本次確認範圍限於展開／收合與 UX 動畫，不擴大成其他未列項目的實機 PASS。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.29.4_20261217.zip`，4,135,761 bytes，SHA-256 `E2263E61CCACC765492D7FDC3248D3F05100F5EBC01C87B0B0ACEE665E47C00F`。結案不重包。ZIP 與工作區外掛 194/194 位元組一致。
- **不做：** 不改統計公式、資料庫、Core／Theme；不操作 VM／正式站；不合併其他產品線；不刪除來源分支。
- **文件：** `docs/aicc/RELEASE_0.29.4.md`、`docs/aicc/UIUX_REVIEW_0.29.4.md`、`artifacts/aicc-period-filter-0294/PERIOD-FILTER-CLOSURE.md`。
- **收版：** PR [#17](https://github.com/sukueichang/moodle_certification/pull/17) 已合併至 `aicc/main`。合併 commit `3effdfccfe0731bfbb02e3d9fccb3b7c629b0223`。Annotated Tag `aicc-v0.29.4` 指向同一合併 commit。產品 commit `3b3a37acb08601f91143a064b48d5aca06e33470`。只合併 `aicc/main`。來源分支未刪除。

### 2026-12-17 — Dashboard 共用統計卡跟隨時間篩選（0.29.2-AICC）**【已結案・併入 0.29.4】**

- **範圍：** 講師全站與 Admin 共用四張卡、明細、Excel 改走既有期間統計。我的開課維持個人期間卡，搜尋後保留期間參數。
- **本機測試：** 日期邊界、cohort、靜態檢查 FAIL=0。
- **當時 Moodle 實機畫面：** NOT VERIFIED。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.29.2_20261217.zip`，SHA-256 `E311DB2FCD53A42E69BF2547AE7707D9C2294FE655A36D590F83ADCFE6425E2C`。正式收版以 0.29.4 ZIP 為準。

### 2026-12-17 — Dashboard 圖表標題與特定年度篩選（0.29.3-AICC）**【已結案・併入 0.29.4】**

- **R01：** 圖表標題改為「檢定應考人次」。
- **R02：** 共用時間篩選新增特定年度，年度選項依全站歷史動態產生。
- **本機測試：** 日期邊界、cohort、靜態檢查 FAIL=0。
- **當時 Moodle 實機畫面：** NOT VERIFIED。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.29.3_20261217.zip`，SHA-256 `96060E538186D5D43D105BA82BABE12142D02AFB7224E7E96428D689F1F564BE`。正式收版以 0.29.4 ZIP 為準。

## 已結案（AICC Dashboard R02）

### 2026-12-16 — AICC Dashboard R02／0.29.1-AICC**【已結案】**

- **Owner 最終實機複驗（2026-12-16）：** 九項複驗全部通過，確認目前版本功能及 UI 無問題。正式授權 Push、PR、合併 `aicc/main`、Tag 與 R02 結案。
- **正式版本：** `0.29.1-AICC`（`2026121612`）。已驗收產品 commit `d3057e3efdb711b4c52d5bc9bbdd9405725c36b5`。只合併 `aicc/main`。
- **安裝包：** `dist/aicc/local_tm_certification_AICC_v0.29.1_20261216.zip`，4,131,228 bytes，SHA-256 `94F37C9D6E45AFFF5B09B2592C0D0A3425FDC6F6E61F6BA314983805E3A563CC`。結案不重包。ZIP 與產品 commit 在換行正規化後 193/193 一致。
- **規格狀態：** R02-01～R02-13、R02-16～R02-18 Owner 驗收通過。R02-14 暫緩，維持現況，不阻擋結案。R02-15 調查結案，不修改。
- **保留：** 0.27.5 密碼同步與既有 AICC 功能完整保留。0.29.0／0.28.0 ZIP 未覆蓋。
- **未驗證：** 個別技術項維持原紀錄的 NOT VERIFIED，不因 Owner 九項複驗通過而改寫成測試 PASS。清單見 `artifacts/aicc-r02-0291/R02-CLOSURE.md`。
- **收版：** PR [#15](https://github.com/sukueichang/moodle_certification/pull/15) 已合併至 `aicc/main`。合併 commit 與 Tag `aicc-v0.29.1` 均指向 `d3f9ddafd1d99da74837f85ce3b9b5187a4efb60`。
- **文件：** `docs/aicc/RELEASE_0.29.1.md`、`artifacts/aicc-r02-0291/R02-CLOSURE.md`。
- **部署：** 結案不操作 VM、不重新部署、不改正式站資料、不改 Site A。

## 已結案（講師帳號整合）

### 2026-12-16 — AICC 講師帳號橋接 0.27.5-AICC（P8 結案）**【已結案】**

- **Owner 決策（2026-12-16）：** 核准結案，並維持橋接現有啟用狀態。未測項保留原始紀錄，標記為 Owner 風險接受，不改寫成測試 PASS。
- **正式版本：** `0.27.5-AICC`（`2026121606`）。已驗收產品 commit `ea2659436dfdf8e0471963e550db81e4082df728`。只合併 `aicc/main`。
- **安裝包：** `dist/release/aicc-0.27.5-AICC/local_tm_certification_AICC_0.27.5_2026121606.zip`。SHA-256 `9F21DE0EDF84E0F92704C511127AABAD5BADE6DBEC6A49FF2D14BFFC33EDE706`。結案不重包。
- **搭配：** `auth_tm_instructor` `0.1.2-AICC`，主線 `auth/main`。
- **文件：** 完整結案見 docs 分支 `docs/p1-instructor-integration/P8_CLOSURE.md`。發布紀錄：`docs/aicc/RELEASE_0.27.5.md`。


## 已結案（AICC 正式驗收通過）

### 2026-12-15 — AICC Dashboard／場次／刪除日誌系列（0.26.0-AICC → 0.26.9-AICC）**【已結案・Tag `aicc-v0.26.9`】**

- **正式版本**：`0.26.9-AICC`（`2026121502`）。僅合併至 `aicc/main`。Annotated Tag `aicc-v0.26.9` 指向已驗收產品程式 `95bba0f282dcf34bf11b3c0f73390cca1a3091e6`（結案僅補文件、未改動任何產品程式）。
- **安裝包**：`dist/aicc/local_tm_certification_0.26.9-AICC.zip`（`4,006,700` bytes，0 筆反斜線，SHA-256 `211E4A8C6FC673637EF735A7F7EB5ABACF230A992E8BE84C6C7F6CFEA3ED7478`）。結案不重包。
- **Owner 實機驗收（2026-12-15）**：本系列（含刪除日誌可讀性）測試通過，授權正式站。
- **系列重點**：
  - **0.26.0～0.26.5**：R01～R15（雙 Logo、Dashboard 篩選／統計、講師直接開課、科系必填、我的開課簡化、證書預覽、報名摘要／批次文案等）。
  - **0.26.6**：R16～R18（名單按鈕、間距、講師場次刪除＋CAPTCHA＋日誌）。
  - **0.26.7**：整場刪除對齊 roster A～D 生命週期。
  - **0.26.8**：方案 B 共用刪除閘門；Phase A／B；pending 稽核；live reassess。
  - **0.26.9**：前台依 `opid` 合併刪除日誌；結果／處理摘要自然語言；後端原始列保留。
- **隔離**：未改 Core／Theme；未合併 `master` 或 Site A。發布紀錄：`docs/aicc/RELEASE_0.26.9.md`。

### 2026-12-11 — AICC UX 微互動優化（0.25.0-AICC，方案 B 10 項）**【已結案・Tag `aicc-v0.25.0`】**

- **正式版本**：`0.25.0-AICC`（`2026121113`）。僅合併至 `aicc/main`。Annotated Tag `aicc-v0.25.0` 指向已驗收產品程式（`982718c` 之 `local_tm_certification/` 100% 一致，結案僅補文件、未改動任何產品程式）。
- **安裝包**：`dist/aicc/local_tm_certification_0.25.0-AICC.zip`（`3,969,861` bytes，173 筆檔案、0 筆反斜線，SHA-256 `E34DF291DCE56E7FB0EEE664D94B4CAA445DD2F4F68B71B58803ADC5DAB31696`）。結案不重包。
- **Owner Site B 實機驗收（2026-12-11）**：**10/10 PASS**（#1＋#14 按鈕按壓回饋、#2 分頁指示器滑動、#3 Dashboard 數字滾動、#6 卡片微光懸停、#7 圖示形變、#15 身分證 Modal 淡入、#16 Dropdown 淡入、#18 表格資料列背景過渡、#19 考場卡片選取過渡、#23 統計條進場動畫）。
- **已知限制保留紀錄**：
  1. `#aicc-nid-modal` 開啟時 `nid_roster.js` 初始焦點順序（`input.focus()` 早於 `removeAttribute('hidden')`）為 `0.24.4-AICC` 既有基線問題，本次依規格未修改。
  2. 本機自動化與獨立審查以 Chromium（MSEdge）為主；真實 iOS Safari、Android Chrome 及其他瀏覽器矩陣未完整覆蓋，不誤報為全瀏覽器通過。
  3. 效能未提供完整量化前後基準對照。
- **隔離**：未改 Core／Theme／MapLibre；未合併 `master` 或 Site A（`site-a-v0.12.12` @ `149a453`）。發布紀錄：`docs/aicc/RELEASE_0.25.0.md`。

### 2026-12-11 — AICC 考場地圖、講師 Dashboard、我的開課（0.24.0-AICC → 0.24.4-AICC）**【已結案・Tag `aicc-v0.24.4`】**

- **正式版本**：`0.24.4-AICC`（`2026121112`）。只合併 `aicc/main`。Annotated Tag `aicc-v0.24.4` 指向已驗收程式 `35b6df7fd96b41c1f2194f25ea18c2fe1253a0b3`。
- **安裝包**：`dist/aicc/local_tm_certification_AICC_v0.24.4_20261211.zip`（3,966,548 bytes，SHA-256 `F923C6B9FB8B7D25F8582787A697FD210637A1CA8B42F65180139F4D3DB33F08`）。與 `35b6df7` 的 `local_tm_certification` 154/154 檔一致，ZIP 內 0 筆反斜線。結案不重包。
- **Owner 正式驗收（2026-12-11）**：0.24.3 功能通過；郭軒宏（User 1585）場次與未軟刪申請與 Site A 一致，不改可見性、統計或隔離。0.24.4 場次申請表單跑版全部通過。
- **系列**：0.24.0 公開考場與我的開課；0.24.1 地圖拖曳與出席人次；0.24.2 已完成判定但未點名仍計人次；0.24.3 Google 地圖網址與統計卡間距；0.24.4 申請表單日期控制項橫排。0.24.4 升級沒有新欄位。
- **已知待追蹤**：正式環境地址定位失敗的網頁端根因尚未取得，不阻擋結案。全站歷史資料尚未全面比對，不執行補移轉。
- **隔離**：未改 Core／Theme；未合併 `master` 或 Site A（`site-a-v0.12.12` @ `149a453`）。發布紀錄：`docs/aicc/RELEASE_0.24.4.md`。

### 2026-12-10 — AICC 教材中心、滿版介面、登入語言（0.23.1-AICC → 0.23.4-AICC）**【已結案・Tag `aicc-v0.23.4`】**

- **正式版本**：`0.23.4-AICC`（`2026121007`），合併至 `aicc/main`，正式標籤 `aicc-v0.23.4`。
- **已驗收 Commit**：`3cfb97e`。ZIP `dist/aicc/local_tm_certification_AICC_v0.23.4_20261210.zip`（`3,695,947` bytes，SHA-256 `9ed09b4fa5bd468c71b063a787e00774fa3c2e2bdab0aa102f6c8188a12afa82`；與 `3cfb97e` 外掛 138 檔一致）。
- **Owner 第四輪實機（2026-12-10）**：30/30 PASS（變更密碼與語言 7/7、學員名單 5/5、身分證補登 13/13、既有功能抽查 5/5）。
- **系列演進**：0.23.1 教材中心／滿版／登入語言並拿掉 GET enrolment ACL；0.23.2 BUG-001～004、ENH-001／002；0.23.3 個人設定、首頁類別、講師庫簡化；0.23.4 BUG-007、UI-001、ENH-004／005。INV-001 僅調查。
- **延後**：Quiz 倒數 N/A；忘記密碼 SMTP／token 頁；身分證批次更新；學員自改聯絡欄位。
- **隔離**：未改 Core／Theme；未合併 Site A（`site-a-v0.12.12` @ `149a453`）。發布紀錄：`docs/aicc/RELEASE_0.23.4.md`。

### 2026-12-10 — AICC 資料遷移完整系列（0.22.0-AICC → 0.22.1-AICC → 0.22.2-AICC）**【已結案・Tag `aicc-v0.22.2`】**

- **正式版本**：`0.22.2-AICC`（`2026121002`），合併至 `aicc/main`，正式標籤 `aicc-v0.22.2`。
- **交付包**：`dist/aicc/local_tm_certification_AICC_v0.22.2.zip`（`3,652,403` bytes，SHA-256 `d13f4174e86403861c7417781007eea27f926239a5ec0aee24163c755f7c7113`）。
- **完整演進歷程**：
  - **`0.22.0-AICC`（`2026120920`，`feature/aicc-migration-import` @ `0054dd2`）**：建立 Site B 遷移匯入主架構（`archive_store`、`package_validator`、`context_matcher`、`preview_engine`、`importer`、`importer_quiz_gac`、`restorer`、`admin/migration_import.php`）、三張追蹤稽核表（`mig_imp`/`mig_map`/`mig_trk`）、Group 1–5 原子交易、加密封存與安全還原。
  - **`0.22.1-AICC`（`2026121001`，`feature/aicc-migration-0.22.1` @ `99ae30e`）**：新增 Grade Item 顯式授權略過（綁定來源站台＋Package ID，解決 `#1163` 四筆成績）、前後端衝突安全閘門、考生編號 5 類衝突細分、6 欄一致報表、Admin 已刪除帳號殘存資料安全清理（`local_tm_cert_orphan_log`、原生 `quiz_delete_attempt()` 清理 `userid 6614`/Attempt `11293` 釋放考生編號 `115475`）、帳號刪除生命週期預防（`pre_user_delete`＋`user_deleted`＋`remove_from_roster`）；於 AICC 正式站完成批次 #1 首次正式匯入。
  - **`0.22.2-AICC`（`2026121002`，`feature/aicc-migration-0.22.2` @ `8487195`）**：獨立遷移 `attendance_sessions`（Group 2b，支援 0 學員／0 點名／歷史 `#809` 與未來 `#808`、5 元組防誤合併、1x 頂層略過統計）、建立 `source_attsessid → target_attsessid` 映射並補回批次 #1 缺失之 `local_tm_cert_sessions.attendancesessid`（不覆蓋既有關聯、異常關聯衝突阻擋）、預覽／匯入共用 15 組 `canonical_hash`（修正 `enrols` 等全實體一致化）。
- **Owner 實機驗收結果（2026-12-10 PASS）**：`0.22.2-AICC` 安裝成功、原 ZIP（`mig_20261210_012407_d98642df`）批次 #2 補匯入成功、`#808`/`#809` 補建成功、3 筆檢定場次關聯補正成功、CLI 抽查 10/10 `LINKED OK`、預覽與實跑統計一致、前台 Attendance／點名／出席型術科分項正常、重複匯入防重通過、安全還原檢查通過（未實際還原）、批次 #1 與 #2 資料完整保留。
- **Site A 隔離紀錄**：Site A 匯出版本 `0.12.12`（`2026120920`）獨立保存於 `feature/site-a-migration-export` 分支（Commit `149a453`、獨立 annotated tag **`site-a-v0.12.12`**）與 `dist/aicc/local_tm_certification_SiteA_v0.12.12.zip`（SHA-256 `e26d24e1dd847e24c76bd59388757b3e2dd501cc0bfa57869b522a01a581c71a`，62/62 檔逐位元一致），與 `aicc/main` 及 `master` 完全隔離。

## 進行中

### 2026-12-11 — AICC 0.24.4 場次申請表單跑版（已併入上方結案）

- **範圍**：`我的開課 > 場次申請` 表單。不改申請可見性、統計公式、講師隔離、資料表或歷史資料。
- **根因**：Moodle 3.10 的日期群組把日、月、年、時、分各自包成 `.fitem`。`my_courses.css` 把 `.fitem` 設成 `width:100%`，五個控制項因而直排。`ops_pages.css` 又對所有 `fieldset` 加框，蓋過 Moodle 的 `border-0`。必填圖示使用 Bootstrap `ml-md-auto`，標籤欄被拉滿後圖示貼到右緣。`session_end` 被後面的「標示已結束」覆寫，結束時間標籤用錯字串。考場選單在等級已選時仍插入「請先選擇等級」。
- **修正**：日期片段改回橫向並允許手機換行；日期與按鈕群組不再加框；必填圖示貼著欄名；送出與取消同一列。結束時間恢復「結束／End」。等級已選時提示改為「請選擇考場」。場次列表的結束按鈕改用既有 `session_close`，按鈕文字不變。
- **本機驗收**：繁中與英文在 1920、1280、768、390 皆無溢出。桌面與平板日期控制項同一列，390px 換兩列。未選考場時顯示請選擇考場；等級改為中級後考場清單跟著變。取消回到我的場次。送出後申請出現在下方列表。Admin 建立場次與考場通過日也是橫向。獨立 UI 審查 PASS。

### 2026-12-11 — AICC 0.24.3 驗收四項（已併入 0.24.4 結案）

- **當時紀錄**：調查當下正式站曾是 `0.24.2-AICC`。其後 Owner 安裝並驗收 `0.24.3-AICC`（`cfd3546`／`2026121111`），再驗收 `0.24.4-AICC`。
- **BUG-03／04** 兩個畫面都只認 `instructorid`。正式分類等待 `tools/aicc_0243_instructor_diag.php` 的輸出。不改歷史列、不放寬講師隔離、不改 0.24.2 統計公式。
- **BUG-02** 統計卡改用較高優先權的內距與圖示；圖表面板補上內距。工作區移除重複的證書批次下載，側欄保留。
- **BUG-01** 完整 Google Maps 網址在本地解析經緯度；短網址只對 `maps.app.goo.gl` 做有限次 HTTPS 轉址。不寫地址、國家、縣市。表單上網址欄位在經緯度之前，地址定位仍保留。網頁端地址定位失敗證據未取得，不阻擋 0.24.3 交付。
- **歷史補移轉** 與 0.24.3 分開。SOP：`docs/aicc/AICC_HISTORY_MIGRATION_SOP.md`。正式匯入尚未授權。統計公式與講師隔離不改。
- **本機驗收** 有場次 Dashboard 英文 3／7／3／60.0%，繁中同數字。零場次仍顯示四張卡與空狀態，圖表不出現，工作區沒有批次下載。我的開課預設狀態為全部，進行中場次排在最前。含座標的 Google 地圖網址不改地址欄；只有畫面中心時會提示確認。

### 2026-12-11 — AICC 0.24.2 檢定人次口徑與文案

- **基準**：`feature/aicc-map-dashboard-copy` @ `61e775c`（`0.24.1-AICC`／`2026121021`）。
- **目標**：`0.24.2-AICC`（`2026121109`）。無新增資料表或欄位。
- **統計**：缺考優先排除。其餘人次為點名 `present`／`late`，或沒有點名但 `evaluate_overall` 已完成判定。每月與各等級使用同一口徑。歷史資料不另建例外。
- **文案**：Owner 核准的地圖四則；英文 `setting_roles_heading` 改為 `Logical identity and Moodle roles`。
- **本機結果**：矩陣場次為 7 人次、3 通過、分母 5、60.0%。2026-09 未結束場次不計。講師 3 的無點名歷史結果為 4／3／4／75%。缺考但評為通過者不計。

### 2026-12-10 — AICC 0.24.1 考場地圖維護、出席統計、地址查詢頻率**【進行中】**

- **基準**：`feature/aicc-map-dashboard-copy` @ `792107c`（`0.24.0-AICC`／`2026121008`）。同一分支，不另開分支。
- **目標**：`0.24.1-AICC`（`2026121021`）。無新增資料表或欄位。
- **BUG-0240-001**：既有 Admin 考場表單加入 MapLibre 預覽與可拖曳標記。拖曳與手動經緯度只改表單，儲存才寫入。
- **BUG-0240-002**：檢定人次改為點名 `present` 或 `late`。缺考與沒有點名列不計。通過仍用既有 `evaluate_overall` 口徑，不看證書。
- **BUG-0240-003**：Nominatim 以 Moodle application cache 與 lock 限制站台約每秒一次，並快取相同地址。公開地圖不呼叫定位。

### 2026-12-10 — AICC 0.24.0 考場地圖、講師 Dashboard、我的開課、UI 文案**【進行中】**

- **基準**：`aicc/main` @ `f04f7c9694c8197aad97b395779ddc5f6c8fdd65`（`0.23.4-AICC`／`2026121007`，tag `aicc-v0.23.4`）。遠端 main 與此 commit 相同，無額外不明變更。
- **分支**：`feature/aicc-map-dashboard-copy`（獨立 worktree，未含舊分支未提交檔）。
- **目標**：`0.24.0-AICC`。P1 文案盤點優先；P2–P4 於盤點交付後接續。未改 Core／Theme／Site A／master。
- **P1 文案盤點**：`docs/aicc/AICC_UI_Copy_Inventory.md`（184 筆、45 頁）。原文未改，待 Owner 修訂後才套用。
- **紀錄**：`docs/aicc/AICC_0240_PROGRESS.md`、`docs/aicc/AICC_0240_SPEC.md`。
- **P5 補充文案**：已套用審查檔 12 筆修改（en／zh_tw）。UI-039、UI-040、UI-045 未重套。zh_cn 不覆寫既有審查範圍；僅新增 Nominatim 署名鍵。
- **統計**：缺考（點名 `absent`）不再計入檢定人次，也不計入通過率分母。尚未評分的實際應試仍計入人次。未加欄位。見 `docs/aicc/AICC_0240_STATS.md`。
- **地圖**：MapLibre 只暫時清 `define.amd`。聚合數字指定 `Noto Sans Bold`，避免缺字型把聚合圖磚標成失敗。
- **地址定位**：`admin/venue_geocode.php` 載入 `filelib.php` 後才使用 Moodle `curl`。

### 2026-12-09 — AICC Design System 動畫一致性（0.21.5-AICC）**【進行中・未結案】**

- 實際 Dashboard 與 Admin 預覽共用 `.aicc-motion-play` + `aicc-enter-rise`（KPI／證書卡片）。
- 硬編碼 150–200ms 轉場改為 `--aicc-motion`；預設 280ms（保留已儲存設定）。
- 登入頁獨立 `login_motion_enabled`；Modal 淡入／卡片進場保留。
- `prefers-reduced-motion` → `--aicc-motion: 0ms` 並停用進場動畫。
- **版本：** `0.21.5-AICC`（`2026120915`）。不合併 aicc/main、不建正式 Tag。

### 2026-12-09 — AICC Phase 9 UI/UX 收斂＋正式命名 ZIP（0.21.4-AICC）**【進行中・未結案】**

- 登入頁「查詢我的帳號／忘記密碼」按鈕樣式統一（button／anchor）。
- Appearance 移除「開啟儀表板」；保留套用／重置／復原／dirty。
- 我的證書即時預覽：縮圖寬度、啟停、示範證書、切分頁自動學員預覽。
- 動畫即時預覽＋「重播動畫」；與 `--aicc-motion` 共用參數。
- 正式 ZIP：`local_tm_certification_AICC_v0.21.4.zip`；清理舊開發 ZIP，暫留 Login-Rollback。
- **版本：** `0.21.4-AICC`（`2026120914`）。不合併 aicc/main、不建正式 Tag、不宣告結案。

### 2026-12-09 — AICC Phase 9 忘記密碼獨立＋語系 Session 同步（0.21.3-AICC）**【進行中・未結案】**

- 「查詢我的帳號」仍受 U22；「忘記密碼」改連 Moodle `/login/forgot_password.php`，U22 關閉時仍顯示。
- 登入語系改以 Moodle `$SESSION->lang`；`complete_user_login` 後重套用（對齊 core 會 unset SESSION->lang 的行為）；不寫 user.lang。
- **版本：** `0.21.3-AICC`（`2026120913`）。Phase 9 未結案。

### 2026-12-09 — AICC Phase 9 預覽／語言／帳號查詢閘（0.21.2-AICC）**【進行中・未結案】**

- 根因：登入預覽容器 inline `display:none` 蓋過 CSS → 右側只剩說明文字。
- 修正預覽顯示（`!important`＋清 inline）；登入預設 `zh_tw`（session 保留手動 English）；U22 未啟用則不顯示查詢／忘記密碼入口。
- **版本：** `0.21.2-AICC`（`2026120912`）。覆寫 Login-RC。Phase 9 未結案。

### 2026-12-09 — AICC Phase 9 登入 UI／外觀修正（0.21.1-AICC）**【進行中・未結案】**

- Owner 初驗：接管成功；全螢幕／手機／Appearance／即時預覽未過。
- 獨立 HTML 全螢幕登入殼（無 Moodle chrome）；密碼顯示切換；語系僅「繁體中文／English」。
- Appearance 登入分頁：Logo／背景 File API、漸層、遮罩、登入框、頁尾；右側切換登入預覽＋桌面／平板／手機。
- 登入設定與 Dashboard 版面隔離；Admin 文案精簡。
- **版本：** `0.21.1-AICC`（`2026120911`）。覆寫 Login-RC；保留 UI-test-RC／Rollback。不宣告 Phase 9 結案。

### 2026-12-09 — AICC Phase 9 自訂登入頁（0.21.0-AICC）

- 分支 `feature/aicc-login-phase9`；還原點 tag `aicc-pre-phase9-0.20.0`。
- 外掛 `login.php` + `login_page_manager`（`alternateloginurl`，預設關）；沿用 `api/v1` 查詢／CAPTCHA／reset。
- Appearance「登入頁」啟停＋頁尾／連結；CLI `emergency_restore_login.php`。
- 交付 **Login-RC**／**Login-Rollback** 兩 ZIP（不覆蓋 UI-test-RC）。
- 規格矩陣／PoC／安全／SOP：`docs/aicc/PHASE9_LOGIN_*.md`。
- **版本：** `0.21.0-AICC`（`2026120910`）。不合併 aicc/main、不部正式站。

### 2026-12-09 — AICC Dashboard 首頁／完整版整併（0.20.0-AICC）

- Moodle 首頁注入完整儀表板（與原 index 同套 `render_dashboard_work`）；移除「完整儀表板」連結與內容區重複「我的證書」按鈕。
- Sidebar「檢定儀表板」→ 網站首頁；`index.php` 相容轉址（無迴圈）；Header 等級／考生編號只呈現一次。
- 證書縮圖納入統一儀表板；保留收合 onclick-only、角色權限與業務邏輯。
- **版本：** `0.20.0-AICC`（`2026120902`）；覆寫 RC ZIP。不合併／不正式發布。

### 2026-12-09 — AICC Phase 8 Hotfix：Ghostscript CLI 縮圖備援（0.19.1-AICC）

- Owner VM：CentOS 8／PHP 7.2／無 Imagick／GS 9.25 於 `/bin/gs`。
- 保留 Imagick；不可用時備援固定路徑 GS CLI（`-dSAFER`、timeout、暫存清理、15 MiB、失敗 TTL 快取）。
- 不以「9.25 存在」判定安全；診斷讀 RPM RELEASE 並提示 CESA/RHSA。
- CLI：`local/tm_certification/cli/diagnose_cert_thumbnails.php`（含 `--probe-pdf`／`--issueid`）。
- **版本：** `0.19.1-AICC`（`2026120901`）；覆寫 RC ZIP。不改 VM／不安裝套件。

### 2026-12-08 — AICC UI Phase 8「我的證書」儀表板展示（0.19.0-AICC）

- 學員／講師儀表板：已核發證書卡片（等級＋核發日）；點擊→`my_certificates.php`；零張不渲染。
- PDF 第一頁→JPEG 快取（File API `certificate_thumbnail`）；`pluginfile` 驗證所有權；不觸發核發；失敗不擋儀表板。
- Appearance：展示區開關（預設開）＋縮圖寬度＋即時預覽；VM 需 Imagick+GS 時先報 Owner。
- 盤點：`docs/aicc/PHASE8_CERT_GALLERY.md`。
- **版本：** `0.19.0-AICC`（`2026120820`）；覆寫 `local_tm_certification_AICC_UI-test-RC.zip`。不合併、不正式發布。

### 2026-12-08 — AICC RC Hotfix Sidebar toggle 重查（0.18.2-AICC）**【收合測試通過】**

- 0.18.1 實機不通過；瀏覽器 harness 重查後改 **PHP 內嵌 onclick-only**（避免雙綁抵銷＋外檔快取）。
- CSS `!important` 收合寬度；診斷：`AICC_DASH_SHELL.diagnose()`。
- **版本：** `0.18.2-AICC`（`2026120819`）；覆寫 `local_tm_certification_AICC_UI-test-RC.zip`。

### 2026-12-08 — AICC RC Hotfix Sidebar toggle（0.18.1-AICC）**【實機不通過→由 0.18.2 取代】**

- 當時改 document 委派；Owner 實機仍失敗，見 0.18.2。

### 2026-12-08 — AICC UI Phase 6＋7 Settings Center／全站 RC（0.18.0-AICC）

- P5 最終驗收已封存（`ACCEPTANCE_P5.md`）。
- P6：U24–U29 設定中心／AICC 設定頁；與 Moodle native `admin_settingpage` **共用同一 config**；Appearance 納入 shell＋導覽。
- P7：U01–U38 矩陣、全站 shell 覆蓋回歸、P4／P5 anti-regression、PENDING_SITE／HAT 清單。
- 工具：`aicc_p6_settings_center_regression.php`、`aicc_p7_full_site_regression.php`。
- **版本：** `0.18.0-AICC`（`2026120817`）；ZIP `…P6-P7-RC…`。不合併 aicc/main。

### 2026-12-08 — AICC P5 Hotfix U22 role_get_names（0.17.1-AICC）**【最終驗收含此版】**

- 修正 `account_query.php`：`role_fix_names(null, true)` → `role_get_names($context, ROLENAME_ORIGINAL)`。
- 根因自 0.13.2；非 P5 UI 引入。回歸：`tools/aicc_role_get_names_regression.php`。
- **版本：** `0.17.1-AICC`（`2026120816`）。

### 2026-12-08 — AICC UI Phase 5 Admin 管理工具（0.17.0-AICC）

- U10–U12、U21–U23：考場／講師授權／筆試術科／舊帳遷移／帳號查詢／身分證補登 接入 App Shell。
- Stepper／confirm panel／summary；維持隱私 ack／sesskey／權限；圖示字體防護延續。
- 靜態回歸 `tools/aicc_p5_ui_static_regression.php`＋icon font 回歸。
- **不開** Phase 6；**版本：** `0.17.0-AICC`（`2026120815`）。

### 2026-12-08 — AICC P4 Hotfix 圖示字體（0.16.1-AICC）**【最終驗收含此版】**

- 移除 `.aicc-shell * { font-family }`；DS 恢復 `.fa`／`.icon` 之 Font Awesome stack。
- 外觀切換文字字體不再污染 Moodle 原生圖示；見 BUG-20261208-AICC-02。
- **版本：** `0.16.1-AICC`（`2026120814`）；ZIP `…_UI-test-P4-Hotfix_…`。

### 2026-12-08 — AICC UI Phase 4 講師／營運介面（0.16.0→0.16.1-AICC）**【人工驗收通過】**

- U03、U07–U09、U13–U20 接入 App Shell；最終驗收含圖示 Hotfix。見 `ACCEPTANCE_P4.md`。
- **版本：** `0.16.1-AICC`（`2026120814`）。

### 2026-12-08 — AICC UI Phase 3 學員介面（0.15.0-AICC）**【人工驗收通過】**

- U04–U06 接入共用 App Shell／DS；見 `docs/aicc/ACCEPTANCE_P3.md`。
- **版本：** `0.15.0-AICC`（`2026120812`）；ZIP 保留。

### 2026-12-08 — AICC 外觀後台 UX（0.14.1-AICC）**【人工驗收通過】**

- 字體改下拉（僅站內部署字體）；字級／字重／圓角／Sidebar／轉場改 Slider＋數字雙向同步。
- 雙欄 40/60、Tab 分類、sticky 預覽、三角色切換、固定操作列＋未儲存提示。
- **僅** `admin/appearance.php` 與其 CSS／JS；不開 Phase 3。
- **版本：** `0.14.1-AICC`（`2026120811`）。

### 2026-12-08 — AICC UI Phase 1＋2（0.14.0→0.14.1-AICC）**【人工驗收通過】**

- **P1：** 共用 Design System（tokens／元件／站內 WOFF2）、統一 CSS 來源、Dashboard 雙入口接入。
- **P2：** Admin「外觀與設計系統」後台（即時預覽／套用／原廠／復原／sanitize）；單一 JSON 全角色共用。
- **驗收：** Owner 確認 `0.14.1-AICC`／`fddc782`；紀錄見 `docs/aicc/ACCEPTANCE_P1_P2.md`。
- **隔離：** 分支 `feature/aicc-dashboard-ui-preview`；ZIP 保留；不併 `aicc/main`。

### 2026-12-08 — AICC 全站 UI/UX 盤點（僅文件）

- Owner 接受 Dashboard V2 為設計基準；產出 `docs/aicc/UI_UX_INVENTORY.md`（20 外掛頁＋子介面／DS／分期／Grok 邊界）。
- **不改**其他頁 UI／業務邏輯；不併 `aicc/main`；基準 commit／V2 ZIP 留在 `feature/aicc-dashboard-ui-preview`。

### 2026-12-08 — AICC Dashboard UI Preview V2（0.13.8-AICC）

- **範圍：** 僅 Dashboard（Moodle 首頁嵌入＋完整 `index.php`）；配色／工業風／字體族沿用 V1。
- **V2：** 放大標題／KPI；Sidebar 圖示＋分組＋平滑收合；KPI／場次卡／按鈕／空狀態去 Moodle 感；強化 TM 藍綠；對比／留白／hover。
- **關聯：** 首頁嵌入 `lib.php` → `dashboard_helper::render_home_panel()`；完整頁 `index.php`；共用 `render_shell_nav()`／`styles_dashboard.css`。
- **隔離：** 分支 `feature/aicc-dashboard-ui-preview`；ZIP 標 V2；不併 `aicc/main`。
- **版本／狀態：** `0.13.8-AICC`（`2026120803`）；待 Owner 預覽。

### 2026-12-08 — AICC Dashboard UI Preview V1（0.13.5→0.13.7-AICC）

- V1 工業殼＋首頁嵌入同殼＋CSS 強制載入；歷史 commit 保留（`e9bf3a7`…`532e7a9`）。

## 規劃中（規格已鎖定）

### 2026-12-08 — API Contract Approved + 測站安裝就緒（僅文件）

- Grok 確認契約 v1.0.0／外掛 0.13.4-AICC；Theme 0.2.2 已切正式 Adapter。
- 契約標 **Approved（2026-12-08）**；現有 ZIP 與契約一致，**不重打包**。
- 測站外掛仍 0.12.11 → Owner 安裝 `dist/aicc/…0.13.4…zip` 後進行 C8／G7。

### 2026-12-08 — Owner 確認補充規格 #36（方案 A，僅文件）

- Email 查詢最多 50 筆；達標時前端提示可能未完整；不提高上限、不分頁。
- 正式補充原規格 #2；契約 §4.3／`GROK_CONTRACT_DELTA`／追蹤矩陣已更新；移除 DECISION_NEEDED。
- 契約仍 **PROPOSED**（待 Grok）；無程式／升版／ZIP。

### 2026-12-08 — AICC API 契約對齊 Grok Mock（僅文件）

- 以 Cursor `API_INTERFACE_CONTRACT.md`（v1.0.0／0.13.4-AICC）為準；新增 `GROK_CONTRACT_DELTA.md`。
- §4.3 初稿釐清 #2 與 LIMIT 50（後由 #36 方案 A 定案）。
- 契約仍 **PROPOSED**；無外掛升版、無重新打包。

### 2026-12-07 — AICC P1 RC2 契約交叉審查修正（0.13.4-AICC）

- **安全：** 查詢結果核發 session 綁定、短效、單次 `resetToken`；`password_reset` 不再信任 `usernameOrEmail`。
- **原生復原：** 改呼叫 Moodle 3.10 `core_login_process_password_reset`（含 auth／capability／`user_password_resets`／重複申請）。
- **門檻：** `acctquery_privacy_ack` ∧ 總開關；後台強制；status 回傳 sesskey／wwwroot／endpoints。
- **契約／安裝：** 完整 `API_INTERFACE_CONTRACT.md`（仍 PROPOSED）；`INSTALL_AND_ROLLBACK.md` 改為備份還原標準，釐清郵件隔離。
- **版本／狀態：** `0.13.4-AICC`（`2026120704`）；Tag 預期 `aicc-v0.13.4-rc1`。

### 2026-12-07 — AICC P1 帳號管理／身分證（0.13.3-AICC）

- **隔離：** `aicc/main` + `feature/aicc-p1-account-management`；ZIP 僅輸出 `dist/aicc/`；原始站 WIP 在 stash（autoenrol 0.12.11）未帶入。
- **C0–C4：** 身分證欄位／補登／公開查詢 API／CAPTCHA；公開個資**預設關閉**。
- **C5：** `docs/aicc/API_INTERFACE_CONTRACT.md`（PROPOSED；0.13.4 補強）。
- **SEC：** 不得以 CAPTCHA／頻率限制取代適法審查。
- **版本：** `0.13.3-AICC`（`2026120703`）已封 RC；後續見 0.13.4。

### 2026-09-01 — 術科輸入頁精簡＋分數 0～100（0.12.10）

- **UI：** 移除「請輸入術科分數…寫〔參〕／〔缺〕」說明區塊。
- **驗證：** 輸入欄 `min/max` 0～100；儲存前與 `save_component_score` 皆拒絕範圍外分數。
- **版本／狀態：** 0.12.10（2026090100）；待驗收

### 2026-09-01 — 移除出缺席狀態 id 覆寫 UI（0.12.9）

- **原因：** 〔參〕／〔缺〕已靠縮寫與描述自動辨識；站上幾乎不會改成外掛不認得的名稱，覆寫欄位徒增困惑。
- **作法：** 自「筆試術科設定」移除覆寫表單；`attendance_helper` 不再讀 `attendance_statusid_present`／`absent`（舊 config 可留庫中無害）。
- **版本／狀態：** 0.12.9（2026083119）；待驗收

### 2026-09-01 — 術科項目各自連出缺席（0.12.8）

- **問題：** 「等級→出缺席」一對一無法支援高級雙術科，且與評量項目重疊。
- **作法：** 每個手動術科在「筆試術科設定」自選出缺席活動（存於項目 `quizcmid`）；key in 分數後**立刻**寫該活動〔參〕／〔缺〕；核准開課為該等級所有不重複連結活動各建時段。
- **遷移：** 舊 `mapping_attendance_cmid_*` 填入尚未連結的術科；設定鍵保留作後備，獨立對照 UI 已移除。
- **版本／狀態：** 0.12.8（2026083118）；待驗收

### 2026-09-01 — 筆試術科設定併入營運＋出缺席對照（0.12.7）

- **選單：** 「評量規則」改名「筆試術科設定」，移到營運區；網站管理與左側捷徑皆由 `admin_menu` 單一登錄表同步。
- **等級→出缺席：** 功能**未被評量項目完全取代**——評量藍圖管通過規則，`mapping_attendance_cmid_*` 仍負責核准建時段與術科分數自動寫〔參〕／〔缺〕。獨立對照頁移除（舊 section 隱藏導向），對照 UI 併入「筆試術科設定」同一頁。
- **版本／狀態：** 0.12.7（2026083117）；待驗收（由 0.12.8 再修正為項目級連動）

### 2026-08-31 — 評量藍圖：可配置多術科／各門檻（0.12.0→0.12.1）

- **問題：** 舊架構每等級固定「可選 1 筆試 + 1 術科」；高級兩術科不同及格分無法設定，且規則一變就要改程式。
- **作法：** 新增 `local_tm_cert_assess_comp`（等級評量項目）＋ `local_tm_cert_assess_res`（名冊各項分數）。總通過＝所有「必過」項目皆過。
- **升級保全：** **不刪除** 既有 `written_*`／`practical_pass_*` 設定；升級時若該等級尚無項目，才從舊設定複製出 written／practical；既有 `practicalscore` 寫入 `practical` 項目結果。
- **管理（0.12.1→0.12.2）：** 側欄「評量規則」為單一入口；設定頁自動導向 `assess_components.php`（修正 external page 同名造成的 `sectionerror`）。
- **0.12.3：** （誤方向，已由 0.12.4 修正）曾改成只讀出缺席。
- **0.12.4：** 術科恢復「輸入 0～100 → 達自訂及格門檻則自動寫〔參〕，否則〔缺〕」；升級把誤轉的 attendance 術科改回 manual 並還原及格分。
- **0.12.5：** 拿掉「總通過必過」選項；啟用中的評量項目一律計入總通過。
- **0.12.6：** 左側捷徑移除「檢定儀表板」「我的證書」；「認證講師效期」併入「講師等級授權與效期」同一頁。
- **版本／狀態：** 0.12.6（2026083116）；待驗收

### 2026-08-31 — 舊帳「姓＝編號／名＝全名」分階段遷移工具（0.11.11→0.11.16）

- **現象：** 外掛上線前舊帳多為 `lastname`＝6 碼考生編號、`firstname`＝中文全名；核發新號只看 `candidates`／`username`，未計入舊姓氏編號 → 重號重疊。
- **決策：** 管理後台一頁工具（manage）；**不處理複姓**（首字＝姓）。分兩階段：
  1. **階段一：** 僅把姓氏中的編號寫入 `local_tm_cert_candidates`；**不改** `firstname`／`lastname`／`username`。由小到大；衝突略過並報告。
  2. **驗證：** 可遷移者皆已綁定後，才開放階段二。
  3. **階段二：** 再拆姓名（首字→姓、其餘→名）；已綁定即可，不必與姓氏欄同號。
- **0.11.12：** 衝突列可直接選決策並套用（下一空號／指定編號／歸還舊帳／保留現有／改綁姓氏編號）。
- **0.11.13：** 衝突**絕不自動核發**；拿掉下一空號選項與預設勾選。占用→指定編號或歸還（並手填占用者新號）；已有不同編號→保留／改綁姓氏號／手填新號。
- **0.11.15：** 階段一／二可複製／可改姓名清單加 **checkbox**（預設全選、可全選／全不選）；僅處理勾選列；未勾選本次略過，仍計入待複製（階段二仍須待複製＝0 才開放）。
- **0.11.16：** 遷移頁文案改白話精簡（標題／說明／衝突選項／狀態列）。
- **附帶：** `next_candidate_id` 占用集合一併計入「姓氏＝6 碼」舊帳，避免遷移前再核發撞號。
- **入口：** 網站管理 → 外掛 → TM 檢定管理 →「舊帳姓名／編號遷移」。
- **版本／狀態：** 0.11.16（2026083107）；待驗收

### 2026-08-28 — 管理端使用者編輯頁可改考生編號（0.11.5→0.11.8）
- **0.11.5：** `profilefield_tmcandidate`（需另部署）；若未安裝則頁上看不到欄位。
- **0.11.6+：** 改由 `local_tm_certification` 在 `editadvanced.php` 於機構／科系間注入「考生編號」；`user_updated` 寫入 `local_tm_cert_candidates`。
- **0.11.8：** 存檔前 AJAX 檢查重複／格式；有衝突則整份表單不送出。
- **行為：** 不連動帳號／密碼；不可清空既有編號；僅 `moodle/user:update`（admin 編輯頁）可見。
- **版本／狀態：** 0.11.8（2026082803）；**已驗收**

### 2026-08-27 — P9 現場點名＋場次簽到 QR（0.11.0）

- **名單內嵌：** 到課／遲到／未到（預設未點名）；講師可手動改；全部標到課。
- **學生自簽：** 本場簽到 QR（須 Moodle 登入）；開場前＝到課、開場～結束＝遲到、結束後關閉；已簽不覆寫。
- **講師：** `admin/rollcall_qr.php` 顯示／下載 QR／重新產生；與 `mod_attendance` 分離。
- **後續修正（0.11.1）：** 通過狀態語系鍵改用既有 `cert_pass_*`；名單頁拿掉兩則灰字提示。
- **後續修正（0.11.3）：** 自名單移除時，即便已 QR／現場點名仍釋出考生編號（僅筆試／術科痕跡才保留）；並清掉該列 rollcall。
- **後續修正（0.11.4）：** LDAP／外部登入既有帳加入名單時不再重設密碼、不再噴 debugging。
- **版本／狀態：** 0.11.4（2026073055）；**已驗收**（使用者：這部分沒問題了）

### 2026-08-27 — P10 全站批次：搜尋依等級分列挑選（0.10.4）

- **調整：** 全站搜尋結果同一學員若有初／中／高證書會**分列**；「加入」只加該等級。預計名單／摘要／zip 皆以「學員＋等級」為單位，不會自動帶入未選等級。
- **版本／狀態：** 0.10.4（2026073050）；**已驗收**（使用者：測試無誤）

### 2026-08-27 — P10 全站批次：講師可用＋一頁多等級（0.10.2）

- **權限：** 全站批次＝manage／approve／**instruct**（儀表板按鈕）。
- **UX：** 拿掉證書等級選單；摘要依初／中／高分欄；zip 打包該學員所有可領等級 PDF。
- **版本／狀態：** 0.10.2（2026073048）；**已驗收**（併入 0.10.4）

### 2026-08-27 — P10 全站批次下載改掛儀表板（0.10.1）

- **調整：** 全站搜尋批次下載改為管理／審核儀表板獨立按鈕（`cert_batch_site.php`）；場次名單僅保留「本場證書下載」。
- **權限：** `user_can_batch_download_certs()`＝manage／approve。
- **版本／狀態：** 0.10.1（2026073047）；**已驗收**（併入 0.10.4）

### 2026-08-27 — P10 名單通過狀態＋講師代理／批次下載（0.10.0）

- **實作：** 名單通過 pill＋單一下載；`admin/cert_batch.php`（本場通過／全站搜尋→預計名單累積→摘要→zip）；`admin/cert_download.php` 單人 PDF；`certificate_helper` 產 PDF／打包。
- **範圍：** 學員「我的證書」仍只靠 Moodle；外掛不加通過門禁。
- **版本／狀態：** 0.10.0（2026073046）；**已驗收**（併入 0.10.4）

### 2026-08-27 — P10 範圍縮小：名單通過狀態＋講師代理下載

- **決策：** 學員「我的證書」自助下載**繼續只靠 Moodle customcert**；外掛**不再**依通過判定二次門禁。
- **外掛本階段只做：** 名單顯示本場通過／未通過／未判定；對已通過學員提供講師／管理**代理下載**（與場次是否結束無關）。
- **代理下載 UX（2026-08-27 定案）：**
  1. 名單列**單一下載**（已通過才顯示）。
  2. **批次**：本場通過者一鍵帶入；或以 Email／考生編號／姓名**搜尋全站**後按「加入」進入**預計下載名單**（可換關鍵字繼續搜／繼續加，名單累積、人數更新；可個別移除或清空）。
  3. 下載前 **summary**：「有證書」＝ Moodle **已核發／可領**；無證書標示但不擋整批（只打包有的）。
  4. 批次產出 **一個 zip（內含多份 PDF）**。
  5. 文案不使用「外掛判定」字樣（名單／批次標題用「通過」「已通過」即可）。
- **UI 預覽：** [`docs/ui_preview.html`](ui_preview.html) → 功能區「學員名單」。
- **文件：** 已更新 `P8_P10_ADDENDUM.md` §3、§5、§6 與 PRD §0.3。
- **狀態：** 規格鎖定；**實作見上條 0.10.0**。

### 2026-08-19 — 課程入口依名冊漸進顯示（含非名冊學員）— **待開發**

- **目標：** 簡章全開；初／中／高僅在加入該等級場次名冊後顯示／可進；認證講師專區僅講師；**不在外掛名冊內但已有選課／需進課的歷史學員不得被擋**。
- **曾試作後撤回：** 自動隱藏對應課程＋關閉自助／訪客選課（0.9.5～0.9.7）已於 **0.9.8 整段移除**（設定 UI、harden API、升級套用皆拿掉）。原因：部分學員不在外掛系統內仍需進課。
- **再開發前提：** 必須同時處理「名冊外既有選課／可見性」策略（祖父條款或不隱藏、僅控導覽等），不可再對全對應課程一律 `visible=0`。
- **狀態：** **規格待補／尚未實作**。

### 2026-07-30 — P9～P10 追加規格

- **文件：** [`docs/P8_P10_ADDENDUM.md`](P8_P10_ADDENDUM.md)
- **P9 現場點名：** 名單入口；獨立點名表／統計；不與 `mod_attendance` 混淆。
- **P10 證書下載：** 學員自助；名單在**已判定通過**時顯示下載（與場次結束無關）；講師可代理下載。
- **狀態：** 規格鎖定，**尚未實作**。

## 進行中／已完成

### 2026-08-26 — DEV_WORKFLOW 對齊 moodle_register SOP

- **需求：** 本 repo 開發／打包規則與 [`moodle_register` DEV_WORKFLOW](https://github.com/sukueichang/moodle_register/blob/main/docs/DEV_WORKFLOW.md) 對齊。
- **實作：** 重寫 `docs/DEV_WORKFLOW.md`（開工清單、需求／Bug 表、ok→commit／push／PR、**§4 tar.exe 打包**、本機驗證、分期回報、自我檢查）；`BUGFIX_LOG` 補強制清單與打包條目。
- **狀態：** 文件已更新（無需升版）

### 2026-08-25 — 前置術科相容舊制出缺席〔參〕

- **需求：** 外掛上架前以初級出缺席勾〔參〕為術科通過的學員，上傳中級名單時不應再被擋。
- **實作：** `prerequisite_helper::evaluate_level_pass` 術科＝外掛 `practicalpass` **或** 等級對照出缺席任一時段〔參〕／Present；`attendance_helper::user_has_present_mark_for_level`。
- **版本／狀態：** 0.9.9（2026073041）；**待測**

### 2026-08-19 — 撤回自動隱藏對應課程功能

- **需求：** 拿掉自動隱藏／關自助選課；設定恢復為無此項；註記漸進顯示待開發（需相容名冊外學員）。
- **實作：** 移除 `admin_setting_auto_harden`／`admin_setting_mapped_course`、harden API 與選課路徑呼叫；升級 `unset_config(auto_harden_mapped_courses)`；**不**自動改回課程可見性（若站台已被藏，請管理員手動恢復）。
- **版本／狀態：** 0.9.8（2026073040）；**待測**

### 2026-08-17 — 修復升級時 harden 觸發「更新時無法執行」

- **現象：** upgrade 呼叫 `update_course` → 禁止的 `rebuild_course_cache`（正式站亦同）。
- **修復：** 升級中改 DB-only harden；`2026073039` 安全重套。
- **後續：** 隱藏功能已於 0.9.8 撤回。
- **版本／狀態：** 0.9.7（2026073039）；**已取代**

### 2026-08-17 — 開課申請軟刪除（審核後；申請人不可見）

- **需求：** 待審不可刪；已核准／已駁回可由 manage 軟刪；場次不受影響；admin 審核列表仍可見；申請人「我的申請」不再顯示。
- **實作：** `local_tm_cert_apps.timedeleted`；`application_manager::soft_delete`／`is_deleted`；列表預設排除已刪、審核頁 `include_deleted`；`admin/review.php` 刪除鈕。
- **版本／狀態：** 0.9.6（2026073038）；**待測**

### 2026-08-13 — 自動隱藏對應課程並關閉自助／訪客選課

- **需求：** 初／中／高／認證講師專區改隱藏與關自助選課改由外掛處理，無需手動逐課設定；簡章不碰。
- **實作：** `course_access_helper::harden_mapped_course`（`visible=0`、停用 `self`/`guest` enrol）；設定「自動隱藏…」預設開；儲存對應／開啟該開關／升級／選課同步時套用。
- **版本／狀態：** 0.9.5（2026073037）；**已撤回（見 0.9.8）**

### 2026-08-13 — 依名冊／講師身分開通課程入口（不溯及既往）

- **需求：** 簡章全開；初／中／高於加入該等級場次名冊後才開通；認證講師專區僅講師；站台課程改隱藏後由選課控制「我的課程」；歷史已選課不批次踢出。
- **實作：** `course_access_helper`（roster levels、移出名冊時僅在該等級無其他有效名冊且非講師才 unenrol、講師 sync 全等級＋專區）；設定新增講師專區 mapping；講師等級儲存／講師首頁觸發 sync；coursemap 說明隱藏課程與祖父條款。
- **站台配合：** 管理員將初／中／高／講師專區設為隱藏並關閉自助選課；簡章維持可見；於「等級對應課程」指定講師專區課程後，既有講師可進講師首頁或重存等級以開通。
- **版本／狀態：** 0.9.4（2026073036）；**待測**

### 2026-08-13 — 公版 CSV 表頭依語系（中文：姓／名／信箱／學校名）

- **需求：** 下載公版 CSV 欄位配合 UI 語系；zh＝姓,名,信箱,學校名；匯入自動對應中英表頭。
- **實作：** `batch_helper::template_csv` 用 `batch_csv_*` 字串；`map_headers` 接受語系標籤＋中英別名。
- **版本／狀態：** 0.9.3（2026073035）；**待測**

### 2026-08-13 — 既有帳移出名冊：釋出首次未用編號＋還原密碼

- **需求：**
  1. 既有帳（含講師當考生）首次入冊後、尚無筆試／術科使用痕跡即移出名單 → **釋出考生編號、不刪帳**；已有使用痕跡或不首次 → 保留編號。
  2. 加入名冊強制改為 `Tmai`+編號前備份密碼雜湊；離開最後一筆有效名冊時還原。
- **實作：** 表 `local_tm_cert_pwbackup`；`enrolment_manager` 備份／還原／釋號判斷；僅 `username`＝六碼編號之誤建學員帳才可刪帳；名單確認／成功訊息提示。
- **版本／狀態：** 0.9.2（2026073034）；**待測**

### 2026-08-13 — 三角色標題統一為產品名

- **需求：** 管理／講師／學員標題相同。
- **文案：** zh_tw＝AI協作型機械手臂能力檢定；en＝AI Cobot Competency Certification；zh_cn＝AI协作型机械手臂能力检定。
- **實作：** `dash_product_title`；新增 `lang/zh_cn`；首頁／完整儀表板共用。
- **版本／狀態：** 0.9.1（2026073033）；**待測**

### 2026-08-12 — 首頁注入區塊 v4（三角色標題＋資訊密度）

- **需求：** 不再統一「檢定管理中心」；首頁卡改為可快速瀏覽／操作，管理不顯示我的證書。
- **標題：** 管理＝檢定營運總覽；講師＝講師工作台；學員＝我的檢定。（0.9.1 起改為產品名）
- **實作：** `dashboard_helper::render_home_panel` 分角色 KPI／下一場／快捷鈕；完整頁標題同步；`styles.css`／`lib.php` 內嵌樣式；語系 EN／ZH。
- **版本／狀態：** 0.9.0（2026073032）；**待測**

### 2026-08-12 — 加入名冊時補上檢定學員角色（不移除既有角色）

- **需求：** 補發編號／既有帳加入場次時，也自動加上設定的檢定學員角色；不移除原角色。
- **實作：** `add_to_session` 在核准寫入時呼叫 `assign_configured_examinee_role`（已有則略過）。
- **版本／狀態：** 0.8.9（2026073031）；**待測**

### 2026-08-12 — 登入名單 CSV 使用真實 Moodle 帳號

- **現象：** 既有帳號（username ≠ 考生編號）下載登入名單時，「帳號」欄誤填考生編號，無法登入。
- **解法：** `roster_login_csv` 帳號欄改取 `user.username`；密碼仍為 `Tmai`+考生編號。
- **版本／狀態：** 0.8.8（2026073030）；**待測**

### 2026-08-12 — 學員儀表板：我的場次＋開始筆試

- **需求：** 學員登入可見被加入的場次；場次開始後顯示「開始筆試」跳至對照 Quiz；結束後不禁用。
- **實作：** `enrolment_manager::get_examinee_sessions`；`assessment_manager::written_quiz_url`／`examinee_written_button`；`index.php` examinee 視圖。
- **版本／狀態：** 0.8.7（2026073029）；**待測**

### 2026-08-12 — 單筆加入改為預覽確認；取消手動批次

- **需求：** 移除手動批次分頁；單筆加入改為與 CSV 相同的預覽→確認寫入流程。
- **實作：** `enrol.php` 僅保留單筆／批次上傳；單筆走 `preview_rows` + `commit_to_session`。
- **版本／狀態：** 0.8.6（2026073028）；**待測**

### 2026-08-12 — 新增學員：手動批次貼上

- **需求：** 場次「新增學員」除 CSV 外，可手動貼多行；流程比照批次（預覽／summary／確認寫入／密碼重設）。
- **實作：** `batch_helper::parse_manual_text`；`enrol.php` 新增「手動批次」分頁；與 CSV 共用 preview／commit。
- **版本／狀態：** 0.8.5（2026073027）；**已取消（由 0.8.6 取代）**

### 2026-08-12 — 加入名單時密碼重設並顯示明文

- **需求：** 單筆／批次加入（含既有帳／補考）一律重設為 `Tmai`+考生編號；成功訊息顯示明文密碼；批次預覽提示會重設密碼。
- **實作：** `enrol.php` 成功訊息不再限「新建」才顯示密碼；批次 commit 附加重設說明與首筆密碼範例；`apply_default_password` 對非 manual auth 記 debugging。
- **版本／狀態：** 0.8.4（2026073026）；**待測**

### 2026-08-12 — 申請開課純淨化（不帶學員）

- **需求：** 申請開課僅送場次資訊；移除 CSV／學員名單；審核與管理儀表板不再顯示學員人數；核准只建場次、不寫入名冊（舊草稿一併丟棄）。
- **實作：** 精簡 `apply.php`；`review.php`／`index.php` 拿掉學員欄；`application_manager::approve/reject` 刪除 `app_learners` 且不再 `commit_app_learners_to_session`。
- **版本／狀態：** 0.8.2（2026073024）；**待測**

### 2026-07-30 — P8 等級前置（中／高級）

- **需求：** 中／高級不新建帳；以 Email 查找；檢查前一等級筆試（若必要）＋術科；summary 顯示考生編號或不合格原因；初→中→高不可跳級；不限講師／考場。
- **實作：** `prerequisite_helper`；`batch_helper::preview_rows($rows, $level)`；單筆／批次／申請預覽同一套檢查；核准寫入時再檢一次。
- **版本／狀態：** 0.8.0（2026073022）；**待測**

### 2026-07-29 — P1 骨架與權限／Dashboard 殼

- **需求：** 建立 `local_tm_certification`；權限不寫死；Dashboard 可開關；三角色視圖殼；我的證書頁殼。
- **決策：** 身分判定＝capability **或** 設定頁指派的 Moodle role id；Site admin 對 manage／approve 視為具備。
- **版本／狀態：** 0.1.0（2026072900）；後由 0.1.1 接續。

### 2026-07-29 — P1.1 首頁儀表板未顯示修正

- **現象：** Dashboard 顯示開關皆開啟，但網站首頁看不到儀表板。
- **根因：** 0.1.0 僅有獨立頁 `/local/tm_certification/index.php`，尚未像 `local_tm_course` 注入 frontpage／My home。
- **解法：** 新增 `before_standard_top_of_body_html` 注入首頁區塊；加強導覽；設定頁說明出現位置。
- **版本／狀態：** 0.1.1（2026072901）；**已驗收**（使用者：測試可以了）
- **GitHub：** https://github.com/sukueichang/moodle_certification （private，`master`）

### 2026-07-29 — P2 場次與帳號／enrol

- **需求：** 管理端建立／編輯場次；Email 建帳或連結既有帳號並加入場次；可選同步 Moodle 課程 manual enrol。
- **決策：** 表 `local_tm_cert_sessions`、`local_tm_cert_enrols`；借 v2 provision／enrol 路徑 Copy-adapt。
- **版本／狀態：** 0.2.0（2026072902）；**進行中（待測）**
- **分支：** `feature/p2-sessions-enrol`

### 2026-07-29 — P2.1 建立場次 fullname debugging

- **現象：** 開啟建立場次頁大量 `You need to update your sql to include additional name fields`。
- **根因：** 講師下拉查詢只選 `firstname,lastname`，`fullname()` 需要完整 name fields。
- **解法：** 改用 `\core_user\fields::for_name()->get_required_fields()` 組 SELECT。
- **版本／狀態：** 0.2.1（2026072903）；**進行中（待測）**

### 2026-07-29 — P2.2 場次規則重構（等級化考場／講師／課程對照）

- **需求：**
  1) 場次名稱固定 `[等級]檢定課程`；2) 考場獨立維護且依等級授權；  
  3) Moodle 課程改為後台等級對照；4) 授課講師依等級授權過濾。
- **決策：**
  - 新增考場主檔與講師等級授權資料表。  
  - 場次建立頁移除手打名稱與課程選擇，改為系統自動決定。  
  - 以等級驅動下拉清單（考場／講師）。
- **版本／狀態：** 0.2.2（2026072904）；**進行中（待測）**
- **注意：** 升級過程曾遇 XMLDB `CHAR NOT NULL DEFAULT ''` 警告，已修復於 `db/upgrade.php`（見 `docs/BUGFIX_LOG.md`）。



