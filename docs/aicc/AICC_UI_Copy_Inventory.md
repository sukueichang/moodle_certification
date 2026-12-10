# AICC 既有 UI 文案盤點

- 盤點基準 Commit：f04f7c9694c8197aad97b395779ddc5f6c8fdd65
- 盤點日期：2026-12-10
- 基準版本：0.23.4-AICC（Moodle version id 2026121007）
- 涵蓋角色：共用、管理員、未登入、全角色、學員、講師
- 涵蓋頁面數：45
- 文案總筆數：184
- Hardcoded 文案筆數：2
- 共用語系 Key 筆數：28
- 缺少對應語系的項目：無
- 盤點限制及尚未確認項目：
  - 本檔 UI-001 起的編號是文案盤點編號，不是 BUGFIX_LOG 的 UI-001。
  - 未開瀏覽器。條目依 PHP／JS 實際輸出確認；標成「條件」的句子要該條件成立才看得到，沒有在畫面上逐一點過。
  - 沒有 Mustache 範本。此工作樹沒有 theme/aicc。Moodle core 登入欄位名稱（username、password）不是此外掛文案，未列入。
  - zh_tw、en、zh_cn 的鍵集合一致，沒有缺鍵。本表不另開簡體欄。
  - 殼層品牌字可被外觀設定改掉。條目記的是程式預設值。語系鍵 aicc_shell_brand_sub、aicc_shell_eyebrow 沒有被畫面讀取。
  - 下列鍵有定義但畫面不顯示，未列條目：cert_page_intro、legacy_migrate_select_hint、dash_manage_cover_hint、dash_instructor_cover_hint、dash_examinee_cover_hint（皆為空字串）；settings_center_intro（只掛在被略過的設定中心卡片）。
  - 下列說明鍵已確認沒有被頁面輸出，未列條目：session_ended_no_enrol_hint、session_ended_no_enrol_hint_short、app_roster_hint、app_preview_confirm_hint、batch_upload_intro、roster_export_login_hint、enrol_no_course_hint、setting_assess_desc、practical_attendance_hint、practical_multi_hint、practical_written_hint、cert_batch_level_hint、cert_batch_multilevel_hint、cert_batch_summary_hint_multilevel、rollcall_roster_hint、perm_page_intro、nationalid_roster_noclear_hint、dash_empty_placeholder、dash_empty_exams、cert_exam_pending。
  - nationalid_field_desc 寫進 Moodle 個人資料欄位的 description，由核心個人資料表單顯示，不是 AICC 頁面版面。可改外掛語系，但出現位置在 Moodle core 使用者資料畫面。
  - 未列入：按鈕與側欄名稱、驗證與錯誤、轉向通知（含 assess_redirect_hint、attendance_map_moved_hint、instructor_validity_moved_hint）、成功／失敗 toast、郵件本文、儀表板頁首效期狀態列（cert_renewal_deadline_* 與狀態膠囊）、成績表上的「通過／未通過／尚待判定」狀態值。
  - 外觀頁縮圖轉檔狀態（appearance_certs_raster_ok／missing）含執行環境帶入的工具名稱，屬狀態列，未列入。遷移頁磁碟用量摘要是數字列，未列入。
  - 身分證補登視窗（名冊上的 aicc-nid-modal）只有欄位名稱與按鈕，沒有說明句。nationalid_roster_noclear_hint 未被該視窗使用。

## 頁面索引

| ID 範圍 | 角色 | 頁面 | 筆數 |
| --- | --- | --- | --- |
| UI-001–UI-002 | 共用 | AICC 殼層 | 2 |
| UI-003 | 共用 | 儀表板首頁 | 1 |
| UI-004 | 管理員 | 網站首頁 | 1 |
| UI-005–UI-012 | 未登入 | 登入頁 | 8 |
| UI-013 | 未登入 | 忘記密碼 | 1 |
| UI-014–UI-022 | 全角色 | 帳號設定 | 9 |
| UI-023–UI-024 | 學員 | 學員儀表板 | 2 |
| UI-025–UI-029 | 學員 | 教材中心 | 5 |
| UI-030–UI-031 | 講師 | 我的證書 | 2 |
| UI-032–UI-033 | 學員 | 我的證書 | 2 |
| UI-034 | 學員 | 檢定成績 | 1 |
| UI-035–UI-038 | 學員 | 現場簽到 | 4 |
| UI-039–UI-040 | 講師 | 講師儀表板 | 2 |
| UI-041–UI-044 | 講師 | 講師資源庫 | 4 |
| UI-045 | 講師 | 申請開課 | 1 |
| UI-046–UI-047 | 管理員 | 管理儀表板 | 2 |
| UI-048–UI-049 | 管理員 | 檢定場次 | 2 |
| UI-050–UI-052 | 管理員 | 建立或編輯場次 | 3 |
| UI-053 | 管理員 | 學員名單 | 1 |
| UI-054–UI-060 | 管理員 | 新增學員 | 7 |
| UI-061–UI-064 | 管理員 | 輸入成績 | 4 |
| UI-065–UI-067 | 管理員 | 本場簽到 QR | 3 |
| UI-068–UI-069 | 管理員 | 場次證書批次下載 | 2 |
| UI-070–UI-075 | 管理員 | 全站證書批次下載 | 6 |
| UI-076–UI-077 | 管理員 | 審核申請 | 2 |
| UI-078 | 管理員 | 考場維護 | 1 |
| UI-079–UI-084 | 管理員 | 講師等級授權與效期 | 6 |
| UI-085–UI-087 | 管理員 | 筆試術科設定 | 3 |
| UI-088–UI-101 | 管理員 | 舊帳姓名／編號遷移 | 14 |
| UI-102–UI-104 | 管理員 | 公開帳號查詢 | 3 |
| UI-105–UI-106 | 管理員 | 身分證補登 | 2 |
| UI-107–UI-111 | 管理員 | 認證資料遷移匯入 | 5 |
| UI-112–UI-118 | 管理員 | 孤兒資料清理 | 7 |
| UI-119–UI-127 | 管理員 | 設定中心 | 9 |
| UI-128–UI-135 | 管理員 | 外觀設定 | 8 |
| UI-136–UI-141 | 管理員 | Dashboard 顯示 | 6 |
| UI-142–UI-145 | 管理員 | 檢定等級對應課程 | 4 |
| UI-146–UI-154 | 管理員 | 邏輯身分與角色 | 9 |
| UI-155–UI-160 | 管理員 | 通知設定 | 6 |
| UI-161–UI-162 | 管理員 | 外掛版本 | 2 |
| UI-163–UI-167 | 管理員 | Moodle 原生設定：Dashboard 顯示 | 5 |
| UI-168–UI-170 | 管理員 | Moodle 原生設定：檢定等級對應課程 | 3 |
| UI-171–UI-178 | 管理員 | Moodle 原生設定：邏輯身分與角色 | 8 |
| UI-179–UI-183 | 管理員 | Moodle 原生設定：通知設定 | 5 |
| UI-184 | 管理員 | Moodle 原生設定：外掛版本 | 1 |

## UI-001｜共用｜AICC 殼層

- 文字類型：殼層品牌副標
- 顯示位置：側欄標誌（mark）下方。登入頁若未另設登入品牌副標，也顯示同一預設。外觀設定可覆寫。
- 程式來源：classes/appearance_manager.php appearance_manager::defaults() brand_sub；brand_copy()／login_brand_copy() 輸出到 classes/dashboard_helper.php open_shell() 與 render_home_panel() 的 aicc-shell__mark-sub，以及 classes/login_view.php aicc-login__sub
- 語系 Key：無（Hardcoded）
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：預設字寫在外掛 classes/appearance_manager.php，不是語系檔。可在外觀設定覆寫畫面上的字。不要改 theme 或 Moodle core。語系鍵 aicc_shell_brand_sub 沒有被畫面讀取。

### 原始中文
TM Academy 檢定

### 修訂中文
（待填寫）

### 原始英文
TM Academy 檢定

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-002｜共用｜AICC 殼層

- 文字類型：殼層眉題
- 顯示位置：頁首主標題上方。登入頁未另設眉題時也用同一預設。外觀設定可覆寫。
- 程式來源：classes/appearance_manager.php appearance_manager::defaults() brand_eyebrow；dashboard_helper.php aicc-shell__eyebrow；login_view.php aicc-login__eyebrow
- 語系 Key：無（Hardcoded）
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：預設字寫在外掛 classes/appearance_manager.php，不是語系檔。可在外觀設定覆寫畫面上的字。不要改 theme 或 Moodle core。語系鍵 aicc_shell_eyebrow 沒有被畫面讀取。

### 原始中文
AICC 檢定平台

### 修訂中文
（待填寫）

### 原始英文
AICC 檢定平台

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-003｜共用｜儀表板首頁

- 文字類型：主標題下副標
- 顯示位置：網站首頁／我的首頁殼層 h1 下方招呼列。管理、講師、學員三種視圖同一句。
- 程式來源：classes/dashboard_helper.php cover_for_view() 與 render_home_panel()，輸出 aicc-shell__hello
- 語系 Key：dash_hello
- 共用位置：無
- 動態參數或 Placeholder：{$a}
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
{$a}，您好

### 修訂中文
（待填寫）

### 原始英文
Hello, {$a}

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-004｜管理員｜網站首頁

- 文字類型：條件說明
- 顯示位置：檢定儀表板總開關關閉時，管理者在網站首頁／我的首頁看到的提示（一般使用者此段不出現）。
- 程式來源：lib.php local_tm_certification_before_standard_top_of_body_html()，約第 132 行
- 語系 Key：dashboard_hidden_admin_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
檢定儀表板目前對一般使用者關閉。

### 修訂中文
（待填寫）

### 原始英文
The certification dashboard is currently hidden for regular users.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-005｜未登入｜登入頁

- 文字類型：條件說明
- 顯示位置：主標題下方。僅在尚未把 AICC 登入設成網站替代登入網址、且不是外觀預覽時出現。
- 程式來源：classes/login_view.php login_view::render()，aicc_login_preview_only
- 語系 Key：aicc_login_preview_only
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
預覽模式：尚未設為網站替代登入網址。請至「外觀 → 登入頁」啟用。

### 修訂中文
（待填寫）

### 原始英文
Preview mode: AICC custom login is not the site alternate login URL yet. Enable it under Appearance → Login page.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-006｜未登入｜登入頁

- 文字類型：視窗說明
- 顯示位置：帳號查詢視窗標題下第一段。須管理員啟用公開查詢後，按查詢入口才出現。
- 程式來源：javascript/aicc_login.js openModal()，字串由 login.php 注入 privacy
- 語系 Key：aicc_login_privacy_notice
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
查詢可能回傳個人資料，僅限合法帳號復原使用；操作會留下日誌。

### 修訂中文
（待填寫）

### 原始英文
This lookup may return personal data. Use only for legitimate account recovery. Actions are logged.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-007｜未登入｜登入頁

- 文字類型：視窗說明
- 顯示位置：帳號查詢視窗標題下第二段。
- 程式來源：javascript/aicc_login.js openModal()，字串由 login.php 注入 queryHint
- 語系 Key：aicc_login_query_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
可用部分 Email（至少 5 字）或身分證字號查詢。公開查詢須由管理員啟用。

### 修訂中文
（待填寫）

### 原始英文
Search by partial email (≥5 characters) or national ID. Public lookup must be enabled by an administrator.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-008｜未登入｜登入頁

- 文字類型：視窗說明
- 顯示位置：查詢視窗已開、但沒有可用查詢方式時，取代表單的說明。
- 程式來源：javascript/aicc_login.js renderForm()，字串 featureOff
- 語系 Key：aicc_login_query_disabled
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
公開帳號查詢未啟用，或尚未完成隱私確認。

### 修訂中文
（待填寫）

### 原始英文
Public account lookup is disabled or privacy acknowledgement is incomplete.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-009｜未登入｜登入頁

- 文字類型：空狀態
- 顯示位置：查詢有送出且結果筆數為 0 時，結果區的說明。
- 程式來源：javascript/aicc_login.js renderResults()，字串 empty
- 語系 Key：aicc_login_query_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
查無符合帳號。

### 修訂中文
（待填寫）

### 原始英文
No matching accounts.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-010｜未登入｜登入頁

