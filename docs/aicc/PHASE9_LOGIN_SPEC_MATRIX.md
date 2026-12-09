# Phase 9 — AICC Login Spec Traceability Matrix

**Branch:** `feature/aicc-login-phase9`  
**Restore point:** tag `aicc-pre-phase9-0.20.0` @ `40f49322b82b9fb8d4f6446ce01f44a0398f1f93`（外掛功能基準 `0.20.0-AICC`／`2026120902`；含 docs SHA）  
**UI-test-RC ZIP：** 不得覆蓋 `local_tm_certification_AICC_UI-test-RC.zip`

## Ownership decision

| ID | Decision | Source | Status |
|----|----------|--------|--------|
| D-P9-01 | 自訂登入頁改由 `local_tm_certification` 實作（包在外掛內） | Owner Phase 9 授權 2026-12-09 | **SUPERSEDES** U37 Theme-only UI（`U01_U38_SPEC_TRACEABILITY.md` U37 EXCLUDED） |
| D-P9-02 | 沿用既有 `api/v1`；不重寫密碼引擎／不改核心／不改 Theme 檔 | Owner Phase 9；`API_INTERFACE_CONTRACT.md` | CONFIRMED |
| D-P9-03 | 預設**不**接管登入；Admin 手動啟用 | Owner Phase 9 | CONFIRMED |

## Functional matrix

| ID | Requirement | Spec source | Implementation plan | Gap |
|----|-------------|-------------|---------------------|-----|
| F01 | 帳號密碼登入 | Owner P9；Moodle auth | `login.php` → `authenticate_user_login` + `logintoken` + `complete_user_login` | 歷史文件無外掛表單 wireframe → UI 對齊 Dashboard DS |
| F02 | 帳號查詢 Modal | Owner P9；流程見 `GROK_CONTRACT_DELTA.md` §7 | 外掛前端 Modal 呼叫既有 API | 「Modal」詞彙未出現於舊文件；**UX 殼以 Owner P9 為準** |
| F03 | Email 部分查詢 | Owner #1/#2；契約 §4 | 既有 `account_query.php` `method=email` | — |
| F04 | 身分證查詢 | Owner #1；契約 §4 | `method=nationalid` | — |
| F05 | CAPTCHA | Spec #12/#18；契約 §3 | 既有 `captcha.php` | — |
| F06 | 查詢結果卡片 | Owner P9；契約 §4.1 payload | 前端卡片渲染 `results[]` | 視覺規格 NOT_FOUND → 對齊 Dashboard card／DS |
| F07 | 已核發證書資訊 | Spec #10；契約 §4.2 | `certificates[{name,acquiredAt}]` | — |
| F08 | 忘記密碼＋確認視窗 | Spec #11/#19；契約 §5；GROK §6 | Modal confirm → `password_reset.php` | — |
| F09 | 查詢頻率限制 | Spec #13 | 後端既有；前端顯示 `rate_limited` | — |
| F10 | 停用帳號限制 | Spec #21 | `accountStatus`／`passwordResetAllowed`／`resetToken=null` | — |
| F11 | 隱私告知＋操作日誌 | PII gate；`nidaudit`／`acctqlog` | 後端既有；UI 顯示隱私說明 | 登入頁隱私文案版面 NOT_FOUND → Appearance／lang |
| F12 | 語言切換 | Owner P9 | Moodle `?lang=`／語系選單 | 歷史登入規格 NOT_FOUND |
| F13 | 品牌頁尾／版權／隱私／聯絡 | Owner P9 | Appearance login footer 欄位 | 歷史 NOT_FOUND |
| F14 | Email 50 筆未完整提示 | Owner #36 方案 A | `resultCount===50` 提示 | — |
| F15 | Design System 對齊 Dashboard | Owner P9 UI/UX | 共用 tokens／appearance CSS vars | — |
| F16 | 繁中＋英文 | Owner P9；契約 message 語系 | `lang/en`+`zh_tw`（+zh_cn） | — |
| F17 | RWD 桌機／平板／手機 | Owner P9 | `styles/login.css` | — |

## Admin / rollback

| ID | Requirement | Source | Plan |
|----|-------------|--------|------|
| A01 | Appearance：登入外觀＋即時預覽／套用／重設／還原 | Owner P9 | 擴充 `appearance_manager` + Appearance tab |
| A02 | 「AICC 自訂登入頁」開關；預設關 | Owner P9 | `login_page_manager`；寫入／還原 `$CFG->alternateloginurl` |
| R01 | Admin 一鍵關閉 | Owner P9 | 關閉開關 → 還原 alternate URL |
| R02 | CLI 緊急復原（免瀏覽器登入） | Owner P9 | `cli/emergency_restore_login.php` |
| R03 | 升級前備份／還原 SOP | Owner P9 | `PHASE9_LOGIN_INSTALL_ROLLBACK.md` |
| R04 | 獨立 Rollback ZIP（較高 version，基準 0.20.0 功能） | Owner P9 | `…AICC_Login-Rollback.zip`；**不**覆蓋 UI-test-RC |

## Security PoC checklist

| ID | Check | Result target |
|----|-------|---------------|
| S01 | PHP 7.2／Moodle 3.10.4 語法與 `logintoken` | PoC |
| S02 | 不改核心／Theme 檔 | 僅外掛＋config |
| S03 | 保留 `authenticate_user_login`／失敗鎖定／sesskey／CSRF logintoken | 程式審查 |
| S04 | `alternateloginurl` 啟停無導向迴圈 | 測試 |
| S05 | 無硬編碼站台 URL | `moodle_url`／status endpoints |
| S06 | 不影響原始檢定站（AICC 線；預設不啟用） | 預設關 |

## Explicit NOT_FOUND（不得臆造業務規則）

| Gap | Note |
|-----|------|
| 歷史「Phase 9 登入」獨立 PRD 檔 | 無；以 Owner 2026-12-09 授權＋API 契約為準 |
| 登入頁精細 wireframe／間距標註 | 無；視覺對齊已驗收 Dashboard DS |
| `$CFG->alternateloginurl` 專案舊文件 | 無；採 Moodle 標準機制＋本矩陣 D-P9 |
| 聯絡我們／隱私權政策**預設 URL** | 無；Appearance 可填，空則隱藏連結 |
