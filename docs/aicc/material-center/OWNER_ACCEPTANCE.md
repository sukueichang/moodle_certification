# Owner 實機驗收

升級外掛 ZIP 後，到「網站管理 → 通知」完成升級。本版沒有資料表變更。升級前先備份資料庫。失敗時把外掛 ZIP 換回 `0.23.3-AICC` 或 `0.22.2-AICC` 再升級回去；報名與場次資料沒有被這版刪除。

## 0.23.4 第四輪（Owner 實機 2026-12-10：**30/30 PASS**）

Owner 結果：變更密碼與語言 7/7、學員名單 5/5、身分證補登 13/13、既有功能抽查 5/5。0 FAIL。功能不再改。正式紀錄見 `docs/aicc/RELEASE_0.23.4.md`。

先**清除所有快取**（Theme、Moodle、瀏覽器）。PHP debug 維持顯示 Warning。前三輪已通過項目不要重做完整流程，抽查不退化即可。

### BUG-007 變更密碼語系
1. 學員與講師開個人設定 → 變更密碼。不得出現 `Invalid get_string() identifier: 'newpasswordagain'` 或任何語系 stack。
2. 繁中標籤：目前密碼、新密碼、確認新密碼。英文：Current password、New password、Confirm new password。
3. 填錯目前密碼仍失敗；不符合密碼政策仍失敗；成功後可用新密碼登入。不得略過禁止變更密碼的帳號類型。

### UI-001 Header 語言切換
1. 學員／講師：Dashboard、教材中心、講師庫、場次名單、個人設定 Header **左上角**不得再有「繁體中文 English」。
2. 登入頁語言切換仍可用。右上角使用者選單「語言」仍進個人設定。個人設定語言仍可改自己的語系。
3. 未主動選擇時預設繁中；已選過的語言仍記住。Admin 維持 Moodle 原生語言設定。
4. 移除後 Header 不得留下異常空白，手機選單鈕仍在。

### ENH-004 所屬單位
講師開檢定場次學員名單：身分證狀態與電子郵件之間有「所屬單位」（英文 Institution）。值來自 Moodle `user.institution`。空白顯示「—」。唯讀。點名、成績、證書操作不變。本輪不驗匯出欄位是否新增。

### ENH-005 身分證補登 Modal
1. 名單每一列不得再有身分證輸入框與列上儲存鈕。不得顯示完整或遮罩身分證。
2. 只顯示已登錄／未登錄。有權限時出現「補登」。
3. 點補登：Modal 顯示該列姓名與考生編號，輸入框空白（不預填）。
4. 格式錯誤、重複身分證、空白送出：預覽失敗，資料庫不變。
5. 預覽顯示本次輸入與學員，提供返回修改／取消。此時資料庫仍不變。
6. 確認儲存後 Modal 關閉，該列變已登錄，不必整頁重載。名單仍不顯示字號。
7. 把請求裡的 userid 改成非本場次學員：預期拒絕。
8. 已有身分證且講師依既有權限可更新時，預覽會明確提示將更新；空白不得被當成清除。
9. 手機版可開關 Modal，名單欄位可讀。

### INV-001 學員上傳與身分證（僅調查，未新做批次更新）