- 文字類型：視窗說明
- 顯示位置：查詢結果剛好 50 筆時，結果列表上方的說明。
- 程式來源：javascript/aicc_login.js renderResults()，字串 incomplete50
- 語系 Key：aicc_login_results_incomplete
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
結果可能未完整（上限 50 筆）。請輸入更完整的 Email 以縮小範圍。

### 修訂中文
（待填寫）

### 原始英文
Results may be incomplete (50-row limit). Enter a longer email fragment to narrow the search.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-011｜未登入｜登入頁

- 文字類型：空狀態
- 顯示位置：某一筆查詢結果沒有證書時，該卡片證書區內的說明。
- 程式來源：javascript/aicc_login.js renderResults()，字串 noCerts
- 語系 Key：aicc_login_no_certs
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚無已核發證書

### 修訂中文
（待填寫）

### 原始英文
No issued certificates

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-012｜未登入｜登入頁

- 文字類型：視窗說明
- 顯示位置：在查詢結果按重設後，瀏覽器 confirm 對話框內的問句。
- 程式來源：javascript/aicc_login.js confirmReset()，字串 resetConfirm
- 語系 Key：aicc_login_reset_confirm
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
確定要對此帳號發送 Moodle 密碼重設郵件？

### 修訂中文
（待填寫）

### 原始英文
Send a Moodle password-reset email for this account?

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-013｜未登入｜忘記密碼

- 文字類型：主標題下副標
- 顯示位置：忘記密碼頁 h1 正下方。
- 程式來源：classes/login_view.php render_forgot()，class aicc-login__lead
- 語系 Key：aicc_forgot_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
請輸入帳號或電子郵件。若帳號存在，系統會寄出 Moodle 原生重設連結。

### 修訂中文
（待填寫）

### 原始英文
Enter your username or email. If an account exists, Moodle will send a reset link.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-014｜全角色｜帳號設定

- 文字類型：主標題下副標
- 顯示位置：頁首主標題下方。
- 程式來源：account.php open_shell() 第二參數
- 語系 Key：aicc_account_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
可更新頭像、密碼與語言。檢定身分相關欄位為唯讀。

### 修訂中文
（待填寫）

### 原始英文
Update your picture, password, and language. Certification identity fields stay read-only.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-015｜全角色｜帳號設定

- 文字類型：區塊說明
- 顯示位置：「個人資料」分頁區塊標題下方。
- 程式來源：account.php local_tm_certification_render_account_profile()，aicc-panel__intro
- 語系 Key：aicc_account_readonly_note
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
姓名、身分證、考生編號、角色與講師資格無法在此變更。

### 修訂中文
（待填寫）

### 原始英文
Name, national ID, candidate ID, role, and instructor qualification cannot be changed here.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-016｜全角色｜帳號設定

- 文字類型：區塊說明
- 顯示位置：個人資料唯讀清單下方。
- 程式來源：account.php local_tm_certification_render_account_profile()，aicc-account-note
- 語系 Key：aicc_account_editable_none
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前沒有可自行編輯的個人資料欄位。電子郵件、縣市、電話先維持唯讀，待 Owner 確認哪些聯絡欄位可開放學員修改。

### 修訂中文
（待填寫）

### 原始英文
No profile fields are editable on this page yet. Email, city, and phone stay read-only until the owner confirms which contact fields learners may change.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-017｜全角色｜帳號設定

- 文字類型：表單操作說明
- 顯示位置：「頭像」分頁區塊標題下方。站台停用頭像時改顯示下一則，本段不出現。
- 程式來源：account.php local_tm_certification_render_account_avatar()
- 語系 Key：aicc_account_avatar_help
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
支援 JPEG、PNG 或 GIF，最大 2 MB。只更新自己的 Moodle 頭像。

### 修訂中文
（待填寫）

### 原始英文
JPEG, PNG, or GIF. Maximum 2 MB. This updates only your Moodle profile picture.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-018｜全角色｜帳號設定

- 文字類型：條件說明
- 顯示位置：「頭像」分頁。僅在 Moodle 停用個人頭像時出現，並取代上傳表單。
- 程式來源：account.php local_tm_certification_render_account_avatar()
- 語系 Key：aicc_account_avatar_disabled
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此站已停用個人頭像。

### 修訂中文
（待填寫）

### 原始英文
Profile pictures are disabled on this site.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-019｜全角色｜帳號設定

- 文字類型：表單操作說明
- 顯示位置：「密碼」分頁區塊標題下方。帳號被鎖定或須到外部改密碼時不出現。
- 程式來源：account.php local_tm_certification_render_account_password()
- 語系 Key：aicc_account_password_help
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
請輸入目前密碼，並重複輸入新密碼。仍套用 Moodle 密碼政策。

### 修訂中文
（待填寫）

### 原始英文
Enter your current password, then the new password twice. Moodle password policy still applies.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-020｜全角色｜帳號設定

- 文字類型：條件說明
- 顯示位置：「密碼」分頁。帳號類型不允許在此改密碼時出現。
- 程式來源：account.php local_tm_certification_render_account_password()，password_mode locked
- 語系 Key：aicc_account_password_locked
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此帳號類型無法在此變更密碼。

### 修訂中文
（待填寫）

### 原始英文
This account type does not allow password changes here.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-021｜全角色｜帳號設定

- 文字類型：條件說明
- 顯示位置：「密碼」分頁。密碼須到外部系統變更時出現。
- 程式來源：account.php local_tm_certification_render_account_password()，password_mode external
- 語系 Key：aicc_account_password_external
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此帳號需到外部系統變更密碼。

### 修訂中文
（待填寫）

### 原始英文
This account changes its password in an external system.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-022｜全角色｜帳號設定

- 文字類型：表單操作說明
- 顯示位置：「語言」分頁區塊標題下方。
- 程式來源：account.php local_tm_certification_render_account_language()
- 語系 Key：aicc_account_language_help
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
只更新你的語言設定，不會改動其他個人資料。

### 修訂中文
（待填寫）

### 原始英文
This updates only your language. Other profile fields are not changed.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-023｜學員｜學員儀表板

- 文字類型：空狀態
- 顯示位置：「進行中／即將到來」區塊沒有場次時。
- 程式來源：classes/dashboard_helper.php render_dashboard_examinee_panels()
- 語系 Key：dash_empty_next_exam
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前沒有即將到來的考試。

### 修訂中文
（待填寫）

### 原始英文
No upcoming exams.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-024｜學員｜學員儀表板

- 文字類型：空狀態
- 顯示位置：「已結束場次」區塊沒有場次時。
- 程式來源：classes/dashboard_helper.php render_dashboard_examinee_panels()
- 語系 Key：dash_empty_past_exams
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚無已結束的場次。

### 修訂中文
（待填寫）

### 原始英文
No past sessions yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-025｜學員｜教材中心

- 文字類型：主標題下副標
- 顯示位置：學員教材頁（非講師資源庫）主標題下方。
- 程式來源：materials.php open_shell()，scope 不是 instructor 時用 materials_page_intro
- 語系 Key：materials_page_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
教材來自檢定課程。未授權的等級仍會顯示，但不會提供檔案或下載網址。

### 修訂中文
（待填寫）

### 原始英文
Materials come from the certification courses. Locked levels stay visible, without files or download links.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-026｜學員｜教材中心

- 文字類型：空狀態
- 顯示位置：完全沒有可列的檢定等級課程時。
- 程式來源：materials.php
- 語系 Key：materials_empty_all
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚未設定檢定等級課程。

### 修訂中文
（待填寫）

### 原始英文
No certification level courses are configured yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-027｜學員｜教材中心

- 文字類型：空狀態
- 顯示位置：某個等級課程未對應、已隱藏，或已授權但沒有教材項目時。同一句用於這三種情況。
- 程式來源：materials.php 等級區塊，materials_empty_course
- 語系 Key：materials_empty_course
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此等級目前沒有已發布的教材。

### 修訂中文
（待填寫）

### 原始英文
No published materials for this level yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-028｜學員｜教材中心

- 文字類型：區塊說明
- 顯示位置：等級標題下方。該等級尚未授權時，取代檔案清單。
- 程式來源：materials.php，class aicc-material-lock
- 語系 Key：materials_locked_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
有效報名成功後開放此等級，檢定通過或未通過都會保留。

### 修訂中文
（待填寫）

### 原始英文
This level opens after a successful enrolment and stays available after the exam, whether the result is a pass or a fail.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-029｜學員｜教材中心

- 文字類型：空狀態
- 顯示位置：展開資料夾後裡面沒有檔案時。
- 程式來源：materials.php 資料夾渲染，兩處呼叫同一句
- 語系 Key：materials_folder_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此資料夾是空的。

### 修訂中文
（待填寫）

### 原始英文
This folder is empty.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-030｜講師｜我的證書

- 文字類型：空狀態
- 顯示位置：「認證講師採認」區塊。目前使用者是講師、但沒有任何等級採認時。學員視圖不畫這個區塊。
- 程式來源：my_certificates.php
- 語系 Key：cert_instructor_none
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
您目前沒有講師等級採認。請管理員於「講師等級授權」設定後再查看。

### 修訂中文
（待填寫）

### 原始英文
You have no instructor level recognition yet. Ask an admin to set it under Instructor level authorisation.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-031｜講師｜我的證書

- 文字類型：區塊說明
- 顯示位置：已有講師採認，且站台開啟「授課自動延長效期」時，清單下方。
- 程式來源：my_certificates.php，class aicc-panel__intro
- 語系 Key：cert_extend_teaching_on
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前已啟用「授課自動延長效期」（最後授課日會納入計算）。

### 修訂中文
（待填寫）

### 原始英文
“Extend by teaching” is enabled (last taught date is included).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-032｜學員｜我的證書

- 文字類型：條件說明
- 顯示位置：「檢定證書」區塊。站台沒有安裝 mod_customcert 時，取代證書表。講師看同一頁也會看到。
- 程式來源：my_certificates.php render_alert
- 語系 Key：cert_exam_no_plugin
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚未安裝 mod_customcert，無法列出檢定證書。

### 修訂中文
（待填寫）

### 原始英文
mod_customcert is not installed; exam certificates cannot be listed.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-033｜學員｜我的證書

- 文字類型：空狀態
- 顯示位置：「檢定證書」區塊。已安裝證書模組但沒有可顯示的證書時。
- 程式來源：my_certificates.php
- 語系 Key：cert_exam_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前沒有可顯示的檢定證書（請確認已對照課程、已選課，且活動條件已達成）。

### 修訂中文
（待填寫）

### 原始英文
No exam certificates to show (check course mapping, enrolment, and activity availability).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-034｜學員｜檢定成績

- 文字類型：空狀態
- 顯示位置：「成績結果」區塊沒有任何評量項目時。同一鍵在有成績時也當狀態值「尚待判定」，該用法不是說明文，不另列。
- 程式來源：my_result.php render_empty_state
- 語系 Key：result_overall_pending
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚待判定

### 修訂中文
（待填寫）

### 原始英文
Pending

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-035｜學員｜現場簽到

- 文字類型：條件說明
- 顯示位置：QR 無效或已重發時，狀態列下方。
- 程式來源：checkin.php，rollcall_checkin_bad_token_hint
- 語系 Key：rollcall_checkin_bad_token_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
QR 可能已重新產生。請向講師索取最新簽到碼。

### 修訂中文
（待填寫）

### 原始英文
The QR may have been regenerated. Ask the instructor for the latest code.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-036｜學員｜現場簽到

- 文字類型：條件說明
- 顯示位置：登入者不在本場名冊時，狀態列下方。
- 程式來源：checkin.php，rollcall_checkin_not_roster_hint
- 語系 Key：rollcall_checkin_not_roster_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前登入身分不在本場學員名單。請確認帳號，或洽講師加入名冊。

### 修訂中文
（待填寫）

### 原始英文
Your signed-in account is not on this session roster. Check the account or ask the instructor to add you.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-037｜學員｜現場簽到

- 文字類型：條件說明
- 顯示位置：場次已結束、自簽關閉時，狀態列下方。
- 程式來源：checkin.php，rollcall_checkin_closed_hint
- 語系 Key：rollcall_checkin_closed_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
場次已結束。若需補登，請洽講師於名單手動點名。

### 修訂中文
（待填寫）

