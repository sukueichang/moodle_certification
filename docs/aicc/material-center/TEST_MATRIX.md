# 測試矩陣

結果定義：PASS 只用於已執行的檢查。沒有 Moodle 的項目是 NOT TESTED，不是 PASS。

| ID | 規格 | 預期 | 結果 |
|---|---|---|---|
| POL-* | #2 #3 #16 | 純授權規則 | 見 evidence/policy_test.json |
| LANG-* | #10 | 無選擇為繁中；未按按鈕的 lang 參數不算選擇 | 同上 |
| LINT | 相容性 | 變更過的 PHP 可被 PHP 剖析 | 見 EVIDENCE |
| GRD-* | #6 | pluginfile／tokenpluginfile 列為原生檔案；quiz／attendance 不列為教材攔截 | 見 evidence/policy_test.json |
| BUG001 | Dashboard 注入 | Moodle 3.10 `html_writer::script` 第二參數必須是 URL 字串；禁止 `['src'=>…]` 陣列（學員／講師／Admin 首頁皆會走到此路徑） | 見 evidence/htmlspecialchars_array_test.json |
| BUG002 | 課程首頁導向 | `/course/view.php` 16 字元比對；after_require_login 導 mapped 課；Quiz 不轉 | 見 evidence/0232_regression.json |
| BUG003 | 使用者選單 | 共用 shell 連原生 profile／edit／password／language／logout+sesskey（0.23.2）；0.23.3 改連 AICC `account.php` | 見 0232／0233 |
| BUG003-23.3 | 個人設定 | 不授予 editownprofile；個資唯讀；頭像／密碼／語言只改自己 | 見 evidence/0233_regression.json |
| BUG004 | 手機抽屜 | 禁止 row wrap 導覽；抽屜＋關閉＋遮罩 | 同上 |
| BUG005 | 首頁課程類別 | 學員／講師 frontpage 隱藏原生清單；Admin 不套用 | 見 0233 |
| BUG006 | 講師卡片 | 章節卡 overflow visible、flex 不收縮 | 見 0233 |
| ENH001 | 講師章節 | `sections_for_course`＋`get_section_name`；0.23.3 僅標題＋教材 | 見 0233 |
| ENH002 | 忘記密碼 | 申請頁呼叫 core reset；不寫 forgottenpasswordurl | 同上 |
| SEC-* | 授權 | 無 GET enrolment 寫入；無核准名冊不授權；撤銷講師失講師庫 | 靜態 0232 PASS。無名冊／撤銷講師／enrolment SQL **實機 NOT TESTED** |
| BUG007 | 變更密碼語系 | 外掛 label；無 newpasswordagain | Owner 0.23.4 7/7 |
| UI001 | Header 語言 | AICC Header 無切換；登入／個人設定仍可 | Owner 0.23.4 |
| ENH004 | 所屬單位 | institution 唯讀，空白 — | Owner 0.23.4 名單 5/5 |
| ENH005 | 身分證 Modal | 預覽不寫入；名單不暴露字號 | Owner 0.23.4 13/13 |
| LIVE-0234 | 第四輪整包 | 30 項 | Owner **30/30 PASS** |
| MC-LIVE-01 | #1 #5 | 等級課程的 PDF、Office、ZIP、圖片、影片、Folder、URL 出現在單一清單 | NOT TESTED |
| MC-LIVE-02 | #2 | 未報名、待審、取消看不到檔案；成功、通過、未通過、歷史核准看得到 | NOT TESTED |
| MC-LIVE-03 | #3 #16 | 講師含過期資格可看全部；撤銷身分後只留學員授權；停用帳號不行 | NOT TESTED |
| MC-LIVE-04 | #4 #13 | 未設定不顯示；刪除課程有提示；學員打不開講師庫；與等級課程不可存成同一個 | NOT TESTED |
| MC-LIVE-05 | #6 | 改 course id／cmid、未登入、隱藏、Folder 檔、舊 pluginfile 不能越權 | NOT TESTED |
| MC-LIVE-06 | #6 #8 | 課程首頁導回且不循環；桌面、平板、手機滿版；Admin 仍是原框架 | NOT TESTED |
| MC-LIVE-07 | #7 | Quiz 作答計時交卷、Attendance 點名儲存仍可用 | NOT TESTED |
| MC-LIVE-08 | #10 #11 | 首次繁中、記住英文、登入後蓋過帳號舊語言、之後仍可切換 | NOT TESTED |
| MC-LIVE-09 | 升級 | 從 0.22.2-AICC 升級，歷史報名與場次關聯還在 | NOT TESTED |
