# 0.29.9-AICC UI/UX 審查

範圍：R09 Classic 專注模式隱藏原生左側區塊欄；並複核 Boost 專注模式與合格考場 Panel 寬度。本機 Moodle `http://127.0.0.1:8080`，Moodle 3.10.4，外掛 `0.29.9-AICC` / `2026121708`，桌面 viewport `1440×900`，`devicePixelRatio = 1`。帳號使用本機 QA。審查過程不改產品程式，不 Commit、不 Push、不 Merge，不操作 VM、正式站、正式資料庫。

審查結束時已把 QA 主題切回 Boost，並留下 `qaadmin` 專注模式開啟。

獨立審查只依本機 Live Moodle 畫面與 DOM 量測。簡化 harness 不作為通過依據。Owner 實機畫面不可用，標記 **NOT VERIFIED**。

## 結論

| 項目 | 本機 Moodle |
|------|-------------|
| 1. Classic + Admin 專注：`/my/` 與合格考場隱藏原生左側導覽／管理欄，AICC Panel 從 x=0 開始，主內容接在 Panel 後，沒有左側空白占位 | **通過** |
| 2. Classic 恢復 Moodle 管理模式：原生 navbar 與左側欄回來 | **通過** |
| 3. Classic `/admin/search.php`，專注模式仍開啟：維持原生管理 chrome，沒有 AICC shell | **通過** |
| 4. Classic 講師、學員的儀表板與合格考場：原生左側欄消失，兩頁 AICC Panel 寬度一致 | **通過**，皆為 248 |
| 5. Boost Admin 專注：儀表板與合格考場隱藏原生抽屜，沒有 285px 空白條，AICC Panel 貼齊左側；`/admin/search.php` 仍顯示原生 Boost 抽屜 | **通過** |
| 本機 Classic | **Pass** |
| 本機 Boost | **Pass** |
| Owner 實機畫面 | **NOT VERIFIED** |

## 量測

單位為 CSS px。Panel 指 `.aicc-shell__nav`。主內容起點指 `.aicc-shell__main` 的 `left`。有直向捲軸時 `document.documentElement.clientWidth` 為 1430，視口仍是 1440。

### Classic，Admin 專注開啟

| 頁面 | 原生 `.columnleft` | 導覽／管理區塊 | AICC Panel 左 | AICC Panel 寬 | 主內容起點 | body margin | `#region-main-box` |
|------|-------------------|---------------:|-------------:|-------------:|-----------:|-------------|------|
| `/my/` | `display:none`，寬 0 | 不可見 | 0 | 248 | 248 | 0 | left 0，寬 1440，flex `1 1 auto` |
| `venue_directory.php` | `display:none`，寬 0 | 不可見 | 0 | 248 | 248 | 0 | left 0，寬 1430 |

兩頁都有 `body.aicc-plugin-page`，外框 CSS 為 `aicc_app_frame.css?v=2026121708`。畫面左側是 AICC Panel，不是空白條，也不是 Classic 導覽／管理欄。

### Classic，恢復 Moodle 管理模式

從合格考場點「恢復 Moodle 管理模式」後回到 `/my/`：

| 項目 | 量測 |
|------|------|
| `aicc-plugin-page` | 無 |
| navbar | `display:flex`，寬 1430，可見 |
| `.columnleft` | `display:block`，left 0，寬 286 |
| 導覽／管理區塊 | 可見 |
| AICC Panel | left 287，寬 248，與原生左側欄並存 |

恢復後儀表板與 Moodle 側欄並存，這是原生管理模式。

### Classic，專注模式仍開啟的 `/admin/search.php`

| 項目 | 量測 |
|------|------|
| `aicc-plugin-page` | 無 |
| `.aicc-shell` / `.aicc-shell__nav` | 無 |
| navbar | 可見，寬 1430 |
| `.columnleft` | left 0，寬 286 |
| 導覽／管理區塊 | 可見 |

外框 CSS 仍可能載入，但因為沒有 `body.aicc-plugin-page`，原生管理畫面維持。

### Classic，講師與學員