### 原始英文
The session has ended. Ask the instructor to mark you on the roster if needed.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-038｜學員｜現場簽到

- 文字類型：條件說明
- 顯示位置：簽到完成或已經簽過時，狀態列下方。
- 程式來源：checkin.php，rollcall_checkin_done_hint
- 語系 Key：rollcall_checkin_done_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
可關閉此頁。若狀態有誤，請洽講師於名單修改。

### 修訂中文
（待填寫）

### 原始英文
You can close this page. If the status is wrong, ask the instructor to change it on the roster.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-039｜講師｜講師儀表板

- 文字類型：空狀態
- 顯示位置：「我的授課」沒有場次時。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_panels()
- 語系 Key：dash_empty_sessions
- 共用位置：管理員｜管理儀表板
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
目前沒有場次。

### 修訂中文
（待填寫）

### 原始英文
No sessions yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-040｜講師｜講師儀表板

- 文字類型：空狀態
- 顯示位置：「我的申請」沒有申請時。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_panels()
- 語系 Key：dash_empty_applications
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前沒有申請。

### 修訂中文
（待填寫）

### 原始英文
No applications yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-041｜講師｜講師資源庫

- 文字類型：主標題下副標
- 顯示位置：教材頁 scope=instructor 時，主標題下方。
- 程式來源：materials.php open_shell()
- 語系 Key：materials_instructor_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
講師行政文件。學員無法開啟此資源庫。

### 修訂中文
（待填寫）

### 原始英文
Administrative files for instructors. Learners cannot open this library.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-042｜講師｜講師資源庫

- 文字類型：空狀態
- 顯示位置：尚未設定講師專區課程時。
- 程式來源：materials.php
- 語系 Key：materials_instructor_unset
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚未設定講師專屬資源。

### 修訂中文
（待填寫）

### 原始英文
Instructor resources are not configured.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-043｜講師｜講師資源庫

- 文字類型：空狀態
- 顯示位置：講師專區課程不存在、隱藏，或與等級課程重疊時。
- 程式來源：materials.php
- 語系 Key：materials_instructor_missing
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
講師專屬資源課程不存在、已隱藏，或與檢定等級課程重疊。管理員修正課程對應前，此入口不會提供檔案。

### 修訂中文
（待填寫）

### 原始英文
The instructor resource course is missing, hidden, or overlaps a certification level. The library is hidden until an administrator fixes the course mapping.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-044｜講師｜講師資源庫

- 文字類型：空狀態
- 顯示位置：講師專區課程存在但沒有檔案時。
- 程式來源：materials.php
- 語系 Key：materials_instructor_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
講師專屬資源課程目前沒有已發布的檔案。

### 修訂中文
（待填寫）

### 原始英文
No published files in the instructor resource course.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-045｜講師｜申請開課

- 文字類型：主標題下副標
- 顯示位置：有可用講師等級時，主標題下方。沒有資格時改顯示錯誤，不畫這句。
- 程式來源：apply.php open_shell()
- 語系 Key：app_apply_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
請選擇您有授權的檢定等級、考場與時段後送出申請。學員名單請於場次核准後，至該場次「新增學員」再加入。

### 修訂中文
（待填寫）

### 原始英文
Choose a level you are authorised to teach, then pick venue and schedule. Add examinees later from the session roster after approval.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-046｜管理員｜管理儀表板

- 文字類型：空狀態
- 顯示位置：首頁「待審申請」沒有資料時。此工作區不在側欄，是管理視圖首頁。
- 程式來源：classes/dashboard_helper.php render_dashboard_manage_panels()
- 語系 Key：app_empty_list
- 共用位置：管理員｜審核申請
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
此篩選條件下尚無申請。

### 修訂中文
（待填寫）

### 原始英文
No applications in this filter.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-047｜管理員｜管理儀表板

- 文字類型：空狀態
- 顯示位置：首頁「場次」沒有資料時。
- 程式來源：classes/dashboard_helper.php render_dashboard_manage_panels()
- 語系 Key：dash_empty_sessions
- 共用位置：講師｜講師儀表板
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
目前沒有場次。

### 修訂中文
（待填寫）

### 原始英文
No sessions yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-048｜管理員｜檢定場次

- 文字類型：主標題下副標
- 顯示位置：場次列表主標題下方。
- 程式來源：admin/sessions.php open_shell()
- 語系 Key：session_list_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
結束時間到後自動變成「已結束」：講師仍可見、可看名單／成績，但不能再新增學員。刪除＝資料移除，僅管理員可操作。

### 修訂中文
（待填寫）

### 原始英文
After end time, status becomes Ended: instructors still see roster/scores but cannot add examinees. Delete removes data (admin only).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-049｜管理員｜檢定場次

- 文字類型：空狀態
- 顯示位置：場次表沒有任何場次時。
- 程式來源：admin/sessions.php
- 語系 Key：session_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚無場次，請先建立一筆。

### 修訂中文
（待填寫）

### 原始英文
No sessions yet. Create one to get started.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-050｜管理員｜建立或編輯場次

- 文字類型：區塊說明
- 顯示位置：表單上方的固定說明。
- 程式來源：admin/edit_session.php render_alert，session_name_fixed_rule
- 語系 Key：session_name_fixed_rule
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
場次名稱固定為「[等級]檢定課程」。請改由下方選擇考場與日期。

### 修訂中文
（待填寫）

### 原始英文
Session name is fixed as "[Level] Certification Course". Use venue and date fields below.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-051｜管理員｜建立或編輯場次

- 文字類型：表單操作說明
- 顯示位置：「場次名稱」欄右側的靜態說明（不是欄位名稱）。
- 程式來源：admin/edit_session.php moodleform static name_preview
- 語系 Key：session_name_auto_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
系統自動命名：依檢定等級產生。

### 修訂中文
（待填寫）

### 原始英文
Name is auto-generated from selected level.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-052｜管理員｜建立或編輯場次

- 文字類型：表單操作說明
- 顯示位置：狀態下拉選單下方的靜態說明。
- 程式來源：admin/edit_session.php moodleform static status_hint
- 語系 Key：session_status_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
結束時間一到會自動變「已結束」。僅管理員可手動重新開啟；刪除後講師完全看不到。

### 修訂中文
（待填寫）

### 原始英文
Becomes Ended automatically when end time passes. Only admins can reopen. Delete removes data permanently.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-053｜管理員｜學員名單

- 文字類型：空狀態
- 顯示位置：名冊沒有學員時，空狀態整句由兩段語系串成。
- 程式來源：admin/roster.php render_empty_state
- 語系 Key：enrol_empty_title、enrol_empty
- 共用位置：管理員｜輸入成績
- 動態參數或 Placeholder：畫面以「 — 」串接兩句。
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
尚無學員 — 點「新增學員」單筆加入或批次上傳。

### 修訂中文
（待填寫）

### 原始英文
No examinees yet — Use Add examinees for single or batch upload.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-054｜管理員｜新增學員

- 文字類型：條件說明
- 顯示位置：場次還沒對到 Moodle 課程時，分頁上方。
- 程式來源：admin/enrol.php render_alert
- 語系 Key：enrol_no_course_hint_short
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此場次尚未對應 Moodle 課程，僅寫入外掛名冊。

### 修訂中文
（待填寫）

### 原始英文
No mapped Moodle course; roster is stored in the plugin only.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-055｜管理員｜新增學員

- 文字類型：表單操作說明
- 顯示位置：單筆加入、且該等級要檢查前一等級時，表單上方。
- 程式來源：admin/enrol.php，class tm-cert-hint-line
- 語系 Key：prereq_single_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
中／高級請輸入學員 Email（優先查找）。系統不新建帳，並檢查是否已通過前一等級。

### 修訂中文
（待填寫）

### 原始英文
For intermediate/advanced, enter the examinee email first. No new account is created; previous-level pass is required.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-056｜管理員｜新增學員

- 文字類型：表單操作說明
- 顯示位置：單筆加入表單上方。
- 程式來源：admin/enrol.php
- 語系 Key：enrol_password_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
加入時會將密碼重設為「Tmai」+考生編號；成功後會顯示明文密碼，亦可下載名單取得。

### 修訂中文
（待填寫）

### 原始英文
Adding an examinee resets the password to Tmai + candidate ID. The plaintext password is shown on success; you can also download the roster sheet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-057｜管理員｜新增學員

- 文字類型：表單操作說明
- 顯示位置：單筆加入表單上方，密碼說明的下一行。
- 程式來源：admin/enrol.php
- 語系 Key：enrol_single_preview_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
填寫後先預覽情境（全新／既有編號等），確認後才寫入並重設密碼。

### 修訂中文
（待填寫）

### 原始英文
Preview the scenario (new / existing ID, etc.) first, then confirm to write and reset the password.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-058｜管理員｜新增學員

- 文字類型：表單操作說明
- 顯示位置：批次上傳、且該等級不必檢查前一等級時，上傳區上方。與下一則互斥。
- 程式來源：admin/enrol.php
- 語系 Key：batch_upload_intro_short
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
CSV／TXT 欄位：姓、名、信箱（必填）、學校名（選填）、身分證字號（選填）。帳號＝考生編號；寫入時密碼重設為「Tmai」+編號；既有不同身分證字號不自動覆寫。確認預覽後才寫入。

### 修訂中文
（待填寫）

### 原始英文
CSV/TXT columns: lastname, firstname, email (required), institution (optional), National ID (optional). Username = candidate ID; password resets to Tmai + ID on write. Existing different National IDs are not auto-overwritten. Confirm preview before writing.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-059｜管理員｜新增學員

- 文字類型：表單操作說明
- 顯示位置：批次上傳、且為中級或高級（要檢查前一等級）時，上傳區上方。
- 程式來源：admin/enrol.php
- 語系 Key：batch_upload_intro_prereq
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
中／高級不新建帳（CSV／TXT 欄位：姓、名、信箱，選填：學校名、身分證字號（選填））：以 Email 查找既有學員，並檢查是否已通過前一等級（筆試若必要＋術科：外掛成績或對照出缺席之〔參〕）。寫入時密碼重設為「Tmai」+編號；既有不同身分證字號不自動覆寫。預覽確認後只寫入符合條件者。

### 修訂中文
（待填寫）

### 原始英文
Intermediate/advanced never create accounts (CSV/TXT columns: lastname, firstname, email; optional: institution, National ID (optional)). Lookup by email and require previous-level pass (written if required + practical: plugin score or 〔參〕 on mapped attendance). Password resets to Tmai + ID on write. Existing different National IDs are not auto-overwritten. Only eligible rows are written after confirm.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-060｜管理員｜新增學員

- 文字類型：區塊說明
- 顯示位置：預覽面板標題下方。單筆與批次預覽都顯示。
- 程式來源：admin/enrol.php 預覽閉包，batch_password_reset_hint
- 語系 Key：batch_password_reset_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
確認寫入後，可加入者密碼皆會重設為「Tmai」+考生編號；請下載學員名單取得完整帳密。

### 修訂中文
（待填寫）

### 原始英文
On confirm, eligible examinees have their password reset to Tmai + candidate ID. Download the roster sheet for full login credentials.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-061｜管理員｜輸入成績

- 文字類型：條件說明
- 顯示位置：此場有「出缺席活動」型術科時，成績區上方。
- 程式來源：admin/practical_scores.php
- 語系 Key：practical_attendance_readonly_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
部分項目為只讀出缺席〔參〕（非輸入分數）。

### 修訂中文
（待填寫）

### 原始英文
Some items are read-only from attendance 〔參〕 (not score entry).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-062｜管理員｜輸入成績

- 文字類型：條件說明
- 顯示位置：此等級另需筆試時，成績區上方。
- 程式來源：admin/practical_scores.php
- 語系 Key：practical_written_hint_short
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
筆試由 Moodle 測驗讀取；請輸入術科分數後儲存（達標自動寫〔參〕／未達寫〔缺〕）。

### 修訂中文
（待填寫）

### 原始英文
Written scores come from the Moodle quiz; enter practical scores then save (〔參〕/〔缺〕 sync automatically).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-063｜管理員｜輸入成績

- 文字類型：條件說明
- 顯示位置：此等級沒有啟用的手動評量項目時，成績區塊內。
- 程式來源：admin/practical_scores.php
- 語系 Key：practical_no_manuals
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此等級沒有啟用的手動評量項目，請先到「筆試術科設定」新增。

