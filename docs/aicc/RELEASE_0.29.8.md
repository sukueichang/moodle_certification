# 0.29.8-AICC 交付紀錄

本版本僅適用於 AICC 檢定站。不安裝到 TM Online Training。

狀態：開發完成，等待 Owner 再次驗收 R09、R10。未 Commit、未 Push、未 Merge。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.29.8-AICC` |
| Moodle version id | `2026121707` |
| 基準 | `0.29.7-AICC`（`2026121706`） |
| Feature branch | `feature/aicc-dashboard-admin-stats` |

## 範圍

只修正 R09、R10。不改 R03～R08、統計公式、資格制度、權限、資料庫、時間篩選、圖表展開／收合動畫。不改 Moodle Core 或 Theme。

## R09 根因

學員、講師與 Admin 專注模式都進入同一條外框流程：

1. `app_frame::uses_aicc_chrome()`：講師／學員，或 Admin 已開啟專注模式。
2. `before_http_headers` → `mark_body()`：shell 頁加上 `aicc-plugin-page`。
3. `before_standard_html_head` 載入 `aicc_app_frame.css`。
4. 該 CSS 隱藏 `#nav-drawer`、navbar、header、footer。

Admin 專注模式在本機確實進入這條流程。恢復入口出現，抽屜也被隱藏。真正留下空白占位的不是角色判斷失敗，而是 Boost 版面：

- `theme/boost/layout/columns2.php` 在 `drawer-open-nav=true` 時加上 `body.drawer-open-left`。
- 編譯後 CSS：`@media (min-width: 768px) { body.drawer-open-left { margin-left: 285px; } }`。
- 外框 CSS 只隱藏抽屜，沒有清掉這段 body margin。

先前 harness 沒有 Moodle `#nav-drawer`，也沒有 `drawer-open-left` 的 285px margin，所以不能代表實機。

原生 `/admin/` 不會進入 `is_shell_page()`。`is_shell_page()` 只認 `/local/tm_certification/`、首頁與 My home。`is_sensitive()` 只擋住課程導向，不是隱藏 chrome 的判斷。因此網站管理頁不會加上 `aicc-plugin-page`，專注模式開啟時仍維持原生管理 Panel。外掛自己的 `/local/tm_certification/admin/` 頁在專注模式開啟時仍是 AICC shell。

## R09 修正

`aicc_app_frame.css` 只在 `body.aicc-plugin-page` 清掉左右 margin／padding，包含 `drawer-open-left` 與 `drawer-open-right`。外框 CSS 改用 `dashboard_helper::asset_url()` cache bust。

## R10 調查

| 頁面 | Shell |
|------|--------|
| 檢定儀表板 `/`、`/my/` | `render_home_panel()`，`aicc-shell--home`，並注入 critical CSS |
| 合格考場、教材中心 | `prepare_shell_page()` + `open_shell()` |

兩邊都輸出同一個 `.aicc-shell__nav`。寬度來源是 `--aicc-nav-w`。`styles_dashboard.css` 使用 `width`、`flex: 0 0`、`max-width`、`box-sizing: border-box`。

首頁 critical CSS 先前寫死 `--aicc-nav-w:248px`。這會讓儀表板忽略外觀設定，合格考場與教材中心則使用 appearance token。本機外觀寬度是預設 248，所以這項覆寫在本機不會造成 29px 差。本次只拿掉這項首頁覆寫，沒有再加一組寬度 CSS。

本機 Moodle 3.10.4、Boost、1440×900、`devicePixelRatio=1`、抽屜偏好開啟：

| 角色／頁面 | Panel 寬 | Panel 左 | 主內容起點 | body margin |
|------------|----------|----------|------------|-------------|
| Admin 專注／合格考場 | 248 | 0 | 248 | 0 |
| Admin 專注／儀表板 | 248 | 0 | 248 | 0 |
| 講師／儀表板、合格考場、教材中心 | 248 | 0 | 248 | 0 |
| 講師 zh_tw／儀表板、合格考場 | 248 | 0 | 248 | 0 |
| 學員／儀表板、合格考場 | 248 | 0 | 248 | 0 |

zh_tw 講師截圖的深色 Panel 中位寬也是 248px。

Owner 實機回報的 213px 對 242px，在本機沒有重現。正式站畫面維持 NOT VERIFIED。不能用先前 harness 的 248px 結果代替 Owner 再次實機量測。

