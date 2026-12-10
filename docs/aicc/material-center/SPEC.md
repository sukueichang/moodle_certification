# 教材中心／滿版／語言 — 規格對照（0.23.0-AICC）

基準：`0.22.2-AICC`（`2026121002`，`3edbe7f`）。本文件只記實作對應，不重抄 Owner 規格全文。

| 編號 | 實作 |
|---|---|
| #1 #5 #15 | 學員／講師**分級教材**仍是單一清單（resource／folder／url） |
| #14（修訂 0.23.3） | **講師專屬資源**只呈現 Moodle 原生章節**標題**與該章節支援教材（resource／folder／url／影片／外部連結）。不呈現 Section Summary、Label、公告正文、教材 Description、備註、最後修訂日期。空白或無可支援教材的章節不顯示。名稱不硬編。分級教材仍是單一清單 |
| #2 #2-1 | 看得到全部等級；只有 `local_tm_cert_enrols.status = 1` 給檔案。通過與否不影響 |
| #3 #16 | 講師身分（角色）可讀全部等級與講師庫；資格到期不檢查、不撤權 |
| #4 #13 | 既有設定 `mapping_course_instructor`，下拉選擇，禁止與等級課程重疊 |
| #6 #8 #9 | 學員／講師導離 mapped 課程首頁並套滿版；Admin／網站管理員不套用 |
| #7 | Quiz、Attendance 網址不導向，只加返回列與外層樣式。倒數計時驗收 N/A；原生計時仍保留 |
| #10 #11 | 登入無有效選擇時為 zh_tw；`langset=1` 才記住；登入後只改這位使用者的 `user.lang` |
| 使用者選單 | 滿版右上角：個人資料、頭像、變更密碼、語言、sesskey 登出。前四項進 AICC `account.php` 分頁；登出仍原生 `/login/logout.php?sesskey=`。不授予 `editownprofile` |
| 忘記密碼 | `/local/tm_certification/forgot_password.php` 申請頁；token／設新密碼仍 `/login/forgot_password.php`。禁止設定 `forgottenpasswordurl` |
| #12 | 純規則測試可在本機跑；Moodle 實機列為 NOT TESTED |
| #17 | 不改 Theme 原始碼。樣式在外掛 CSS。預設不需貼進 Theme |

不新增資料表。永久授權使用既有報名列；場次結案只改場次狀態，不改報名 status。