### 修訂中文
（待填寫）

### 原始英文
No active manual score items for this level. Add them under Written & practical setup.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-064｜管理員｜輸入成績

- 文字類型：空狀態
- 顯示位置：有手動評量項目、但名冊是空的時。空狀態由兩段語系串成。
- 程式來源：admin/practical_scores.php render_empty_state
- 語系 Key：enrol_empty_title、practical_empty_hint
- 共用位置：管理員｜學員名單
- 動態參數或 Placeholder：畫面以「 — 」串接兩句。
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
尚無學員 — 請先至名單新增學員後再輸入成績。

### 修訂中文
（待填寫）

### 原始英文
No examinees yet — Add examinees on the roster before entering scores.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-065｜管理員｜本場簽到 QR

- 文字類型：區塊說明
- 顯示位置：場次摘要下方、QR 區塊之前。
- 程式來源：admin/rollcall_qr.php render_alert
- 語系 Key：rollcall_qr_rules_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
規則：開場前掃＝到課；開場後至結束＝遲到；場次結束後＝關閉自簽。須先登入 Moodle。

### 修訂中文
（待填寫）

### 原始英文
Rules: before start = present; after start until end = late; after end = self check-in closed. Moodle login required.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-066｜管理員｜本場簽到 QR

- 文字類型：區塊說明
- 顯示位置：「給學生掃描」標題下方。
- 程式來源：admin/rollcall_qr.php
- 語系 Key：rollcall_qr_scan_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此 QR 僅限本場次。建議投影在教室或印成紙本置於入口。

### 修訂中文
（待填寫）

### 原始英文
This QR is for this session only. Project it in class or print it at the entrance.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-067｜管理員｜本場簽到 QR

- 文字類型：表單操作說明
- 顯示位置：重新產生按鈕下方。
- 程式來源：admin/rollcall_qr.php
- 語系 Key：rollcall_qr_regen_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
「重新產生」會作廢舊連結（舊 QR 失效），適合連結外流時使用。

### 修訂中文
（待填寫）

### 原始英文
Regenerate invalidates the old link (old QR stops working). Use if the link leaked.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-068｜管理員｜場次證書批次下載

- 文字類型：空狀態
- 顯示位置：本場沒有判定通過的學員時。
- 程式來源：admin/cert_batch.php
- 語系 Key：cert_batch_no_passed
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
本場尚無判定通過的學員。

### 修訂中文
（待填寫）

### 原始英文
No examinees have passed this session yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-069｜管理員｜場次證書批次下載

- 文字類型：區塊說明
- 顯示位置：確認打包前的摘要說明。
- 程式來源：admin/cert_batch.php render_alert
- 語系 Key：cert_batch_summary_hint
- 共用位置：管理員｜全站證書批次下載
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
「有證書」＝ Moodle customcert 已核發或可領取。無證書者略過，不擋整批；確認後打包 zip。

### 修訂中文
（待填寫）

### 原始英文
"Has certificate" means Moodle customcert is issued or receivable. Missing certificates are skipped; the zip still downloads the rest.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-070｜管理員｜全站證書批次下載

- 文字類型：區塊說明
- 顯示位置：頁首動作列下方。
- 程式來源：admin/cert_batch_site.php render_alert
- 語系 Key：cert_batch_level_pick_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
搜尋結果依證書等級分列；只加入需要的等級，zip 不會帶入未選等級。

### 修訂中文
（待填寫）

### 原始英文
Search results list each certificate level separately. Only selected levels are packed; unselected levels are not included.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-071｜管理員｜全站證書批次下載

- 文字類型：表單操作說明
- 顯示位置：搜尋表單內、搜尋按鈕下方。
- 程式來源：admin/cert_batch_site.php，class tm-cert-search-hint
- 語系 Key：cert_batch_search_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
可搜尋全站考生。同一人若有多等級證書會分列顯示；按「加入」只加該等級。更換關鍵字不會清空已選。

### 修訂中文
（待填寫）

### 原始英文
Search site-wide. If a person has certificates at multiple levels, each level is listed separately; Add only includes that level. Changing the query does not clear the list.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-072｜管理員｜全站證書批次下載

- 文字類型：空狀態
- 顯示位置：已輸入關鍵字且完全沒有命中時。
- 程式來源：admin/cert_batch_site.php 約第 302 行 render_empty_state
- 語系 Key：cert_batch_search_empty
- 共用位置：管理員｜全站證書批次下載
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
找不到符合的考生。

### 修訂中文
（待填寫）

### 原始英文
No matching examinees.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-073｜管理員｜全站證書批次下載

- 文字類型：空狀態
- 顯示位置：查詢有帶回資料、但沒有可列出的列時，表格跨欄那一格。
- 程式來源：admin/cert_batch_site.php 約第 358 行
- 語系 Key：cert_batch_search_empty
- 共用位置：管理員｜全站證書批次下載
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
找不到符合的考生。

### 修訂中文
（待填寫）

### 原始英文
No matching examinees.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-074｜管理員｜全站證書批次下載

- 文字類型：空狀態
- 顯示位置：已選名單是空的時。
- 程式來源：admin/cert_batch_site.php
- 語系 Key：cert_batch_cart_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
名單是空的，請先搜尋並依等級加入。

### 修訂中文
（待填寫）

### 原始英文
List is empty. Search and add by level first.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-075｜管理員｜全站證書批次下載

- 文字類型：區塊說明
- 顯示位置：確認打包前的摘要說明。
- 程式來源：admin/cert_batch_site.php render_alert
- 語系 Key：cert_batch_summary_hint
- 共用位置：管理員｜場次證書批次下載
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
「有證書」＝ Moodle customcert 已核發或可領取。無證書者略過，不擋整批；確認後打包 zip。

### 修訂中文
（待填寫）

### 原始英文
"Has certificate" means Moodle customcert is issued or receivable. Missing certificates are skipped; the zip still downloads the rest.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-076｜管理員｜審核申請

- 文字類型：空狀態
- 顯示位置：進入單筆核准或駁回、且申請人沒有填備註時。
- 程式來源：admin/review.php，app_note_empty
- 語系 Key：app_note_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
申請人未填寫備註。

### 修訂中文
（待填寫）

### 原始英文
No note from the applicant.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-077｜管理員｜審核申請

- 文字類型：空狀態
- 顯示位置：申請列表在目前篩選下沒有資料時。
- 程式來源：admin/review.php
- 語系 Key：app_empty_list
- 共用位置：管理員｜管理儀表板
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
此篩選條件下尚無申請。

### 修訂中文
（待填寫）

### 原始英文
No applications in this filter.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-078｜管理員｜考場維護

- 文字類型：空狀態
- 顯示位置：考場表沒有資料時。
- 程式來源：admin/venues.php
- 語系 Key：venue_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
尚未建立考場。

### 修訂中文
（待填寫）

### 原始英文
No venues yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-079｜管理員｜講師等級授權與效期

- 文字類型：區塊說明
- 顯示位置：「認證講師效期」標題下方。
- 程式來源：admin/instructors.php
- 語系 Key：setting_instr_validity_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
自「取得證書日／Renew 日」（取較晚者）起算，各等級效期月數可不同。儲存後立即套用到所有講師。若開啟「授課自動延長」，最後授課日也會納入起算並即時重新判定有效／過期。

### 修訂中文
（待填寫）

### 原始英文
Counted from the later of certificate obtained / renew date. Months may differ by level and apply immediately. If “extend by teaching” is on, last taught date is also included and all instructors are re-evaluated live.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-080｜管理員｜講師等級授權與效期

- 文字類型：表單操作說明
- 顯示位置：「授課自動延長效期」勾選下方。
- 程式來源：admin/instructors.php，class form-text
- 語系 Key：setting_instr_extend_teaching_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
勾選後：以取得／Renew／最後授課日中較晚者起算效期，並立即追溯重算所有講師狀態。取消勾選則僅看取得／Renew 日。

### 修訂中文
（待填寫）

### 原始英文
When enabled: validity starts from the later of obtained / renew / last taught session, and all instructor statuses are re-evaluated immediately. When off, only obtained / renew dates count.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-081｜管理員｜講師等級授權與效期

- 文字類型：表單操作說明
- 顯示位置：每個等級「效期（月）」數字欄下方。初級、中級、高級重複同一句。
- 程式來源：admin/instructors.php
- 語系 Key：setting_instr_validity_months_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
正整數月數，預設 12。

### 修訂中文
（待填寫）

### 原始英文
Positive integer months; default 12.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-082｜管理員｜講師等級授權與效期

- 文字類型：區塊說明
- 顯示位置：「各講師等級授權」標題下方第一段。
- 程式來源：admin/instructors.php
- 語系 Key：instructor_levels_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
請為講師勾選可授課的檢定等級（初級／中級／高級可同時持有）。建立或申請場次時，只會顯示符合該場次等級的講師。採認結果會顯示於講師的「我的證書」。

### 修訂中文
（待填寫）

### 原始英文
Check levels each instructor may teach (basic / intermediate / advanced may all be held). Session forms only list instructors authorised for that level. Recognition appears on the instructor My certificates page.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-083｜管理員｜講師等級授權與效期

- 文字類型：區塊說明
- 顯示位置：上一則下面、效期膠囊列之前。
- 程式來源：admin/instructors.php
- 語系 Key：instructor_levels_validity_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前各等級效期設定（於「認證講師效期」調整）：

### 修訂中文
（待填寫）

### 原始英文
Current per-level validity (change under Instructor certificate validity):

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-084｜管理員｜講師等級授權與效期

- 文字類型：空狀態
- 顯示位置：沒有任何已被指派講師身分的使用者時。
- 程式來源：admin/instructors.php
- 語系 Key：instructor_levels_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前沒有可用的講師名單。請先在設定頁指派「講師身分角色」，並確認該角色已在系統層級指派給使用者。

### 修訂中文
（待填寫）

### 原始英文
No instructor list found. Assign Instructor roles in plugin settings and ensure those roles are assigned at system context.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-085｜管理員｜筆試術科設定

- 文字類型：區塊說明
- 顯示位置：頁面第一個面板最上方。
- 程式來源：admin/assess_components.php，class tm-cert-hint-info
- 語系 Key：assess_components_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
依等級新增筆試（測驗）與術科（手動分數，可多項、各自及格分與出缺席活動）。打分後系統立刻在該術科連動的出缺席寫〔參〕／〔缺〕。舊設定升級會複製成項目且不刪除。總通過＝所有「啟用」項目都通過。

### 修訂中文
（待填寫）

### 原始英文
Add quiz (written) and/or manual (practical) items per level — each practical can link its own attendance activity. On score save the plugin immediately writes Present/Absent there. Upgrade copies legacy settings into items without deleting them. Overall pass = all active items pass.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-086｜管理員｜筆試術科設定

- 文字類型：表單操作說明
- 顯示位置：上一則正下方。
- 程式來源：admin/assess_components.php
- 語系 Key：assess_att_per_comp_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
進階提示：同一個等級若有兩個術科，請分別選兩個出缺席活動；若誤連同一個活動，同一時段的〔參〕／〔缺〕會互相覆寫。

### 修訂中文
（待填寫）

### 原始英文
Tip: if a level has two practicals, map them to two different attendance activities. Mapping both to the same activity will overwrite Present/Absent on the same slot.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-087｜管理員｜筆試術科設定

- 文字類型：空狀態
- 顯示位置：某個等級還沒有評量項目時，該等級面板內。
- 程式來源：admin/assess_components.php
- 語系 Key：assess_empty_level
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此等級尚無評量項目。

### 修訂中文
（待填寫）

### 原始英文
No components for this level yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-088｜管理員｜舊帳姓名／編號遷移

- 文字類型：區塊說明
- 顯示位置：頁面主標題下方第一段（殼層副標是空的，這段在工作區）。
- 程式來源：admin/legacy_name_migrate.php，class aicc-panel__intro
- 語系 Key：legacy_migrate_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
舊帳常把「考生編號」填在姓、把「全名」填在名。這裡分兩步：先把編號存好，再把姓名拆開。登入帳號不會改。複姓只取第一個字當姓。

### 修訂中文
（待填寫）

