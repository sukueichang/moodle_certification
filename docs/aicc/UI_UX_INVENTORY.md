# AICC UI/UX 全站盤點（設計基準鎖定）

使用者可見文案與 UI/UX Review 遵循 [`UI_COPY_GUIDELINES.md`](UI_COPY_GUIDELINES.md)。文案品質審查須獨立列入驗收回報。

| 欄位 | 內容 |
|------|------|
| 文件狀態 | **規格已鎖定；P1＋P2 開發中／見 UI_UX_TRACKING.md** |
| 盤點基準程式 | 分支 `feature/aicc-dashboard-ui-preview`／Commit `b7e6339` |
| 設計基準 UI | Dashboard Preview **V2**（`0.13.8-AICC`／`2026120803`） |
| 基準 ZIP | `dist/aicc/local_tm_certification_AICC_dashboard-preview-V2_v0.13.8-AICC_20261208.zip` |
| 盤點日期 | 2026-12-08 |
| 範圍聲明 | **僅盤點與規劃**；本文件產出時不改其他頁面 UI、不改業務邏輯、不併 `aicc/main`、不部署 |

---

## 0. 設計基準與備份確認

Owner 已接受目前 Dashboard 整體視覺（工業科技風、深色框架＋淺灰工作區、TM 藍綠、Noto Sans TC／Geist）。後續全站改版應以此為準，**不得倒退為 Moodle 白底區塊風**。

| 項目 | 狀態 |
|------|------|
| 本地分支 | `feature/aicc-dashboard-ui-preview` @ `b7e6339` |
| 遠端備份 | `origin/feature/aicc-dashboard-ui-preview` 與本地 **同 SHA** |
| V1 commits | 保留：`e9bf3a7` → `532e7a9` |
| V2 commit | `b7e6339` feat(aicc): Dashboard UI preview V2… |
| V1／V2 測試 ZIP | 均保留於 `dist/aicc/`，互不覆蓋 |

### 0.1 Dashboard 雙入口關聯（基準實作）

| 入口 | 程式路徑 | 說明 |
|------|----------|------|
| Moodle 首頁／我的首頁嵌入 | `lib.php` → `dashboard_helper::render_home_panel()` | 登入後第一眼 |
| 完整 Dashboard | `index.php` | 完整工作區 |
| 共用殼層 | `render_shell_nav()`、`styles_dashboard.css`、critical inline CSS、`javascript/dashboard_shell.js` | 同一套 AICC shell |

---

## 1. 數量總覽

| 類別 | 數量 | 說明 |
|------|------|------|
| **獨立可瀏覽 UI 頁面** | **20** | 外掛自有 PHP 頁（含 Dashboard；不含純下載／API） |
| **Moodle 設定頁（原生 chrome）** | **5＋橋接頁** | `settings.php` 登錄的 admin_settingpage／redirect bridge |
| **明顯子介面／流程面** | **約 18** | 同頁內 tab、預覽確認、刪除確認、多階段工具等 |
| **純端點（非畫面）** | **10＋** | 匯出、下載、QR PNG、`api/v1/*`、AJAX 檢查 |
| **盤點表列項（下表編號）** | **38** | 頁面＋子介面＋整合區＋共用層 |

> **建議改版時以「20 個外掛頁面」為主範圍**；設定頁優先套 Design Token／外觀後台，不一定重做 Moodle 設定表單 chrome。

---

## 2. UI 盤點總表

優先級：`P0` 對齊基準殼（高曝光）／`P1` 高頻營運／教學／考生路徑／`P2` 管理工具／設定／`P3` 低頻或可延後／`—` 不建議本專案改 UI。