| 角色／頁面 | `.columnleft` | AICC Panel 左 | AICC Panel 寬 | 主內容起點 |
|------------|---------------|-------------:|-------------:|-----------:|
| 講師 `/my/` | `display:none`，寬 0 | 0 | 248 | 248 |
| 講師 `venue_directory.php` | `display:none`，寬 0 | 0 | 248 | 248 |
| 學員 `/my/` | `display:none`，寬 0 | 0 | 248 | 248 |
| 學員 `venue_directory.php` | `display:none`，寬 0 | 0 | 248 | 248 |

講師與學員的儀表板、合格考場 Panel 寬度都是 248，彼此一致。

### Boost，Admin 專注開啟

抽屜偏好為開啟，`body` 仍帶 `drawer-open-left`。

| 頁面 | `#nav-drawer` | body margin | AICC Panel 左 | AICC Panel 寬 | 主內容起點 |
|------|---------------|-------------|-------------:|-------------:|-----------:|
| `/my/` | `display:none`，寬 0 | 0 | 0 | 248 | 248 |
| `venue_directory.php` | `display:none`，寬 0 | 0 | 0 | 248 | 248 |
| `/admin/search.php` | 可見，left 0，寬 285 | 285 | 無 AICC Panel | — | `#page` left 285 |

Boost 專注頁沒有 285px 空白條。網站管理搜尋頁維持原生 Boost 抽屜與網站管理入口。

## 畫面

| 項目 | 結果 | 證據 |
|------|------|------|
| Classic Admin 專注 `/my/` | 通過 | `C:\Users\waylon.su\AppData\Local\Temp\cursor\screenshots\review-0299-classic-admin-my-1440.png` |
| Classic Admin 專注合格考場 | 通過 | `review-0299-classic-admin-venues-1440.png` |
| Classic 恢復管理模式 | 通過 | `review-0299-classic-admin-restore-1440.png` |
| Classic 專注開啟 `/admin/search.php` | 通過 | `review-0299-classic-admin-search-focus-on-1440.png` |
| Classic 講師儀表板／合格考場 | 通過 | `review-0299-classic-instructor-my-1440.png`、`review-0299-classic-instructor-venues-1440.png` |
| Classic 學員儀表板／合格考場 | 通過 | `review-0299-classic-student-my-1440.png`、`review-0299-classic-student-venues-1440.png` |
| Boost Admin 專注儀表板／合格考場 | 通過 | `review-0299-boost-admin-my-1440.png`、`review-0299-boost-admin-venues-1440.png` |
| Boost 專注開啟 `/admin/search.php` | 通過 | `review-0299-boost-admin-search-focus-on-1440.png` |

截圖目錄：`C:\Users\waylon.su\AppData\Local\Temp\cursor\screenshots\`。

## 觀察（不擋本次通過）

- Admin 左側選單在 248px 時，英文標籤如 `Certified Exam Venues`、`Instructor levels & validity` 會換行。zh_tw 選單同樣寬度較不易換行。這是既有 248px Panel 的排版觀察，不是這次左側占位問題。
- 合格考場頁常有 10px 捲軸，clientWidth 1430。Panel 左緣與寬度仍是 0 / 248。
- 恢復原生模式後，AICC 儀表板與 Moodle 側欄並存。
- `/my/` 的 Moodle 區塊在專注模式只是視覺隱藏，本審查未把無障礙樹列為通過條件。
- 講師／學員改走 Moodle 原生登入後，後續畫面是英文。Classic Admin 前段畫面是 zh_tw。兩種語系都沒有重現原生左側欄占位。

## NOT VERIFIED

- Owner 實機畫面。
- VM、正式站、正式資料庫。
- 其他 viewport、手機抽屜、收合寬度。
- zh_cn。
- 完整權限矩陣。
- Boost 講師／學員畫面（本次規格只要求 Classic 講師／學員，以及 Boost Admin）。
- Owner 先前若仍看到左側原生 Panel，須以 Owner 實機再量一次；本機 Classic 與 Boost 不能代替正式站。