### 原始英文
Older accounts often put the candidate ID in the last name field and the full name in the first name field. This tool has two steps: save the ID first, then split the name. Login username never changes. For compound surnames, only the first character is treated as the family name.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-089｜管理員｜舊帳姓名／編號遷移

- 文字類型：條件說明
- 顯示位置：摘要區。階段一已全部存完、可以做階段二時。
- 程式來源：admin/legacy_name_migrate.php render_alert
- 語系 Key：legacy_migrate_verify_ok
- 共用位置：無
- 動態參數或 Placeholder：{$a}
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
編號都存好了，可以做階段二（可改姓名：{$a} 筆）。有衝突的要手動處理，但不擋階段二。

### 修訂中文
（待填寫）

### 原始英文
All IDs are saved. You can run phase 2 ({$a} name(s) ready). Conflicts need a manual choice but do not block phase 2.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-090｜管理員｜舊帳姓名／編號遷移

- 文字類型：條件說明
- 顯示位置：摘要區。還有編號沒存完時。與上一則互斥。
- 程式來源：admin/legacy_name_migrate.php render_alert
- 語系 Key：legacy_migrate_verify_pending
- 共用位置：無
- 動態參數或 Placeholder：{$a}
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
還有 {$a} 筆編號還沒存，請先做階段一。

### 修訂中文
（待填寫）

### 原始英文
{$a} ID(s) still need saving. Finish phase 1 first.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-091｜管理員｜舊帳姓名／編號遷移

- 文字類型：區塊說明
- 顯示位置：摘要區常駐說明。
- 程式來源：admin/legacy_name_migrate.php render_alert
- 語系 Key：legacy_migrate_bound_explain
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
「編號已有」＝帳號或編號欄本來就有了，不會出現在「待存」裡，這是正常的。

### 修訂中文
（待填寫）

### 原始英文
“ID already set” means the account or ID field already has it, so it will not appear under “to save”. That is normal.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-092｜管理員｜舊帳姓名／編號遷移

- 文字類型：區塊說明
- 顯示位置：階段一面板標題下方。
- 程式來源：admin/legacy_name_migrate.php
- 語系 Key：legacy_migrate_phase1_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
把姓欄裡的 6 碼編號存進系統。姓名、登入帳號都不動。有重複或衝突的會列在下面，要你手動決定。可勾選要處理哪些。

### 修訂中文
（待填寫）

### 原始英文
Save the 6-digit ID from the last name field into the system. Name and login username stay unchanged. Duplicates or conflicts are listed below for you to decide. You can select which rows to process.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-093｜管理員｜舊帳姓名／編號遷移

- 文字類型：表單操作說明
- 顯示位置：「待存」名單標題下方。
- 程式來源：admin/legacy_name_migrate.php
- 語系 Key：legacy_migrate_ready_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
勾選要處理的（預設全選）。沒勾的這次不做，之後還能再處理。全部存完才能開階段二。

### 修訂中文
（待填寫）

### 原始英文
Check the rows to process (all selected by default). Unchecked rows are skipped this time and can be done later. Phase 2 opens only when every ID is saved.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-094｜管理員｜舊帳姓名／編號遷移

- 文字類型：空狀態
- 顯示位置：階段一沒有待存列時。
- 程式來源：admin/legacy_name_migrate.php
- 語系 Key：legacy_migrate_phase1_nothing
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
沒有待存的編號。

### 修訂中文
（待填寫）

### 原始英文
No IDs left to save.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-095｜管理員｜舊帳姓名／編號遷移

- 文字類型：區塊說明
- 顯示位置：「已綁定」摺疊區展開後、表格之前。
- 程式來源：admin/legacy_name_migrate.php
- 語系 Key：legacy_migrate_bound_list_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
點開可核對。這些不用再存一次。

### 修訂中文
（待填寫）

### 原始英文
Expand to review. These do not need saving again.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-096｜管理員｜舊帳姓名／編號遷移

- 文字類型：表單操作說明
- 顯示位置：有衝突列時，衝突名單標題下方。沒有衝突時不顯示。
- 程式來源：admin/legacy_name_migrate.php 約第 493 行
- 語系 Key：legacy_migrate_conflict_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
不會自動改。選一個做法，需要時填編號，再按「套用」。

### 修訂中文
（待填寫）

### 原始英文
Nothing is changed automatically. Pick an option, enter an ID if needed, then click Apply.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-097｜管理員｜舊帳姓名／編號遷移

- 文字類型：表單操作說明
- 顯示位置：每一列衝突處理表單底部。有衝突列時才出現。
- 程式來源：admin/legacy_name_migrate.php local_tm_certification_legacy_resolve_form()
- 語系 Key：legacy_migrate_resolve_pick_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
先選上面一項；選「指定編號」或「歸還」時一定要填編號。

### 修訂中文
（待填寫）

### 原始英文
Pick one option above. “Specified ID” and “return” require an ID.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-098｜管理員｜舊帳姓名／編號遷移

- 文字類型：空狀態
- 顯示位置：遷移表格沒有列時的占位句。
- 程式來源：admin/legacy_name_migrate.php local_tm_certification_legacy_table() 相關，legacy_migrate_empty_rows
- 語系 Key：legacy_migrate_empty_rows
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
（無資料）

### 修訂中文
（待填寫）

### 原始英文
(none)

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-099｜管理員｜舊帳姓名／編號遷移

- 文字類型：區塊說明
- 顯示位置：階段二標題下方。
- 程式來源：admin/legacy_name_migrate.php
- 語系 Key：legacy_migrate_phase2_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
只處理「姓欄還是編號、且編號已存好」的帳。名字欄第一個字當姓、後面當名。階段一做完才能用。可勾選。

### 修訂中文
（待填寫）

### 原始英文
Only accounts whose last name field is still an ID and whose candidate ID is already saved. First character of the given-name field becomes the family name; the rest becomes the given name. Available after phase 1. You can select which rows to process.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-100｜管理員｜舊帳姓名／編號遷移

- 文字類型：條件說明
- 顯示位置：階段二尚未解鎖時。
- 程式來源：admin/legacy_name_migrate.php render_alert
- 語系 Key：legacy_migrate_phase2_blocked
- 共用位置：無
- 動態參數或 Placeholder：{$a}
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
還有 {$a} 筆編號沒存完，請先做階段一。

### 修訂中文
（待填寫）

### 原始英文
{$a} ID(s) not saved yet. Finish phase 1 first.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-101｜管理員｜舊帳姓名／編號遷移

- 文字類型：空狀態
- 顯示位置：階段二已解鎖但沒有可改的姓名時。
- 程式來源：admin/legacy_name_migrate.php
- 語系 Key：legacy_migrate_phase2_nothing
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
沒有可改的姓名。

### 修訂中文
（待填寫）

### 原始英文
No names left to update.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-102｜管理員｜公開帳號查詢

- 文字類型：區塊說明
- 顯示位置：頁面工作區最上方常駐提示。
- 程式來源：admin/account_query.php render_alert
- 語系 Key：acctquery_privacy_banner
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
公開個資帳號查詢在適法／隱私審查通過前維持關閉。CAPTCHA 與頻率限制不能取代本人身分驗證。

### 修訂中文
（待填寫）

### 原始英文
Public PII account lookup stays OFF until legal/privacy review passes. CAPTCHA and rate limits are not a substitute for identity verification.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-103｜管理員｜公開帳號查詢

- 文字類型：條件說明
- 顯示位置：尚未勾選隱私確認時，上一則下面。
- 程式來源：admin/account_query.php
- 語系 Key：acctquery_privacy_ack_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
在勾選此確認並啟用總開關之前，公開查詢不會生效。

### 修訂中文
（待填寫）

### 原始英文
Public lookup remains ineffective until this acknowledgement and the master switch are both enabled.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-104｜管理員｜公開帳號查詢

- 文字類型：區塊說明
- 顯示位置：「可被查到的角色」標題下方。
- 程式來源：admin/account_query.php，class aicc-panel__intro
- 語系 Key：acctquery_roles_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
未勾選任何角色時，查詢不回傳帳號。此設定與身分證缺漏統計角色相互獨立。

### 修訂中文
（待填寫）

### 原始英文
If none are selected, lookup returns no accounts. Independent from national-ID gap-stat roles.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-105｜管理員｜身分證補登

- 文字類型：區塊說明
- 顯示位置：上傳面板最上方（殼層副標是空的）。
- 程式來源：admin/nationalid_backfill.php，class aicc-panel__intro
- 語系 Key：nationalid_backfill_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
為既有帳號補登身分證。系統優先以 Email 比對，再以完整姓名完全相同比對；不會建立帳號，也不會覆蓋既有不同身分證。

### 修訂中文
（待填寫）

### 原始英文
Upload existing-account National IDs. The system matches email first, then an exact full name. It never creates accounts or overwrites a different existing National ID.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-106｜管理員｜身分證補登

- 文字類型：表單操作說明
- 顯示位置：上一則下面、上傳標題之前。
- 程式來源：admin/nationalid_backfill.php render_alert
- 語系 Key：nationalid_backfill_format_note
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
CSV 一律支援。必要欄位：nationalid，以及 name 或 lastname＋firstname；email 選填。僅當本站具備 PhpSpreadsheet 時支援 XLSX。

### 修訂中文
（待填寫）

### 原始英文
CSV is always supported. Required columns: nationalid and either name or both lastname + firstname; email is optional. XLSX is accepted only when PhpSpreadsheet is available on this Moodle server.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-107｜管理員｜認證資料遷移匯入

- 文字類型：主標題下副標
- 顯示位置：頁首主標題下方。
- 程式來源：admin/migration_import.php open_shell()
- 語系 Key：mig_imp_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
上傳 Site A 認證資料遷移套件（.zip）、執行唯讀預覽（Dry-Run）、確認批次匯入、下載加密封存檔，或執行安全批次還原。

### 修訂中文
（待填寫）

### 原始英文
Upload a Site A certification migration package (.zip), run a read-only dry-run preview, confirm batch import, download encrypted archives, or perform a safe batch restore.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-108｜管理員｜認證資料遷移匯入

- 文字類型：條件說明
- 顯示位置：遷移執行被停用（退場模式）時的頁面說明。
- 程式來源：admin/migration_import.php，mig_imp_disabled_notice
- 語系 Key：mig_imp_disabled_notice
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
遷移執行已停用（退場模式）。上傳與匯入表單已隱藏，但匯入紀錄、加密封存下載與安全批次還原仍可正常使用。

### 修訂中文
（待填寫）

### 原始英文
Migration execution is disabled (decommissioning mode). Upload and import actions are hidden, while import history, encrypted archive downloads, and safe batch restore remain available.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-109｜管理員｜認證資料遷移匯入

- 文字類型：區塊說明
- 顯示位置：上傳區標題下方。
- 程式來源：admin/migration_import.php，class aicc-panel__intro
- 語系 Key：mig_imp_upload_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
選擇 Site A 匯出的遷移套件（.zip）。預覽為完全唯讀操作，不會變更資料庫。

### 修訂中文
（待填寫）

### 原始英文
Select a Site A migration package (.zip). The preview is strictly read-only and makes no changes to the database.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-110｜管理員｜認證資料遷移匯入

- 文字類型：條件說明
- 顯示位置：還原檢查全部通過時。
- 程式來源：admin/migration_import.php，mig_imp_restore_safe_notice
- 語系 Key：mig_imp_restore_safe_notice
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
所有匯入後完整性檢查皆已通過，可安全執行此批次還原。

### 修訂中文
（待填寫）

### 原始英文
All post-import integrity checks passed. This batch can be safely restored.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-111｜管理員｜認證資料遷移匯入

- 文字類型：空狀態
- 顯示位置：匯入紀錄區還沒有任何紀錄時。
- 程式來源：admin/migration_import.php
- 語系 Key：mig_imp_history_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前尚無任何資料遷移匯入紀錄。

### 修訂中文
（待填寫）

### 原始英文
No migration import batches have been recorded yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-112｜管理員｜孤兒資料清理

- 文字類型：主標題下副標
- 顯示位置：頁首主標題下方。
- 程式來源：admin/orphan_cleanup.php open_shell()
- 語系 Key：orphan_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
檢視並安全清理已刪除或遺失之 Moodle 帳號所遺留的認證孤兒資料。具備歷史紀錄保護的 C 類帳號將嚴格鎖定，絕不刪除。