| 編號 | 頁面名稱 | 使用角色 | 程式路徑 | 現有功能 | 建議改版內容 | 優先級 |
|------|----------|----------|----------|----------|--------------|--------|
| U01 | Dashboard（完整） | Admin／講師／學員 | `index.php` | 角色動態工作區：KPI、待審、場次列、考試／成績入口 | **已為基準 V2**；後續只微調／抽 Design System | P0（基準） |
| U02 | Dashboard（首頁嵌入） | Admin／講師／學員 | `lib.php` + `dashboard_helper::render_home_panel()` | 與 U01 同殼精簡版，注入 Moodle 首頁／My home | 維持與 U01 視覺一致；避免再分叉兩套 markup | P0（基準） |
| U03 | 申請開課 | 講師（＋manage） | `apply.php` | moodleform 選等級／場次／備註送審 | 套 shell／表單控件／按鈕／錯誤 notification 樣式 | P1 |
| U04 | 我的證書 | 學員／講師 | `my_certificates.php` | 證書列表 `generaltable`、下載連結 | 改 AICC 表格卡、空狀態、頁首；去 `generaltable` 感 | P1 |
| U05 | 檢定成績 | 學員 | `my_result.php` | 場次摘要＋筆試／術科／總結果＋證書下載 | 沿用既有 result-card，對齊 V2 字級／色票／按鈕 | P1 |
| U06 | QR 報到結果 | 學員（掃碼） | `checkin.php` | 成功／失敗／非名冊／已結束等狀態卡 | 強化狀態色與空／錯狀態視覺；手機可讀性 | P1 |
| U07 | 檢定場次列表 | Admin／審核 | `admin/sessions.php` | 列表、新增、結束／管理操作 | 頁首＋列表卡／狀態 pill／操作鈕對齊 shell | P1 |
| U08 | 新增／編輯場次 | Admin | `admin/edit_session.php` | moodleform（等級、時間、考場、講師等） | 表單版型、欄位分組、主次按鈕 | P1 |
| U09 | 開課申請審核 | Admin／審核 | `admin/review.php` | 待審列表、核准／駁回、通知 | 審核列／確認語氣／空狀態；操作鈕工業風 | P1 |
| U10 | 考場維護 | Admin | `admin/venues.php` | 新增表單＋列表＋刪除確認 | 表單＋表格＋危險操作確認樣式 | P2 |
| U11 | 講師等級授權與效期 | Admin | `admin/instructors.php` | 等級勾選、效期設定、空狀態 warning | 雙區塊表單、狀態徽章、儲存回饋 | P2 |
| U12 | 筆試術科設定 | Admin | `admin/assess_components.php` | 評量項目 CRUD、出缺席連結、停用 | 複雜設定頁資訊層級／提示條／列表 | P2 |
| U13 | 新增學員（單筆） | Admin／審核／講師 | `admin/enrol.php`（single 模式） | 單筆表單加學員 | 與批次同頁分 tab；控件對齊 Design System | P1 |
| U14 | 批次匯入學員（預覽／確認） | Admin／審核／講師 | `admin/enrol.php`（batch＋preview） | CSV／表單預覽、確認寫入、摘要盒 | **關鍵多步驟 UX**：預覽表、阻斷列、確認 CTA | P1 |
| U15 | 場次名冊 | Admin／審核／講師 | `admin/roster.php` | 名冊表、匯出、移除、國籍身分證欄等 | 高密度表＋操作列；對齊 V2 表格規範 | P1 |
| U16 | 名冊移除確認 | Admin／審核／講師 | `admin/roster.php`（remove confirm） | 多則 notification 說明刪帳／釋號／還原密碼後確認 | 改專用確認面板（非一串 alert） | P1 |
| U17 | 術科成績輸入 | Admin／審核／講師 | `admin/practical_scores.php` | 分數表、儲存、出缺席提示 | 分數輸入控件、列狀態色、儲存列 | P1 |
| U18 | 點名 QR | Admin／審核／講師 | `admin/rollcall_qr.php` | QR 圖、規則提示、重新產生 | QR 佈局已有；對齊殼層與按鈕 | P2 |
| U19 | 場次證書批次下載 | Admin／審核／講師 | `admin/cert_batch.php` | 搜尋／勾選／打包下載 | 搜尋列＋表＋批次 CTA | P2 |
| U20 | 全站證書批次下載 | 具批次權限者 | `admin/cert_batch_site.php` | 跨場次搜尋下載 | 同 U19；強調權限與空結果 | P2 |
| U21 | 舊帳姓名／編號遷移 | Admin | `admin/legacy_name_migrate.php` | 兩階段驗證／執行、大量 notification | 步驟指示器、危險操作確認、結果報告表 | P3 |
| U22 | 帳號查詢管理（後台開關） | 站台設定者 | `admin/account_query.php` | 公開查詢總開關、隱私 ack、速率等 | 設定表單工業風；與 Theme 登入查詢分離說明 | P2 |
| U23 | 身分證補登工具 | Admin | `admin/nationalid_backfill.php` | 匯出缺漏、上傳、預覽、確認寫入 | 多步驟精靈：上傳→預覽→確認 | P2 |
| U24 | Dashboard 顯示設定 | 站台設定者 | `admin/settings.php?section=local_tm_certification_dashboard` | 啟用儀表板、各角色視圖開關 | Moodle 設定 chrome 為主；可加外觀後台入口說明 | P2 |
| U25 | 等級對應課程設定 | 站台設定者 | `…_coursemap` | 等級→課程、講師專區 | 同上；長表單可讀性 | P3 |
| U26 | 邏輯身分↔角色設定 | 站台設定者 | `…_roles` | 角色對應、自動指派學員角色 | 高風險設定；強化說明與預覽 | P2 |
| U27 | 通知設定 | 站台設定者 | `…_notify` | 各類通知開關 | 輕量對齊 | P3 |
| U28 | 外掛版本／關於 | 站台設定者 | `…_about` | 版本資訊 | 顯示基準 UI 版號／Design System 連結即可 | P3 |
| U29 | Moodle 左欄／設定樹「檢定管理」 | 依權限 | `lib.php` extend_navigation／settings_navigation + `admin_menu` | 導覽登錄 | **結構保留**；視覺跟隨 Theme／Moodle，或未來嵌 AICC 捷徑列 | P3 |
| U30 | 共用樣式（舊） | 全角色 | `styles.css` | 全外掛 `.tm-cert-*`（表、pill、結果頁、QR 等） | 收斂進 Design Tokens；與 `styles_dashboard.css` 統一 | P0 |
| U31 | Dashboard 專用樣式／JS | Dashboard | `styles_dashboard.css`、`javascript/dashboard_shell.js` | V2 shell | 抽取為全站 Design System 來源 | P0 |
| U32 | 錯誤／通知（Moodle `$OUTPUT->notification`） | 全角色 | 各頁散落 | success／warning／error／info | 統一 toast／inline alert 元件樣式（仍可用 Moodle API） | P1 |
| U33 | 空狀態 | 多頁 | `dashboard_helper::render_empty_state`＋各頁自寫 empty | Dashboard 已有；他頁多為文字／虛線框 | 全站改用同一 empty 元件 | P1 |
| U34 | 確認／破壞性操作 | Admin 等 | roster 移除、venue 刪除、assess 停用、migrate、backfill confirm | 多為 query+sesskey 或 notification 堆疊 | 統一 Confirm Dialog 模式（二次確認＋後端驗證） | P1 |
| U35 | 表格元件 | 多頁 | `html_table`／手寫 `tm-cert-data`／`generaltable` | 名冊、審核、證書、分數 | 統一 Data Table：表頭、列高、操作欄、RWD | P1 |
| U36 | 表單元件 | 多頁 | moodleform 為主 | 套用 Moodle 預設 mform | 外層殼＋按鈕／hint／錯誤對齊；避免重寫核心 mform JS | P1 |
| U37 | 登入／帳號查詢／密碼復原 UI | 訪客 | **Grok Theme** + `api/v1/*` | Theme 呼叫外掛 API | **Cursor 不改 Theme UI**；只維持 API／契約 | — |
| U38 | Moodle 原生頁（課程、成績簿、使用者、站台管理總覽等） | 全站 | Moodle core／其他外掛 | 非本外掛畫面 | **不修改 Moodle 核心**；僅文件提醒整合點 | — |

