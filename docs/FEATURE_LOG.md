# FEATURE_LOG — 檢定外掛

## 規劃中（規格已鎖定）

### 2026-12-16 — 講師帳號整合：D16 LDAP 欄位鎖定＋D18 username 還原衝突（0.13.2）

- **D16 LDAP：** LDAP 講師留在範圍內（verify／update 只走自身 auth plugin；不轉 manual、不寫本地 hash）。`auth_unsupported_password` 的 `detail` 改為與 auth 名稱無關的固定值：`passwordless_auth`／`auth_disabled`／`directory_password_readonly`／`directory_password_change_url`（auth 有 `change_password_url()` 時比照 core `login/change_password.php` 拒絕，不寫目錄密碼）。新增 `bridge\field_lock`（規則同 core `user/edit_form.php`：`locked`，或 `unlockedifempty` 且 TM 值非空）：`profile/update` 不寫鎖定欄位，全部鎖定 → `conflict/field_locked`，混合 → 未鎖定欄位照常套用並回 `refused`；auth plugin 無法載入視為全鎖（fail closed）。`profile/get`／`link/register` 回 `locked_fields`。TM→AICC 推送只讀不寫 TM 欄位。SAML2 不支援、不改全站 auth。
- **D18 username：** 還原前檢查 `username_at_link` 是否被其他未刪除帳號（同 mnethostid）使用：是則不覆寫、保留漂移名稱、記 `username_reverted/conflict`（僅 user id）；DML 失敗記 `revert_failed`；皆不回報成功。異常清單存 plugin config `bridge_username_alerts`，連線測試頁列出（含目前漂移數），下次成功還原或不再漂移時自動清除；同一狀態只記一次事件。漂移期間 `password/verify`／`password/update`／`link/register` 回 `uncertain/username_drift`，以 username 查詢且等於他人連結的 `username_at_link` 亦拒絕；`sso/ticket` 暫時拒絕。每分鐘對帳例外會記錄且不 rethrow（避免 cron fail-delay 拉長窗口）。設定頁註明殘留窗口非絕對 SLA、取決於 cron；新增「目錄帳號（LDAP）與單一登入」說明（en／zh_tw／zh_cn）。
- **測試：** `bridge_service_test` 新增 username 衝突不覆寫＋可追蹤、DML 失敗、警示清除與例外記錄、漂移期間拒絕密碼路徑、field_lock 假 config、鎖定欄位不寫入（假 config 與真 `auth_manual` 設定）、`auth_ldap` 鎖定設定讀取與 LDAP 改密 detail（不需 LDAP 伺服器）。QA 機（PHP 7.2.34／Moodle 3.10.4）：32 tests／195 assertions 全過（因 Windows 260 字元路徑限制，dataroot 重設的 unlink 警告會讓每個測試報錯，故以不轉換 warning 的 phpunit 設定執行）。
- **版本／狀態：** 0.13.2（2026121605）；待驗收。

### 2026-12-16 — 講師帳號整合：母站改密 R1～R4 產品化＋CSV 更名殘留窗口（0.13.1）

- **R1～R4（PASSWORD_USERNAME_CONTROL §7.2）：** 新增 `bridge\password_control`（`allowed_pending_fields()`、`audit_sources()`／`assert_no_peer_dependency_on_password_paths()` 原始碼稽核、`log_observer_failure()`）；`profile_sync::assert_shared_field()` 於 `validate_value`／`enqueue`／`attempt` 拒絕 `idlink::FIELDS` 以外欄位（含 password、username），`flush` 丟棄此類列；observer 兩個 callback 皆 `catch (\Throwable)`＋`error_log`；交易內的 `user_updated` 只入列（`nextretry=0`）不打對端。不新增任何 AICC 健康門檻。
- **Username：** 新排程 `reconcile_bridge_usernames` 每分鐘只做 username 對帳（不推佇列、不呼叫對端）；CSV 單純更名殘留窗口＝cron 每分鐘時 ≤ 1 分鐘；設定頁顯示改密規則與更名殘留／手動 CLI 指令（en／zh_tw／zh_cn）。
- **測試：** `bridge_service_test` 新增 R1～R4 稽核、欄位白名單、掛站改密、交易延後推送、每分鐘對帳等案例。
- **版本／狀態：** 0.13.1（2026121603）；開發中，PHPUnit 尚未於 Moodle 實機執行（僅 PHP 7.2 語法檢查＋稽核腳本）。

### 2026-12-15 — 講師帳號整合 P2（TM 端 bridge，0.13.0）

- **範圍：** local_tm_certification（Site A 線，非 AICC）。表 local_tm_cert_idlink／ridge_pend／ridge_opid；ridge/v1/index.php 端點（health／handshake／password verify·update／profile get·update／entitlement／link register／sso ticket）；設定頁與連線測試；S3 待同步（僅姓名／Email）＋每 5 分鐘 task；user_updated 寫入後還原 username＋排程補還原；user_deleted→deleted_parent。
- **硬規則：** 密碼不進佇列、TM 原生改密不呼叫 AICC、不改 Core／Theme。
- **規格：** docs/BRIDGE_TM_WIRE_PROTOCOL.md。
- **版本／狀態：** 0.13.0（2026121501）；開發中，尚未於 Moodle 實機驗收（無 PHP 7.2／Moodle 環境）。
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