### 修訂中文
（待填寫）

### 原始英文
Inspect and safely clean up orphan certification records belonging to deleted or missing Moodle users. Protected historical records (Category C) are strictly locked and never deleted.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-113｜管理員｜孤兒資料清理

- 文字類型：條件說明
- 顯示位置：檢視單筆且分類為 C 類保護時。
- 程式來源：admin/orphan_cleanup.php
- 語系 Key：orphan_inspect_protected_notice
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
C 類保護鎖定：此使用者具備測驗、成績、作業、出席、選課或認證歷史紀錄，准考證號與測驗清理功能已永久停用。

### 修訂中文
（待填寫）

### 原始英文
Category C Protection Lock: This user has historical quiz, grade, assignment, attendance, enrolment, or certification records. Candidate ID and quiz cleanup actions are permanently disabled.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-114｜管理員｜孤兒資料清理

- 文字類型：條件說明
- 顯示位置：檢視單筆且仍有未提交的進行中測驗時，該表上方。
- 程式來源：admin/orphan_cleanup.php
- 語系 Key：orphan_inspect_inprogress_notice
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
注意：清理此 B 類使用者時，系統將先呼叫 Moodle 原生 quiz_delete_attempt() 完整移除下方未提交進行中作答（含題庫引擎資料與附件），再釋放准考證號。

### 修訂中文
（待填寫）

### 原始英文
Notice: Cleaning this Category B user will invoke Moodle native quiz_delete_attempt() for each unsubmitted in-progress attempt listed below (removing Question Engine data and files cleanly) before releasing the candidate ID.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-115｜管理員｜孤兒資料清理

- 文字類型：條件說明
- 顯示位置：准考證清理區。使用者資料已不在帳號表、且屬於可手動確認的情況時。
- 程式來源：admin/orphan_cleanup.php
- 語系 Key：orphan_action_candidate_missing_warn
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
警告：此使用者在 {user} 資料表中完全不存在（hard-deleted／missing_user），預設為唯讀。請先人工確認此 A 類准考證號可安全釋放後再執行。

### 修訂中文
（待填寫）

### 原始英文
Warning: This user row does not exist in {user} (hard-deleted / missing_user). Missing users are view-only by default. Proceed only after manual verification that this Category A candidate ID can be safely released.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-116｜管理員｜孤兒資料清理

- 文字類型：條件說明
- 顯示位置：檢視單筆、但目前狀態沒有任何允許的清理動作時。
- 程式來源：admin/orphan_cleanup.php
- 語系 Key：orphan_action_none_available
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
此使用者在目前狀態下沒有任何允許執行的清理操作。

### 修訂中文
（待填寫）

### 原始英文
No cleanup actions are permitted for this user in its current state.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-117｜管理員｜孤兒資料清理

- 文字類型：空狀態
- 顯示位置：孤兒列表在目前篩選下沒有列時。
- 程式來源：admin/orphan_cleanup.php
- 語系 Key：orphan_list_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前篩選條件下沒有符合的孤兒紀錄。

### 修訂中文
（待填寫）

### 原始英文
No orphan records match the current filter.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-118｜管理員｜孤兒資料清理

- 文字類型：空狀態
- 顯示位置：稽核紀錄區還沒有紀錄時。
- 程式來源：admin/orphan_cleanup.php
- 語系 Key：orphan_logs_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
目前尚無任何孤兒清理稽核紀錄。

### 修訂中文
（待填寫）

### 原始英文
No orphan cleanup actions have been logged yet.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-119｜管理員｜設定中心

- 文字類型：主標題下副標
- 顯示位置：頁首主標題下方。
- 程式來源：admin/settings_center.php open_shell()
- 語系 Key：settings_center_subtitle
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
與 Moodle 原生設定共用同一套外掛設定資料

### 修訂中文
（待填寫）

### 原始英文
Plugin settings with shared storage for Moodle native admin pages

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-120｜管理員｜設定中心

- 文字類型：區塊說明
- 顯示位置：副標下方的常駐提示。
- 程式來源：admin/settings_center.php render_alert
- 語系 Key：settings_shared_storage_hint
- 共用位置：管理員｜Dashboard 顯示、管理員｜檢定等級對應課程、管理員｜邏輯身分與角色、管理員｜通知設定、管理員｜外掛版本
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
AICC 與 Moodle 網站管理共用同一組 local_tm_certification 設定鍵、驗證意圖與 site:config 權限，不另建第二套設定。

### 修訂中文
（待填寫）

### 原始英文
AICC and Moodle Site administration share the same local_tm_certification config keys, validation intent, and site:config permission. There is no second settings store.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-121｜管理員｜設定中心

- 文字類型：功能卡說明
- 顯示位置：「外觀」卡片標題下方。
- 程式來源：classes/settings_center_helper.php hub_cards()，settings_center.php 輸出 aicc-panel__intro
- 語系 Key：settings_card_appearance_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
字體、色彩、殼層版面與 Design System tokens（僅外掛作用域）。

### 修訂中文
（待填寫）

### 原始英文
Fonts, colors, shell layout, and Design System tokens (plugin-scoped).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-122｜管理員｜設定中心

- 文字類型：功能卡說明
- 顯示位置：「Dashboard 顯示」卡片標題下方。
- 程式來源：classes/settings_center_helper.php hub_cards()
- 語系 Key：settings_card_dashboard_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
啟用檢定儀表板與各角色視圖開關。

### 修訂中文
（待填寫）

### 原始英文
Enable the certification dashboard and role view switches.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-123｜管理員｜設定中心

- 文字類型：功能卡說明
- 顯示位置：「檢定等級對應課程」卡片標題下方。
- 程式來源：classes/settings_center_helper.php hub_cards()
- 語系 Key：settings_card_coursemap_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
將檢定等級與講師專區對應至 Moodle 課程。

### 修訂中文
（待填寫）

### 原始英文
Map certification levels and instructor area to Moodle courses.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-124｜管理員｜設定中心

- 文字類型：功能卡說明
- 顯示位置：「邏輯身分」卡片標題下方。
- 程式來源：classes/settings_center_helper.php hub_cards()
- 語系 Key：settings_card_roles_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
邏輯身分對應 Moodle 角色（高風險設定）。

### 修訂中文
（待填寫）

### 原始英文
Map logical identities to Moodle roles (high-impact).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-125｜管理員｜設定中心

- 文字類型：功能卡說明
- 顯示位置：「通知」卡片標題下方。
- 程式來源：classes/settings_center_helper.php hub_cards()
- 語系 Key：settings_card_notify_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
啟用或關閉檢定相關通知信。

### 修訂中文
（待填寫）

### 原始英文
Enable or disable certification notification emails.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-126｜管理員｜設定中心

- 文字類型：功能卡說明
- 顯示位置：「外掛版本」卡片標題下方。
- 程式來源：classes/settings_center_helper.php hub_cards()
- 語系 Key：settings_card_about_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
外掛版號、版本代碼與 Design System 基準。

### 修訂中文
（待填寫）

### 原始英文
Plugin release, version code, and Design System baseline.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-127｜管理員｜設定中心

- 文字類型：區塊說明
- 顯示位置：頁面底部「導覽整合」標題下方。
- 程式來源：admin/settings_center.php
- 語系 Key：settings_nav_integration_desc
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
Moodle 左欄／管理樹仍由 lib.php 與 admin_menu 登錄，結構保留；AICC 殼層新增設定分組，權限機制相同。

### 修訂中文
（待填寫）

### 原始英文
Moodle left drawer / admin tree entries remain registered via lib.php and admin_menu. Structure is preserved; AICC shell adds a Settings group that deep-links to the same capabilities.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-128｜管理員｜外觀設定

- 文字類型：主標題下副標
- 顯示位置：頁首主標題下方。
- 程式來源：admin/appearance.php open_shell()
- 語系 Key：appearance_page_intro
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
調整檢定外掛的品牌與版面。按「套用」後才會生效。

### 修訂中文
（待填寫）

### 原始英文
Adjust branding and layout for the certification plugin. Changes apply after you click Apply.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-129｜管理員｜外觀設定

- 文字類型：區塊說明
- 顯示位置：「證書縮圖」分頁面板最上方。
- 程式來源：admin/appearance.php
- 語系 Key：appearance_certs_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
於學員／講師儀表板顯示已核發證書縮圖。已符合領取資格但尚未核發者不會出現。

### 修訂中文
（待填寫）

### 原始英文
Show issued certificate thumbnails on the examinee and instructor dashboards. Receivable (not yet issued) certificates are never shown.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-130｜管理員｜外觀設定

- 文字類型：區塊說明
- 顯示位置：「登入頁」分頁最上方。
- 程式來源：admin/appearance.php
- 語系 Key：aicc_login_admin_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
升級後預設不接管登入。確認預覽無誤後再開啟；可隨時關閉並回到原生登入。

### 修訂中文
（待填寫）

### 原始英文
Custom login is off by default after upgrade. Enable only when the preview looks right. Disable anytime to restore the native Moodle login.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-131｜管理員｜外觀設定

- 文字類型：表單操作說明
- 顯示位置：登入頁標誌上傳欄下方。
- 程式來源：admin/appearance.php，class aicc-appearance-help
- 語系 Key：aicc_login_logo_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
PNG／JPG／GIF／WebP，最大 500 KB。僅影響登入頁，不會改儀表板。

### 修訂中文
（待填寫）

### 原始英文
PNG / JPG / GIF / WebP, max 500 KB. Login-only — does not change the dashboard.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-132｜管理員｜外觀設定

- 文字類型：表單操作說明
- 顯示位置：登入頁背景圖上傳欄下方。
- 程式來源：admin/appearance.php，class aicc-appearance-help
- 語系 Key：aicc_login_bg_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
PNG／JPG／GIF／WebP，最大 1.5 MB。遮罩可加深背景以利閱讀。

### 修訂中文
（待填寫）

### 原始英文
PNG / JPG / GIF / WebP, max 1.5 MB. Overlay darkens the image for readability.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-133｜管理員｜外觀設定

- 文字類型：表單操作說明
- 顯示位置：儀表板預覽區。與下一則同時寫進頁面，由分頁決定哪一句看得到。
- 程式來源：admin/appearance.php #aicc-appearance-preview-hint-dash
- 語系 Key：appearance_preview_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
編輯時即時更新預覽；按「確認套用」後才儲存。

### 修訂中文
（待填寫）

### 原始英文
Preview updates as you edit. Click Apply to save.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-134｜管理員｜外觀設定

- 文字類型：表單操作說明
- 顯示位置：登入預覽區。與上一則同時寫進頁面。
- 程式來源：admin/appearance.php #aicc-appearance-preview-hint-login
- 語系 Key：aicc_login_preview_hint
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
登入預覽會隨編輯更新；按「確認套用」後才套用到正式登入頁。此區不會真實登入。

### 修訂中文
（待填寫）

### 原始英文
Login preview updates as you edit. Apply to publish. No real sign-in in this pane.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-135｜管理員｜外觀設定

- 文字類型：區塊說明
- 顯示位置：外觀頁內嵌的登入預覽卡，預覽標題下方。不會出現在正式登入頁。
- 程式來源：admin/appearance.php 呼叫 login_view::render() 且 preview 為 true；classes/login_view.php
- 語系 Key：aicc_login_preview_sandbox
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。

### 原始中文
預覽模式：不會送出登入或查詢請求。

### 修訂中文
（待填寫）

### 原始英文
Preview only — no sign-in or lookup requests are sent.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-136｜管理員｜Dashboard 顯示

- 文字類型：區塊說明
- 顯示位置：頁面面板最上方，說明與 Moodle 原生設定共用同一組設定。
- 程式來源：admin/settings_dashboard.php settings_center_helper::render_shared_storage_banner()
- 語系 Key：settings_shared_storage_hint
- 共用位置：管理員｜設定中心、管理員｜檢定等級對應課程、管理員｜邏輯身分與角色、管理員｜通知設定、管理員｜外掛版本
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
AICC 與 Moodle 網站管理共用同一組 local_tm_certification 設定鍵、驗證意圖與 site:config 權限，不另建第二套設定。

### 修訂中文
（待填寫）

### 原始英文
AICC and Moodle Site administration share the same local_tm_certification config keys, validation intent, and site:config permission. There is no second settings store.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-137｜管理員｜Dashboard 顯示