### 2.1 非畫面端點（列入整合，不計「頁面改版」）

| 路徑 | 用途 | 改版建議 |
|------|------|----------|
| `admin/roster_export.php` | 名冊 CSV | 無 UI；下載後提示可在父頁 |
| `admin/cert_download.php` | 單本證書下載 | 無 UI |
| `admin/rollcall_qr_png.php` | QR 圖檔 | 無 UI |
| `batch_template.php`／`admin/batch_template.php` | 批次範本下載 | 無 UI |
| `check_candidateid.php` | 編號檢查 | AJAX／工具，非完整頁 |
| `api/v1/status.php` 等 | 公開 API | Theme 使用；Cursor 維持契約 |

---

## 3. 可抽取為共用 Design System 的元件

以 Dashboard V2 為 **source of truth**，建議抽出：

| 元件 | 現行來源 | 用途 |
|------|----------|------|
| **Tokens** | `--aicc-*`／`--tm-*` | 色、字級、間距、圓角、陰影、轉場 |
| **App Shell** | `.aicc-shell` | 深色 Sidebar＋頂欄＋淺灰工作區（全站外掛頁可選） |
| **Nav** | `render_shell_nav()` | 圖示、分組、收合 |
| **Button** | `.aicc-btn` | primary／ghost／accent／warn／sm |
| **KPI** | `.aicc-kpi` | 摘要數字 |
| **Panel／Card** | `.aicc-panel`／`.aicc-session-card` | 區塊與列卡 |
| **Pill／Badge** | `.tm-cert-pill` | 狀態、等級、編號 |
| **Empty** | `render_empty_state()` | 空列表 |
| **Alert** | 包裝 Moodle notification | 成功／警告／錯誤／資訊 |
| **Data Table** | 新規格取代 `generaltable` 混用 | 名冊／審核／證書 |
| **Page Header** | `.aicc-shell__top` 精簡版 | 標題＋角色＋主操作 |
| **Confirm Panel** | 新建 | 破壞性操作二次確認 |
| **Stepper** | 新建 | enrol 批次、nationalid、legacy migrate |
| **Form chrome** | 新建（包 mform） | 分區標題、hint、footer actions |