| 情境 | 是否支援 | 現行行為 | 程式依據 | 風險 |
|------|----------|----------|----------|------|
| 新增學員帶入身分證 | 是 | 單筆表單與 CSV 有選填 `nationalid`；預覽後確認才寫入 | `admin/enrol.php`、`batch_helper::apply_optional_nationalid()` | 格式錯或與他人重複則該筆身分證失敗，報名仍可能成功 |
| 已存在學員沒有身分證，上傳補登 | 有條件 | 以 **Email** 對到既有帳號後，若該帳號身分證為空則寫入。已在本場次名單時再上傳同一 Email 仍會走 `add_to_session`（不重複列）再補登 | `enrolment_manager::provision_or_link_user()`、`add_to_session()`、`apply_optional_nationalid()` | Email 打錯會建成另一個帳號 |
| 已存在學員已有身分證，上傳更新 | 否（自動覆蓋） | 既有值不同 → `conflict`，不覆蓋。相同則略過 | `apply_optional_nationalid()`；Admin `national_id_backfill` 同樣不覆蓋 | 講師場次名單 Modal 若 `can_edit` 仍可依既有權限更新，這不是上傳 |
| 如何識別既有學員 | Email | 報名／CSV 只比 Email。考生編號是對到帳號後核發或沿用，**不是**匯入比對鍵。Admin 補登另以 Email 再退回完整姓名 | `provision_or_link_user()`、`national_id_backfill::evaluate_row()` | 同人不同 Email 會開新帳號；姓名撞名需人工 |
| 身分證欄留空 | 維持原值 | 報名／CSV 空白 = 不寫入、不清除。Admin 補登檔若該列沒有身分證會當列錯誤略過，仍不清除 | `apply_optional_nationalid()` 空字串直接 return；`national_id_backfill` 必填 nationalid | 低 |
| 格式驗證與重複檢查 | 是 | 字母+9 碼＋檢查碼；`niduniq` 唯一 | `national_id_helper`、`national_id_manager` | 並行寫入靠 unique index |
| 匯入預覽及確認 | 是 | 單筆／CSV 先 preview 再 confirm。Admin 補登同樣兩段 | `enrol.php` `$store_batch_preview`、`nationalid_backfill.php` | 預覽過期需重傳 |
| 講師可更新範圍 | 本場次 | 講師只能操作自己場次（或未指定講師的場次）核准名單。Admin 補登頁僅 `user_can_manage` | `session_manager::can_add_examinees`、`national_id_manager::instructor_can_manage_examinee`、`admin/nationalid_backfill.php` | 不得拿 userid 改他人 |
| 異動紀錄 | 是 | 寫入走 `set_for_user` → 遮罩 `nidaudit` | `national_id_manager::write_value()` | 一般 debug 不含完整字號 |
| 誤建重複帳號／改到其他人 | 可能（Email） | 報名不依考生編號或身分證找人。Admin 補登不建帳、多名符合則需人工、已有不同身分證不覆蓋 | 同上 | **高**：Email 錯誤會新開帳號。不建議用講師 CSV 當「批次改身分證」工具 |

**Owner 若只要安全補登（不覆蓋、不建錯帳）：**

1. **已在場次名單、缺身分證：** 用本版名單「補登」Modal（建議）。或到該場次「新增學員」，用**正確 Email** 單筆／CSV 帶 `nationalid`，預覽確認後寫入。
2. **CSV 欄位：** 姓／lastname、名／firstname、信箱／email、學校名／institution（選填）、身分證字號／nationalid（選填）。講師上傳只接受 CSV／TXT，不是 XLSX。
3. **全站既有帳號、不建帳、不覆蓋：** 由 Admin 開「身分證資料補登」（`admin/nationalid_backfill.php`），CSV／XLSX，必要欄位 `nationalid` + 姓名（或 lastname+firstname），Email 選填。預覽後確認。

**不支援、待 Owner 確認才開發（本輪未做）：** 講師專用「只更新身分證、不報名」批次檔；以考生編號當比對鍵；上傳覆蓋既有不同身分證。最小方案會是：限定本場次名單、Email 或考生編號單一鍵、只填空不覆蓋、預覽確認、沿用 `can_edit` 與 `nidaudit`。擴大覆蓋或跨場次會提高改到他人的風險。

### 回歸抽查
- Header 不再有語言切換；登入頁與個人設定語言仍可用。
- 點名、術科成績、證書下載、教材中心、講師庫抽查不退化。
- 未授權原生檔仍拒絕。已選課 `/course/view.php` 仍導回 AICC。

---

## 0.23.3 第三輪（本輪缺陷）

先**清除所有快取**（Theme、Moodle、瀏覽器）。PHP debug 維持顯示 Warning。第二輪已通過的項目（Warning、已選課課程導向、手機 Sidebar、忘記密碼申請頁）不要重做完整流程，抽查不退化即可。

### BUG-003 個人設定
1. 學員與講師：右上角選單「個人資料／頭像／變更密碼／語言」都進 AICC 個人設定頁（`/local/tm_certification/account.php`），有 Sidebar 與使用者選單。不得出現 `cannotedityourprofile`。
2. 個人資料：姓名、身分證、考生編號、角色、講師資格為唯讀。不得在此改這些欄位。
3. 頭像：可上傳 JPEG／PNG／GIF 並移除自己的頭像。把網址 `userid` 改成別人的 ID 再送出，預期拒絕，他人頭像不變。
4. 變更密碼：填錯目前密碼失敗；新密碼不符合政策失敗；成功後可用新密碼登入。不得略過「禁止變更密碼」的帳號類型。
5. 語言：在個人設定切換繁中／英文，只改自己，其他帳號不變。不得跳 `/user/language.php`。
6. 登出：選單登出後 Session 結束，需重新登入。
7. Admin：維持 Moodle 原生 Header 個人設定即可。

**待 Owner 確認（非本輪實作）：** 目前沒有可編輯的聯絡欄位。若之後要讓學員改電子郵件、縣市或電話，請指定欄位後再開放。