- 文字類型：區塊說明
- 顯示位置：共用儲存提示下方、勾選項之前。
- 程式來源：admin/settings_dashboard.php，class aicc-panel__intro
- 語系 Key：setting_dashboard_where
- 共用位置：管理員｜Moodle 原生設定：Dashboard 顯示
- 動態參數或 Placeholder：<strong>、</strong>、<code>、</code>
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
完整檢定儀表板呈現於 Moodle<strong>網站首頁</strong>／<strong>我的首頁</strong>（Sidebar「檢定儀表板」亦導向網站首頁）。舊網址 <code>/local/tm_certification/index.php</code> 會轉往首頁。若仍看不到，請至「邏輯身分 ↔ Moodle 角色」指派角色，並清除快取。

### 修訂中文
（待填寫）

### 原始英文
The full certification dashboard appears on Moodle <strong>site home</strong> / <strong>My home</strong> (Sidebar “Certification dashboard” also opens site home). Legacy <code>/local/tm_certification/index.php</code> redirects there. If missing, map roles under Logical identity settings and purge caches.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-138｜管理員｜Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「啟用檢定儀表板」勾選下方。
- 程式來源：admin/settings_dashboard.php，class aicc-field-hint
- 語系 Key：setting_dashboard_enabled_desc
- 共用位置：管理員｜Moodle 原生設定：Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
關閉後，多數使用者看不到儀表板入口（管理者仍可進入外掛設定）。

### 修訂中文
（待填寫）

### 原始英文
When disabled, the dashboard block/entry is hidden for most users (managers can still open admin settings).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-139｜管理員｜Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「顯示管理儀表板視圖」勾選下方。
- 程式來源：admin/settings_dashboard.php，class aicc-field-hint
- 語系 Key：setting_dashboard_show_manage_desc
- 共用位置：管理員｜Moodle 原生設定：Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
允許具備管理／審核身分者看到管理儀表板。

### 修訂中文
（待填寫）

### 原始英文
Allow the management/approval dashboard shell for users with manage or approve identity.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-140｜管理員｜Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「顯示講師儀表板視圖」勾選下方。
- 程式來源：admin/settings_dashboard.php，class aicc-field-hint
- 語系 Key：setting_dashboard_show_instruct_desc
- 共用位置：管理員｜Moodle 原生設定：Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
允許講師儀表板。

### 修訂中文
（待填寫）

### 原始英文
Allow the instructor dashboard shell.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-141｜管理員｜Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「顯示學員儀表板視圖」勾選下方。
- 程式來源：admin/settings_dashboard.php，class aicc-field-hint
- 語系 Key：setting_dashboard_show_examinee_desc
- 共用位置：管理員｜Moodle 原生設定：Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
允許學員儀表板。

### 修訂中文
（待填寫）

### 原始英文
Allow the examinee dashboard shell.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-142｜管理員｜檢定等級對應課程

- 文字類型：區塊說明
- 顯示位置：頁面面板最上方，說明與 Moodle 原生設定共用同一組設定。
- 程式來源：admin/settings_coursemap.php render_shared_storage_banner()
- 語系 Key：settings_shared_storage_hint
- 共用位置：管理員｜設定中心、管理員｜Dashboard 顯示、管理員｜邏輯身分與角色、管理員｜通知設定、管理員｜外掛版本
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
AICC 與 Moodle 網站管理共用同一組 local_tm_certification 設定鍵、驗證意圖與 site:config 權限，不另建第二套設定。

### 修訂中文
（待填寫）

### 原始英文
AICC and Moodle Site administration share the same local_tm_certification config keys, validation intent, and site:config permission. There is no second settings store.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-143｜管理員｜檢定等級對應課程

- 文字類型：區塊說明
- 顯示位置：共用儲存提示下方。
- 程式來源：admin/settings_coursemap.php，class aicc-panel__intro
- 語系 Key：setting_coursemap_desc
- 共用位置：管理員｜Moodle 原生設定：檢定等級對應課程
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
建立場次時不再手動選 Moodle 課程，系統依檢定等級自動帶入此處對應。

### 修訂中文
（待填寫）

### 原始英文
Session creation no longer selects Moodle course manually. The system auto-links by certification level using this mapping.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-144｜管理員｜檢定等級對應課程

- 文字類型：表單操作說明
- 顯示位置：「認證講師專區 Moodle 課程」選單下方。
- 程式來源：admin/settings_coursemap.php，class aicc-field-hint
- 語系 Key：setting_coursemap_instructor_desc
- 共用位置：管理員｜Moodle 原生設定：檢定等級對應課程
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
選擇存放講師專屬檔案的 Moodle 課程。它不是檢定等級，也不能與任一等級課程相同；兩者重疊時無法儲存。未設定時，講師前台不顯示專屬資源入口。

### 修訂中文
（待填寫）

### 原始英文
Pick the Moodle course that holds instructor-only files. It is not a certification level, and it must not be the same course as a level mapping. Saving is rejected when the two overlap. Leave this unset to hide the instructor library.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-145｜管理員｜檢定等級對應課程

- 文字類型：區塊說明
- 顯示位置：「課程入口開通規則」標題下方。
- 程式來源：admin/settings_coursemap.php
- 語系 Key：setting_coursemap_access_desc
- 共用位置：管理員｜Moodle 原生設定：檢定等級對應課程
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
學員加入該等級場次名冊後開通對應課程；講師開通全部等級對應課程與認證講師專區。既有 Moodle 選課不批次清除（不溯及既往）。僅在離開該等級最後一筆有效名冊時，非講師才可能被移出該等級課程。自動隱藏對應課程功能已暫緩（尚有不在外掛名冊內但需進課的學員）。

### 修訂中文
（待填寫）

### 原始英文
Examinees unlock a level course when added to that level's session roster. Instructors unlock all mapped level courses plus the instructor zone. Existing Moodle enrolments are not bulk-removed (no retrospective purge). Leaving the last roster for a level may unenrol that level course for non-instructors only. Auto-hiding mapped courses is deferred (learners outside the plugin roster may still need access).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-146｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：頁面面板最上方，說明與 Moodle 原生設定共用同一組設定。
- 程式來源：admin/settings_roles.php render_shared_storage_banner()
- 語系 Key：settings_shared_storage_hint
- 共用位置：管理員｜設定中心、管理員｜Dashboard 顯示、管理員｜檢定等級對應課程、管理員｜通知設定、管理員｜外掛版本
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
AICC 與 Moodle 網站管理共用同一組 local_tm_certification 設定鍵、驗證意圖與 site:config 權限，不另建第二套設定。

### 修訂中文
（待填寫）

### 原始英文
AICC and Moodle Site administration share the same local_tm_certification config keys, validation intent, and site:config permission. There is no second settings store.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-147｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：共用儲存提示下方。
- 程式來源：admin/settings_roles.php render_alert
- 語系 Key：setting_roles_intro
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
將站台上的 Moodle 角色對應到邏輯身分。請勿在程式寫死角色短名——在此調整對應即可。使用者若已具備對應 capability，亦視為擁有該身分。

### 修訂中文
（待填寫）

### 原始英文
Map Moodle roles to logical identities. Do not hard-code role shortnames in code ? change mappings here. Users also gain access if they already have the matching capability.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-148｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：「管理身分角色」標題下方。
- 程式來源：admin/settings_roles.php，class aicc-panel__intro
- 語系 Key：setting_roles_manage_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
視為檢定管理者的角色（設定、手動開課等）。

### 修訂中文
（待填寫）

### 原始英文
Roles treated as certification managers (settings, direct session create).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-149｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：「審核身分角色」標題下方。
- 程式來源：admin/settings_roles.php
- 語系 Key：setting_roles_approve_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
可審核開課申請的角色（管理者永遠可審核）。

### 修訂中文
（待填寫）

### 原始英文
Roles that may approve course applications (managers always may).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-150｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：「講師身分角色」標題下方。
- 程式來源：admin/settings_roles.php
- 語系 Key：setting_roles_instruct_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
視為檢定講師的角色。

### 修訂中文
（待填寫）

### 原始英文
Roles treated as certification instructors.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-151｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：「學員身分角色」標題下方。
- 程式來源：admin/settings_roles.php
- 語系 Key：setting_roles_examinee_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
視為檢定學員的角色。

### 修訂中文
（待填寫）

### 原始英文
Roles treated as certification examinees/students.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-152｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：身分證缺漏統計角色標題下方。
- 程式來源：admin/settings_roles.php
- 語系 Key：setting_nationalid_gap_roles_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
納入身分證完整度統計的角色。未設定時沿用已設定的學員身分角色。

### 修訂中文
（待填寫）

### 原始英文
Roles included in National ID completeness statistics. If not set, the configured examinee roles are used.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-153｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：「額外可開啟儀表板的角色」標題下方。
- 程式來源：admin/settings_roles.php
- 語系 Key：setting_roles_view_dashboard_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
除上述身分外，額外允許開啟儀表板入口的角色（選用）。

### 修訂中文
（待填寫）

### 原始英文
Optional additional roles allowed to open the dashboard entry (in addition to the identities above).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-154｜管理員｜邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：「加入檢定名冊時自動指派的學員角色」標題下方。
- 程式來源：admin/settings_roles.php
- 語系 Key：setting_auto_role_examinee_desc
- 共用位置：管理員｜Moodle 原生設定：邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
講師／管理員手動或批次將學員加入場次時（含新建帳、補發編號、既有編號），自動在系統層級「加上」此 Moodle 角色；不會移除使用者原有角色。選「不自動指派」則略過。

### 修訂中文
（待填寫）

### 原始英文
When an instructor/manager adds an examinee to a session (new account, issue ID, or keep ID), automatically assign this Moodle role at system context. Existing roles are kept. Choose none to skip auto-assign.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-155｜管理員｜通知設定

- 文字類型：區塊說明
- 顯示位置：頁面面板最上方，說明與 Moodle 原生設定共用同一組設定。
- 程式來源：admin/settings_notify.php render_shared_storage_banner()
- 語系 Key：settings_shared_storage_hint
- 共用位置：管理員｜設定中心、管理員｜Dashboard 顯示、管理員｜檢定等級對應課程、管理員｜邏輯身分與角色、管理員｜外掛版本
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
AICC 與 Moodle 網站管理共用同一組 local_tm_certification 設定鍵、驗證意圖與 site:config 權限，不另建第二套設定。

### 修訂中文
（待填寫）

### 原始英文
AICC and Moodle Site administration share the same local_tm_certification config keys, validation intent, and site:config permission. There is no second settings store.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-156｜管理員｜通知設定

- 文字類型：區塊說明
- 顯示位置：共用儲存提示下方。
- 程式來源：admin/settings_notify.php，class aicc-panel__intro
- 語系 Key：setting_notify_desc
- 共用位置：管理員｜Moodle 原生設定：通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
以 Moodle 郵件寄出。寄信失敗不阻斷審核、建帳或存成績。名單移除並刪除帳號時不寄信。

### 修訂中文
（待填寫）

### 原始英文
Sent via Moodle email. Delivery failures never block approve, enrol, or score save. No email is sent when a roster removal also deletes the account.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-157｜管理員｜通知設定

- 文字類型：表單操作說明
- 顯示位置：「啟用通知」勾選下方。
- 程式來源：admin/settings_notify.php，class aicc-field-hint
- 語系 Key：setting_notify_enabled_desc
- 共用位置：管理員｜Moodle 原生設定：通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
關閉後，下列各項皆不寄信。

### 修訂中文
（待填寫）

### 原始英文
When off, none of the events below send email.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-158｜管理員｜通知設定

- 文字類型：表單操作說明
- 顯示位置：開課審核通知勾選下方。
- 程式來源：admin/settings_notify.php
- 語系 Key：setting_notify_app_review_desc
- 共用位置：管理員｜Moodle 原生設定：通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
核准：通知原申請者；若開課講師不同人，另通知講師（指派）。駁回：只通知申請者。

### 修訂中文
（待填寫）

### 原始英文
Approve: notify the applicant; if the assigned instructor is different, also notify the instructor. Reject: notify the applicant only.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-159｜管理員｜通知設定