**實作建議（分期）：** 先合併 `styles.css`＋`styles_dashboard.css` 的 token；再讓非 Dashboard 頁逐步加 `aicc-shell` 或至少 `aicc-page` 包裝，避免一次大爆炸。

---

## 4. Admin「外觀管理後台」建議設定範圍（暫不開發，僅規劃）

對齊原規格「外觀管理後台 B：可預留、本輪不 fully implement」。建議未來設定項：

| 群組 | 建議可調項 | 備註 |
|------|------------|------|
| 品牌 | 產品顯示名、眉題（eyebrow）、Sidebar 副標 | 預設跟 TM／AICC 文案 |
| 色彩 | 主藍、輔綠、框架深色、工作區底 | 限制為色碼；禁止換成他牌色系為預設 |
| 字體 | 啟用／停用遠端字體；中英堆疊 | CDN 失敗時 fallback |
| 版面 | Sidebar 預設展開／收合；首頁嵌入是否用完整殼 | |
| 密度 | 舒適／緊湊（影響表列 padding） | |
| 預覽 | 後台即時預覽卡（讀 token） | 不影響業務邏輯 |

**不建議進外觀後台：** 角色權限、課程對照、通知開關、公開查詢安全門檻（屬既有 settings，與外觀分離）。

---

## 5. 建議改版分期與相依性

```text
Phase 0  基準鎖定（已完成）
         Dashboard V2 接受 → Design Tokens 文件化
              │
Phase 1  Design System 基礎
         合併 token／Button／Empty／Alert／Page header
         相依：U30＋U31；不改業務
              │
Phase 2  高頻路徑套殼
         U03–U06、U07–U09、U13–U17（申請／證書／成績／報到／場次／審核／名冊／成績輸入）
         相依：Phase 1；可與功能 freeze 並行
              │
Phase 3  營運進階頁
         U10–U12、U18–U20、U22–U23
         相依：Phase 1 表格／表單規範
              │
Phase 4  低頻工具＋設定說明
         U21、U24–U28、Confirm／Stepper 全面落地
         相依：Phase 1–3 穩定
              │
Phase 5  外觀管理後台（可選）
         相依：Tokens 穩定、Owner 定可調範圍
```

**相依性摘要**

- 全站改版 **不得**在未抽 token 前各自改色（避免分叉）。
- 名冊／批次匯入（U14–U16）含確認流，應在 Confirm／Stepper 規格後再動，或同 Phase 一次做完。
- Grok Theme 登入流（U37）與外掛頁改版 **解耦**；僅 API 契約協調。
- 每期仍走既有 SOP：測站 ZIP → Owner 驗收訊號 → 再考慮併 AICC 線。

---

## 6. 不應由 Cursor 修改的畫面（Grok Theme／Moodle 原生）

| 區域 | 負責方 | 說明 |
|------|--------|------|
| 登入頁、公開帳號查詢／CAPTCHA／忘記密碼 **前端 UX** | **Grok Theme** | 經 `api/v1/*`；Cursor 只維護 API／安全／契約 |
| Theme 外觀編輯器、登入視覺、Mock→Adapter | **Grok** | 見 `GROK_CONTRACT_DELTA.md` |
| Moodle 核心導覽 chrome、課程頁、成績簿、使用者管理、網站管理總框架 | **Moodle 原生** | 外掛可延伸節點，但不改 core |
| `mod_attendance`／`mod_quiz`／`mod_customcert` 活動頁本身 | **各模組** | 外掛只深連結或寫入；不改其 UI |
| 郵件內容版型（若走核心 mail） | 核心／站台設定 | 外掛字串可調，非 Theme |

---

## 7. 角色 × 主要畫面對照（摘要）

| 角色 | 主要 UI |
|------|---------|
| **Admin／manage** | U01–U02、U07–U23、設定 U24–U28 |
| **審核 approve** | U01–U02、U07、U09、U13–U20（依權限） |
| **講師 instruct** | U01–U04、U13–U20、申請 U03 |
| **學員 examinee** | U01–U02、U04–U06 |

---

## 8. Owner 待確認事項（本盤點交付後）

1. 改版範圍是否以 **Phase 1–2（Design System＋高頻路徑）** 為第一波？  
2. 外掛頁是否一律套 **完整 AICC shell**（含 Sidebar），或僅 Page header＋tokens？  
3. Moodle 設定頁（U24–U28）是否納入視覺改版，或只加「外觀後台」另開？  
4. 外觀管理後台是否列入近程，或維持「預留、暫不開發」？  
5. 與 Grok Theme 的邊界是否維持本文 §6？

---

## 9. 變更紀錄

| 日期 | 說明 |
|------|------|
| 2026-12-08 | 初版盤點；基準 Dashboard V2 `b7e6339`／`0.13.8-AICC` |
