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
| BUG003 | 使用者選單 | 共用 shell 連原生 profile／edit／password／language／logout+sesskey | 同上 |
| BUG004 | 手機抽屜 | 禁止 row wrap 導覽；抽屜＋關閉＋遮罩 | 同上 |
| ENH001 | 講師章節 | `sections_for_course`＋`get_section_name`／`format_text`；無硬編章節名 | 同上 |
| ENH002 | 忘記密碼 | 申請頁呼叫 core reset；不寫 forgottenpasswordurl | 同上 |
| SEC-* | 授權 | 無 GET enrolment 寫入；無核准名冊不授權；撤銷講師失講師庫 | 同上 |
| MC-LIVE-01 | #1 #5 | 等級課程的 PDF、Office、ZIP、圖片、影片、Folder、URL 出現在單一清單 | NOT TESTED |
| MC-LIVE-02 | #2 | 未報名、待審、取消看不到檔案；成功、通過、未通過、歷史核准看得到 | NOT TESTED |
| MC-LIVE-03 | #3 #16 | 講師含過期資格可看全部；撤銷身分後只留學員授權；停用帳號不行 | NOT TESTED |
| MC-LIVE-04 | #4 #13 | 未設定不顯示；刪除課程有提示；學員打不開講師庫；與等級課程不可存成同一個 | NOT TESTED |
| MC-LIVE-05 | #6 | 改 course id／cmid、未登入、隱藏、Folder 檔、舊 pluginfile 不能越權 | NOT TESTED |
| MC-LIVE-06 | #6 #8 | 課程首頁導回且不循環；桌面、平板、手機滿版；Admin 仍是原框架 | NOT TESTED |
| MC-LIVE-07 | #7 | Quiz 作答計時交卷、Attendance 點名儲存仍可用 | NOT TESTED |
| MC-LIVE-08 | #10 #11 | 首次繁中、記住英文、登入後蓋過帳號舊語言、之後仍可切換 | NOT TESTED |
| MC-LIVE-09 | 升級 | 從 0.22.2-AICC 升級，歷史報名與場次關聯還在 | NOT TESTED |