## 本機 Moodle 量測

環境：`http://127.0.0.1:8080`，Moodle 3.10.4，PHP 7.2.34，theme boost。不是正式站，也不是 VM。

修正前，Admin 專注模式、抽屜偏好開啟：

- body 有 `aicc-plugin-page` 與 `drawer-open-left`
- `#nav-drawer` 已 `display:none`，寬度 0
- `body` `margin-left` 仍是 285px
- AICC Panel 左緣 285，寬度 248
- 截圖：`artifacts/aicc-focus-panel-0298/r09-before-admin-focus-venues.png`

修正後：

- 同一條件下 body margin 0，Panel 左緣 0，主內容起點 248
- 恢復 Moodle 管理模式後，抽屜寬度回到 285，body margin 回到 285，網站管理入口仍在
- 專注模式開啟時，`/admin/search.php` 仍顯示原生抽屜，body margin 285
- 證據：`artifacts/aicc-focus-panel-0298/MEASUREMENTS.json` 與同目錄截圖

PHP 7.2.24 runtime 與正式站畫面：NOT VERIFIED。本機 PHP 是 7.2.34。

## 測試

| 檢查 | 結果 |
|------|------|
| `php tools/aicc_focus_panel_0298_test.php` | ALL PASS |
| `php tools/aicc_0295_static_check.php` | PASS |
| `php tools/aicc_admin_cards_0297_test.php` | ALL PASS |
| `php tools/aicc_instructor_qual_0296_test.php` | ALL PASS |
| 期間卡、圖表收合、日期篩選、cohort、R02／R03／R06 靜態檢查 | FAIL=0／PASS |
| PHP 7.2.34 `php -l` | `app_frame.php`、`lib.php` 無語法錯誤 |
| 本機 Moodle 桌面量測 | 見上表 |
| 簡化 panel harness | 不作為本次通過依據 |

## 獨立審查

獨立程式審查：[Code review](9a439d09-6379-46ad-91f1-dac6453ee0ae)。結論為通過。沒有 Critical、High 或 Medium。Low 項已處理或維持原判定：

- 原生 `/admin/` 能保持原生，是因為它不是 shell 頁，不是因為 `is_sensitive()`。上文已改正。
- 拿掉首頁 critical `--aicc-nav-w` 後，只有 design system 與 appearance 變數都沒載入時，導覽寬度才會失去 token。登入後的外掛檢視仍會載入這兩個來源。
- 0.29.8 靜態檢查是字串檢查，不代替實機量測。
- Owner 回報的 213／242 差距仍待正式站確認。

獨立 UI/UX 審查：[UI/UX review](e1de3bc6-c4d2-42f9-8fe2-011aa13efaf2)。本機 Moodle 1440×900 結論：

- R09 專注模式：原生抽屜消失，沒有左側空白占位，AICC Panel 貼齊左側。恢復後原生 Panel 回來。專注模式開啟時 `/admin/search.php` 維持原生。
- R10：儀表板、合格考場、教材中心的 Panel 寬度都是 248，主內容起點都是 248。講師英文、講師 zh_tw、學員皆同。
- Owner 實機 213 對 242 在本機沒有重現，正式站結果維持 NOT VERIFIED。
- 其餘觀察不改本次範圍：Admin 左側選單部分英文標籤在 248px 會換行；恢復原生模式後儀表板會與 Moodle 側欄並存；`/my/` 的 Moodle 區塊仍在可視範圍下方，無障礙樹仍列得到。完整權限矩陣、其他 viewport、收合寬度、zh_cn 與正式站畫面維持 NOT VERIFIED。

兩項審查都沒有要求再改產品程式。安裝包維持不變。

## 安裝包

| 項目 | 值 |
|------|-----|
| 路徑 | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc-period-filter\dist\aicc\local_tm_certification_AICC_v0.29.8_20261217.zip` |
| 大小 | 4,141,151 bytes |
| SHA-256 | `2DDBF181F0DB78D80E6B6148C3EBBD45ADFCA817D0E051C4867FF34FF45DD8F4` |
| 內部路徑含 `\` | 0 |
| 根目錄 | `local_tm_certification` |
| 含 `version.php` | 是 |

若獨立審查要求改程式，會重新打包並更新本表。

## 不做

- 不 Commit、不 Push、不 Merge。
- 不操作 VM、正式站、正式資料庫。
- 不改 Moodle Core、Theme。