### BUG-005 手機版底部課程類別
學員與講師在 Dashboard 桌面／平板／手機捲到底：不得看到 Moodle 原生課程類別或課程清單，也不得留下大片空白。Admin 首頁仍可看到原生內容。Quiz、Attendance、教材中心、講師資源頁不受此規則影響。

### BUG-006／ENH-001 講師專屬資源
講師庫依 Moodle 章節**標題與順序**分組，每區列出該章節的檔案／資料夾／影片／連結與預覽、下載。不得裁切按鈕。不要顯示章節摘要、Label 正文、教材說明、最後修訂日期。沒有支援教材的章節可不出現。學員打不開此庫。分級教材仍是單一清單。

### 回歸抽查
- 已選課學員／講師開 mapped `/course/view.php` 仍導回 AICC，Admin 仍進原生課。
- 未授權原生 resource／folder／pluginfile／tokenpluginfile 仍拒絕。
- 教材操作前後 `user_enrolments` 不變。
- 手機 Sidebar 展開／收合仍可用。
- Quiz 倒數仍 N/A；不要改測驗時間設定。

### 安全補測（若第二輪未做完）
1. 只有 Moodle 選課、沒有 `local_tm_cert_enrols.status=1`：該等級仍鎖，原生檔拒絕。
2. 撤銷講師角色後：講師庫關閉；檔案不得再開。
3. 打開教材前後對同一 userid 跑文末唯讀 SQL。

### 若滿版或首頁課程類別仍被 Theme 蓋住

不要改 Theme 檔。把 `local_tm_certification/styles/aicc_app_frame.css` 全文追加到 Theme 進階 CSS（先備份舊內容）。還原＝刪掉追加段並清快取。

---

## 0.23.2 第二輪（已通過項目保留）

先**清除所有快取**（Theme、Moodle、瀏覽器）。PHP debug 維持顯示 Warning。

### BUG-001
學員、講師、Admin 各開一次 Dashboard。頁面最上方不得再出現 `htmlspecialchars() expects parameter 1 to be string, array given`。

### BUG-002（原 T08／S10）
1. 學員：瀏覽器直接開已對應等級課程 `/course/view.php?id=`。預期立刻到教材中心該等級，不得停在原生課程頁，且不可來回跳。
2. 講師：開同一等級課程。預期到教材中心。再開講師資源課程。預期到 `materials.php?scope=instructor`。
3. Admin：開同一課程。預期仍是原生課程頁。
4. 學員開**未對應**的其他課程。預期不受影響。
5. Quiz、Attendance、登入、登出照常。倒數計時本輪 N/A（測站未啟用時間限制）；不要改 Quiz 設定。若日後啟用時間限制，原生計時仍應出現。
6. 未授權學員開 `/mod/resource/view.php`、`/mod/folder/view.php`、`/pluginfile.php/...`、`/tokenpluginfile.php/...`：預期拒絕或找不到檔，**不得**看到檔案內容。
7. 教材操作前後，該學員既有 `user_enrolments` 列不變（可跑文末唯讀 SQL）。

### BUG-003
學員與講師：Dashboard、教材中心、講師專屬資源都要有左側 Sidebar 與右上角使用者選單。選單含個人資料、頭像（連到原生編輯頁）、變更密碼、語言設定、登出。登出後 Session 結束。Admin 維持 Moodle 原生 Header 選單即可。

### BUG-004（原 UI08）
在 320、375、390、414、768、1024、1440 寬度檢查 Dashboard／教材中心／講師庫：Sidebar 預設收合、選單鈕打開抽屜、項目垂直、無多餘空白、無 Sidebar 水平捲軸、有關閉鈕、點遮罩關閉、進功能頁後收合、Header 精簡、使用者選單可開、預覽／下載不超出畫面。桌面版 Sidebar 仍固定在左側。

### ENH-001
講師專屬資源依 Moodle 課程**章節名稱與順序**分組，含章節摘要、Label／公告、教材說明與最後更新日期。Admin 在原生課程改內容後，重新整理 AICC 頁即反映。學員打不開此庫。分級教材仍是單一清單。

### ENH-002
登入頁「忘記密碼」進入 AICC 申請頁（繁中／英文、返回登入）。送出後只顯示「若帳號存在即已寄信」，不得出現 PHP stack。  
**請勿**到「網站管理 → 外觀 → 其他」填寫「忘記密碼網址」（`forgottenpasswordurl`）。該設定在 Moodle 3.10 會讓信件中的 token 連結還沒處理就被轉走。  
Token 設新密碼仍是 Moodle 原生頁，本輪外觀可不 AICC 化。郵件實際寄出列環境限制，SMTP 不在本輪。