- 文字類型：表單操作說明
- 顯示位置：新帳號通知勾選下方。
- 程式來源：admin/settings_notify.php
- 語系 Key：setting_notify_new_account_desc
- 共用位置：管理員｜Moodle 原生設定：通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
新建立帳號時寄送帳號、預設密碼與場次資訊。

### 修訂中文
（待填寫）

### 原始英文
When a new account is created, email username, default password, and session info.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-160｜管理員｜通知設定

- 文字類型：表單操作說明
- 顯示位置：既有帳號加入場次通知勾選下方。
- 程式來源：admin/settings_notify.php
- 語系 Key：setting_notify_enrol_existing_desc
- 共用位置：管理員｜Moodle 原生設定：通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
預設關閉。開啟後，將既有帳號加入場次時也寄通知。

### 修訂中文
（待填寫）

### 原始英文
Off by default. When on, also email when an existing account is added to a session.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-161｜管理員｜外掛版本

- 文字類型：區塊說明
- 顯示位置：頁面面板最上方，說明與 Moodle 原生設定共用同一組設定。
- 程式來源：admin/settings_about.php render_shared_storage_banner()
- 語系 Key：settings_shared_storage_hint
- 共用位置：管理員｜設定中心、管理員｜Dashboard 顯示、管理員｜檢定等級對應課程、管理員｜邏輯身分與角色、管理員｜通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
AICC 與 Moodle 網站管理共用同一組 local_tm_certification 設定鍵、驗證意圖與 site:config 權限，不另建第二套設定。

### 修訂中文
（待填寫）

### 原始英文
AICC and Moodle Site administration share the same local_tm_certification config keys, validation intent, and site:config permission. There is no second settings store.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-162｜管理員｜外掛版本

- 文字類型：區塊說明
- 顯示位置：「已安裝版本」標題下方。
- 程式來源：admin/settings_about.php
- 語系 Key：setting_plugin_version_desc
- 共用位置：管理員｜Moodle 原生設定：外掛版本
- 動態參數或 Placeholder：{$a}、<strong>、</strong>
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
目前 local_tm_certification 版本：<strong>{$a}</strong>

### 修訂中文
（待填寫）

### 原始英文
Current local_tm_certification release: <strong>{$a}</strong>

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-163｜管理員｜Moodle 原生設定：Dashboard 顯示

- 文字類型：區塊說明
- 顯示位置：網站管理該區段標題下的說明。AICC 殼層另有同一句，見共用位置。
- 程式來源：settings.php admin_setting_heading，setting_dashboard_where
- 語系 Key：setting_dashboard_where
- 共用位置：管理員｜Dashboard 顯示
- 動態參數或 Placeholder：<strong>、</strong>、<code>、</code>
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
完整檢定儀表板呈現於 Moodle<strong>網站首頁</strong>／<strong>我的首頁</strong>（Sidebar「檢定儀表板」亦導向網站首頁）。舊網址 <code>/local/tm_certification/index.php</code> 會轉往首頁。若仍看不到，請至「邏輯身分 ↔ Moodle 角色」指派角色，並清除快取。

### 修訂中文
（待填寫）

### 原始英文
The full certification dashboard appears on Moodle <strong>site home</strong> / <strong>My home</strong> (Sidebar “Certification dashboard” also opens site home). Legacy <code>/local/tm_certification/index.php</code> redirects there. If missing, map roles under Logical identity settings and purge caches.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-164｜管理員｜Moodle 原生設定：Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「啟用檢定儀表板」設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_dashboard_enabled_desc
- 共用位置：管理員｜Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
關閉後，多數使用者看不到儀表板入口（管理者仍可進入外掛設定）。

### 修訂中文
（待填寫）

### 原始英文
When disabled, the dashboard block/entry is hidden for most users (managers can still open admin settings).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-165｜管理員｜Moodle 原生設定：Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「顯示管理儀表板視圖」設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_dashboard_show_manage_desc
- 共用位置：管理員｜Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
允許具備管理／審核身分者看到管理儀表板。

### 修訂中文
（待填寫）

### 原始英文
Allow the management/approval dashboard shell for users with manage or approve identity.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-166｜管理員｜Moodle 原生設定：Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「顯示講師儀表板視圖」設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_dashboard_show_instruct_desc
- 共用位置：管理員｜Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
允許講師儀表板。

### 修訂中文
（待填寫）

### 原始英文
Allow the instructor dashboard shell.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-167｜管理員｜Moodle 原生設定：Dashboard 顯示

- 文字類型：表單操作說明
- 顯示位置：「顯示學員儀表板視圖」設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_dashboard_show_examinee_desc
- 共用位置：管理員｜Dashboard 顯示
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
允許學員儀表板。

### 修訂中文
（待填寫）

### 原始英文
Allow the examinee dashboard shell.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-168｜管理員｜Moodle 原生設定：檢定等級對應課程

- 文字類型：區塊說明
- 顯示位置：區段標題下的說明。
- 程式來源：settings.php admin_setting_heading
- 語系 Key：setting_coursemap_desc
- 共用位置：管理員｜檢定等級對應課程
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
建立場次時不再手動選 Moodle 課程，系統依檢定等級自動帶入此處對應。

### 修訂中文
（待填寫）

### 原始英文
Session creation no longer selects Moodle course manually. The system auto-links by certification level using this mapping.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-169｜管理員｜Moodle 原生設定：檢定等級對應課程

- 文字類型：表單操作說明
- 顯示位置：講師專區課程設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_coursemap_instructor_desc
- 共用位置：管理員｜檢定等級對應課程
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
選擇存放講師專屬檔案的 Moodle 課程。它不是檢定等級，也不能與任一等級課程相同；兩者重疊時無法儲存。未設定時，講師前台不顯示專屬資源入口。

### 修訂中文
（待填寫）

### 原始英文
Pick the Moodle course that holds instructor-only files. It is not a certification level, and it must not be the same course as a level mapping. Saving is rejected when the two overlap. Leave this unset to hide the instructor library.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-170｜管理員｜Moodle 原生設定：檢定等級對應課程

- 文字類型：區塊說明
- 顯示位置：「課程入口開通規則」標題下的說明。
- 程式來源：settings.php
- 語系 Key：setting_coursemap_access_desc
- 共用位置：管理員｜檢定等級對應課程
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
學員加入該等級場次名冊後開通對應課程；講師開通全部等級對應課程與認證講師專區。既有 Moodle 選課不批次清除（不溯及既往）。僅在離開該等級最後一筆有效名冊時，非講師才可能被移出該等級課程。自動隱藏對應課程功能已暫緩（尚有不在外掛名冊內但需進課的學員）。

### 修訂中文
（待填寫）

### 原始英文
Examinees unlock a level course when added to that level's session roster. Instructors unlock all mapped level courses plus the instructor zone. Existing Moodle enrolments are not bulk-removed (no retrospective purge). Leaving the last roster for a level may unenrol that level course for non-instructors only. Auto-hiding mapped courses is deferred (learners outside the plugin roster may still need access).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-171｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：區塊說明
- 顯示位置：區段標題下的說明。
- 程式來源：settings.php admin_setting_heading
- 語系 Key：setting_roles_intro
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
將站台上的 Moodle 角色對應到邏輯身分。請勿在程式寫死角色短名——在此調整對應即可。使用者若已具備對應 capability，亦視為擁有該身分。

### 修訂中文
（待填寫）

### 原始英文
Map Moodle roles to logical identities. Do not hard-code role shortnames in code ? change mappings here. Users also gain access if they already have the matching capability.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-172｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：管理身分角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_roles_manage_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
視為檢定管理者的角色（設定、手動開課等）。

### 修訂中文
（待填寫）

### 原始英文
Roles treated as certification managers (settings, direct session create).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-173｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：審核身分角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_roles_approve_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
可審核開課申請的角色（管理者永遠可審核）。

### 修訂中文
（待填寫）

### 原始英文
Roles that may approve course applications (managers always may).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-174｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：講師身分角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_roles_instruct_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
視為檢定講師的角色。

### 修訂中文
（待填寫）

### 原始英文
Roles treated as certification instructors.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-175｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：學員身分角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_roles_examinee_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
視為檢定學員的角色。

### 修訂中文
（待填寫）

### 原始英文
Roles treated as certification examinees/students.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-176｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：身分證缺漏統計角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_nationalid_gap_roles_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
納入身分證完整度統計的角色。未設定時沿用已設定的學員身分角色。

### 修訂中文
（待填寫）

### 原始英文
Roles included in National ID completeness statistics. If not set, the configured examinee roles are used.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-177｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：額外可開啟儀表板的角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_roles_view_dashboard_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
除上述身分外，額外允許開啟儀表板入口的角色（選用）。

### 修訂中文
（待填寫）

### 原始英文
Optional additional roles allowed to open the dashboard entry (in addition to the identities above).

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-178｜管理員｜Moodle 原生設定：邏輯身分與角色

- 文字類型：表單操作說明
- 顯示位置：自動指派學員角色設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_auto_role_examinee_desc
- 共用位置：管理員｜邏輯身分與角色
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
講師／管理員手動或批次將學員加入場次時（含新建帳、補發編號、既有編號），自動在系統層級「加上」此 Moodle 角色；不會移除使用者原有角色。選「不自動指派」則略過。

### 修訂中文
（待填寫）

### 原始英文
When an instructor/manager adds an examinee to a session (new account, issue ID, or keep ID), automatically assign this Moodle role at system context. Existing roles are kept. Choose none to skip auto-assign.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-179｜管理員｜Moodle 原生設定：通知設定

- 文字類型：區塊說明
- 顯示位置：區段標題下的說明。
- 程式來源：settings.php admin_setting_heading
- 語系 Key：setting_notify_desc
- 共用位置：管理員｜通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
以 Moodle 郵件寄出。寄信失敗不阻斷審核、建帳或存成績。名單移除並刪除帳號時不寄信。

### 修訂中文
（待填寫）

### 原始英文
Sent via Moodle email. Delivery failures never block approve, enrol, or score save. No email is sent when a roster removal also deletes the account.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-180｜管理員｜Moodle 原生設定：通知設定

- 文字類型：表單操作說明
- 顯示位置：啟用通知設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_notify_enabled_desc
- 共用位置：管理員｜通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
關閉後，下列各項皆不寄信。

### 修訂中文
（待填寫）

### 原始英文
When off, none of the events below send email.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-181｜管理員｜Moodle 原生設定：通知設定

- 文字類型：表單操作說明
- 顯示位置：開課審核通知設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_notify_app_review_desc
- 共用位置：管理員｜通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
核准：通知原申請者；若開課講師不同人，另通知講師（指派）。駁回：只通知申請者。

### 修訂中文
（待填寫）

### 原始英文
Approve: notify the applicant; if the assigned instructor is different, also notify the instructor. Reject: notify the applicant only.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-182｜管理員｜Moodle 原生設定：通知設定

- 文字類型：表單操作說明
- 顯示位置：新帳號通知設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_notify_new_account_desc
- 共用位置：管理員｜通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
新建立帳號時寄送帳號、預設密碼與場次資訊。

### 修訂中文
（待填寫）

### 原始英文
When a new account is created, email username, default password, and session info.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-183｜管理員｜Moodle 原生設定：通知設定

- 文字類型：表單操作說明
- 顯示位置：既有帳號加入場次通知設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_notify_enrol_existing_desc
- 共用位置：管理員｜通知設定
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
預設關閉。開啟後，將既有帳號加入場次時也寄通知。

### 修訂中文
（待填寫）

### 原始英文
Off by default. When on, also email when an existing account is added to a session.

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）

## UI-184｜管理員｜Moodle 原生設定：外掛版本

- 文字類型：區塊說明
- 顯示位置：「已安裝版本」設定項說明。
- 程式來源：settings.php
- 語系 Key：setting_plugin_version_desc
- 共用位置：管理員｜外掛版本
- 動態參數或 Placeholder：{$a}、<strong>、</strong>
- 修改限制：可改外掛語系（lang/zh_tw、lang/en；zh_cn 有同鍵）。不要改 theme 或 Moodle core。此鍵也用在其他畫面，改文案會一起變（見共用位置）。

### 原始中文
目前 local_tm_certification 版本：<strong>{$a}</strong>

### 修訂中文
（待填寫）

### 原始英文
Current local_tm_certification release: <strong>{$a}</strong>

### 修訂英文
（待填寫）

### 處理方式
（待確認：修改／保留／移除）
