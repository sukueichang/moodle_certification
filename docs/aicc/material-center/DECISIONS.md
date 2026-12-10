# 決策

1. **不新增授權表。** 學員授權 = `local_tm_cert_enrols.status = 1`（`ENROL_APPROVED`），經 `local_tm_cert_sessions.certlevel` 對到等級。`practicalpass` 與場次 open/ended 不參與。待審（0）與取消（2）不授權。取消其中一筆時，同一等級仍有 status 1 就保留。
2. **歷史資料。** 遷移把來源 `enrols.status` 原樣寫入，缺值時匯入器預設 1。因此已匯入的有效名冊就是永久授權，不改歷史列。
3. **講師。** 用 `permissions_manager::user_has_identity(instruct)`，不讀資格到期。撤銷角色後失去額外授權；若仍有學員 status 1，該等級保留。帳號 `deleted`、`suspended` 或 `auth=nologin` 全部拒絕。
4. **講師課程。** 沿用 `mapping_course_instructor`，不硬編 ID。與等級課程相同時拒絕儲存。未設定、課程消失、課程隱藏或重疊時，前台不顯示入口。
5. **檔案。** 清單與下載走外掛閘道，不把 pluginfile 網址印到頁面。原生 `pluginfile.php`／`tokenpluginfile.php`／resource／folder／url 在 `after_require_login` 依 AICC 授權拒絕，**不**以 GET 取消 Moodle enrolment 當作 ACL。既有 manual／self／cohort 選課維持原樣；Quiz 與 Attendance 不攔截。管理員與網站管理員仍走原生課程管理。
6. **不改 Core／Theme。** 導向用 `before_http_headers`。滿版 CSS 只在學員／講師 body class。Quiz、Attendance、AJAX、Web Service、登入、pluginfile 不導向。
7. **語言。** 根因是登入頁把「setup 已經寫進 session 的網站語言或瀏覽器語言」當成使用者選擇。現在只有語言按鈕（`langset=1`）或 cookie `aicc_lang_choice` 算選擇，否則 zh_tw。登入成功只更新這一位的 `user.lang`，不批次改其他帳號。
8. **雙重身分。** 既有儀表板優先序是管理／審核 > 講師 > 學員。同時具備審核身分的講師維持 Admin 框架，不套滿版。
9. **#14 修訂（0.23.3）。** 分級教材維持單一清單。講師專屬資源只跟 Moodle 原生章節**標題＋支援教材**走；不顯示摘要／Label／說明／修訂日。不另做分類後台。
12. **個人設定。** 不授予 `moodle/user:editownprofile`。姓名、身分證、考生編號、角色、講師資格唯讀。頭像／密碼／語言由外掛頁接管，且只作用於目前登入者。
13. **首頁課程類別。** 學員／講師的 frontpage／myhome 隱藏 `#region-main` 中 Dashboard 以外的兄弟內容。Admin 沒有 `aicc-plugin-page`，維持原生首頁。
10. **忘記密碼。** 只接管申請頁。禁止設定 `forgottenpasswordurl`，否則 Moodle 3.10 會丢掉信件 token。設新密碼維持原生頁。
11. **課程導向。** 在 `after_require_login` 處理 mapped `course/view.php`，路徑比對用 suffix 實際長度。不恢復 GET enrolment ACL。
14. **Header 語言。** 學員／講師 AICC Header 不放語言切換（UI-001）。登入頁、個人設定、Admin 原生語言維持。
15. **場次名單。** 所屬單位讀 `user.institution`。身分證補登走 Modal；名單不輸出既有字號；空白不清除。