### 安全補測
1. 只有 self／manual 等 Moodle 選課、**沒有** `local_tm_cert_enrols.status=1` 的學員：教材中心該等級仍鎖，原生 resource／pluginfile 拒絕。
2. 撤銷講師角色後：講師庫關閉；若仍有學員核准報名，該等級教材仍可開。
3. 打開教材前後對同一 userid 跑文末 SQL，列數與 enrol 方法不變。

### 唯讀診斷（選用）

把 `mdl_` 換成實際表前綴，`:userid`、`:courseid` 換成數字：

```sql
SELECT ue.id, ue.userid, e.enrol, e.courseid, ue.status, ue.timemodified
  FROM mdl_user_enrolments ue
  JOIN mdl_enrol e ON e.id = ue.enrolid
 WHERE ue.userid = :userid
 ORDER BY e.courseid, e.enrol, ue.id;

SELECT e.id, e.userid, e.status, s.certlevel, e.timemodified
  FROM mdl_local_tm_cert_enrols e
  JOIN mdl_local_tm_cert_sessions s ON s.id = e.sessionid
 WHERE e.userid = :userid
 ORDER BY s.certlevel, e.id;
```

### 若滿版仍被 Theme 蓋住

不要改 Theme 檔。把 `local_tm_certification/styles/aicc_app_frame.css` 全文追加到 Theme 進階 CSS（先備份舊內容）。還原＝刪掉追加段並清快取。

---

不需要修改 Theme 原始碼。預設不必把 CSS 貼進 Theme。

## 管理員

1. 網站管理 → 外掛 → 檢定 → 課程對應。
2. 等級課程維持原本的三個課程。
3. 「講師專屬資源課程」另選一門**不是**等級課程的課，放講師文件後儲存。預期立刻生效，不用重裝。
4. 試著把講師課程改成跟某個等級相同。預期無法儲存，並看到重疊說明。
5. 用管理員帳號看儀表板、課程管理、Quiz、Attendance。預期仍是原本的 Moodle 外框，不會被導回教材中心。

## 學員

1. 未報名帳號打開教材中心。預期看得到每個等級，未授權的等級沒有檔案、沒有下載連結。
2. 審核中或已取消、且該等級沒有其他成功報名：預期仍鎖住。
3. 有效報名成功：預期看得到該等級的 PDF、Office、圖片、影片、ZIP、資料夾、連結。
4. 檢定通過與未通過各找一筆：預期教材都還在。
5. 直接改網址的 course id、cmid，以及未登入、停用帳號、隱藏教材、資料夾裡的單一檔案：預期看不到檔案。
5a. 未授權學員拿一筆已知的 `/pluginfile.php/.../mod_resource/content/...` 或 `/mod/resource/view.php?id=`：預期找不到檔案或拒絕，且該學員在 Moodle 課程的既有 manual 選課列仍在。
5b. 授權學員用同一類原生網址：預期可開啟檔案（或被導回教材中心後仍可由教材中心下載）。
5c. 講師專屬資源的原生網址：學員拒絕；有效講師可開。
6. 打開該等級的 Quiz 與 Attendance：預期可以作答、計時、交卷、點名、儲存。
7. 直接打開該等級的課程首頁：預期回到教材中心，且不會來回跳轉。

## 講師

1. 有效講師：全部等級教材可開。
2. 資格自然到期、角色還在：教材與講師專屬資源仍可開，但不能因此多出開課或審核權限。
3. 管理員移除講師角色：講師專屬資源關閉；若該帳號仍有學員成功報名，那個等級的教材還在。
4. 講師資源課程刪掉或隱藏：入口消失，頁面只有說明，沒有錯誤堆疊。

## 語言與版面

1. 清除網站資料後第一次打開登入頁，以及無痕視窗：預期繁體中文，不是瀏覽器英文。
2. 在登入頁改英文，關掉瀏覽器再開：預期仍是英文。清除該站 cookie 後：預期回到繁中。
3. 帳號原本是英文、登入頁是繁中：登入後為繁中。相反亦然。
4. 登入後可在 AICC 頁首改語言，儀表板與教材中心跟著變。
5. 學員與講師：沒有 Moodle 頁首、頁尾、側欄；AICC 頁首固定；內容可直向捲動；手機選單可打開也可關掉。
6. 管理員畫面不套用上述滿版。

## 舊版升級

從已驗收的 0.22.2-AICC 升級後，抽一筆歷史報名、一筆場次的 Attendance 關聯、一筆差異匯入紀錄。預期都還在，且歷史上已核准的報名可以開啟對應等級教材。
