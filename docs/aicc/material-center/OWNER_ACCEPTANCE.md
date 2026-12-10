# Owner 實機驗收

升級外掛 ZIP 後，到「網站管理 → 通知」完成升級。本版沒有資料表變更。升級前先備份資料庫。失敗時把外掛 ZIP 換回 `0.22.2-AICC` 再升級回去；報名與場次資料沒有被這版刪除。

## 0.23.2 第二輪（本輪缺陷與補充）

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
