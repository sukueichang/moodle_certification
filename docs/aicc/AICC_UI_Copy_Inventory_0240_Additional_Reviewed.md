# AICC 0.24.0 新增及異動 UI 文案

- 盤點基準：工作區 `feature/aicc-map-dashboard-copy`（尚未形成單一 Commit；功能程式在此分支）
- 盤點日期：2026-12-10
- 對照文件：`docs/aicc/AICC_UI_Copy_Inventory_Reviewed.md`（UI-001–UI-184，已套用，不重複送審）
- 涵蓋角色：學員、講師、管理員
- 涵蓋頁面：合格考場、考場維護、講師儀表板、我的開課（含場次申請頁籤）
- 新增文案筆數：21（UI-185–UI-205）
- 使用情境變更：3（沿用原 ID，不新編號）
- Hardcoded 文案筆數：0
- 共用語系 Key 筆數：1（`venue_dir_search` 同時當標籤與搜尋框提示）
- 缺少對應語系的項目：無（en、zh_tw、zh_cn 皆有這些新鍵。zh_cn 為開發時一併寫入，本稿審查欄仍以繁中與英文為準）
- 盤點限制：未開瀏覽器。按鈕、側欄名稱、欄位名稱、驗證錯誤未列入。條件才出現的句子依程式輸出確認。

## 審查摘要

- 風格：專業教育檢定平台，繁體中文及英文。
- 審查結果：修改 12 筆、保留 9 筆、移除 0 筆。
- UI-039、UI-040、UI-045 維持原核准文案及既有使用情境變更，不重新套用。
- 英文考場統一採 test centre；其他功能名稱不在本次改寫範圍。
- 保留 UI-186 的 `{$a}`、UI-199 的破折號及既有語系共用關係。
- 簡體中文不在本次審查範圍。
- 本稿為文字審查，尚未直接檢視實際畫面。須由 Owner 核准後套用，並由 Cursor 驗證雙語畫面。
- Dashboard 檢定人次須依核准統計口徑確認實際應試紀錄，不應透過文案掩蓋缺考計算差異。

## 使用情境變更（不重複送審）

### UI-039｜講師｜講師儀表板

- 語系 Key：`dash_empty_sessions`
- 差異：講師首頁不再列出「我的授課」，因此不再顯示這句。管理首頁的場次空狀態仍使用同一鍵。已套用的文字不要重改。

### UI-040｜講師｜講師儀表板

- 語系 Key：`dash_empty_applications`
- 差異：講師首頁不再列出「我的申請」。目前 PHP 沒有再輸出這個鍵。我的開課申請頁改用新的 UI-202。

### UI-045｜講師｜申請開課

- 語系 Key：`app_apply_intro`
- 差異：直接開啟 `apply.php` 時，這句仍在主標題下方。我的開課的「場次申請」頁籤把同一句放在表單面板內，不再當成整頁副標。文字沿用已審查版本。

## 頁面索引

| ID 範圍 | 角色 | 頁面 | 筆數 |
| --- | --- | --- | --- |
| UI-185–UI-189 | 學員、講師、管理員 | 合格考場 | 5 |
| UI-190–UI-191 | 管理員 | 考場維護 | 2 |
| UI-192–UI-199 | 講師 | 講師儀表板 | 8 |
| UI-200–UI-205 | 講師 | 我的開課 | 6 |

## UI-185｜學員、講師、管理員｜合格考場

- 文字類型：表單操作說明
- 顯示位置：搜尋框標籤，以及同一句放在輸入框提示。
- 程式來源：venue_directory.php
- 語系 Key：venue_dir_search
- 共用位置：同一頁的標籤與 placeholder
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。改一處會同時改標籤與提示。

### 原始中文
搜尋考場名稱、代碼或地址

### 修訂中文
搜尋考場名稱、代碼或地址

### 原始英文
Search by name, code, or address

### 修訂英文
Search by name, code, or address

### 處理方式
保留

## UI-186｜學員、講師、管理員｜合格考場

- 文字類型：篩選結果說明
- 顯示位置：篩選列下方，隨符合筆數更新。
- 程式來源：venue_directory.php
- 語系 Key：venue_dir_count
- 共用位置：無
- 動態參數或 Placeholder：{$a} 為符合筆數
- 修改限制：可改外掛語系。必須保留 {$a}。

### 原始中文
符合條件的考場：{$a}

### 修訂中文
共 {$a} 個考場

### 原始英文
Venues matching the filter: {$a}

### 修訂英文
Matching test centres: {$a}

### 處理方式
修改

## UI-187｜學員、講師、管理員｜合格考場

- 文字類型：空狀態
- 顯示位置：篩選後沒有考場時，清單區。
- 程式來源：venue_directory.php
- 語系 Key：venue_dir_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
沒有符合條件的考場。

### 修訂中文
沒有符合條件的考場。

### 原始英文
No venues match the filter.

### 修訂英文
No matching test centres.

### 處理方式
修改

## UI-188｜學員、講師、管理員｜合格考場

- 文字類型：清單說明
- 顯示位置：沒有座標的考場，清單項目內。
- 程式來源：venue_directory.php 傳給 javascript/venue_map.js
- 語系 Key：venue_dir_no_coords
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
此考場尚未設定座標，只顯示於清單。

### 修訂中文
尚未提供地圖位置。

### 原始英文
This venue has no coordinates and appears only in the list.

### 修訂英文
Map location unavailable.

### 處理方式
修改

## UI-189｜學員、講師、管理員｜合格考場

- 文字類型：地圖降級說明
- 顯示位置：圖資或函式庫載入失敗時，地圖區。清單仍在。
- 程式來源：venue_directory.php、javascript/venue_map.js
- 語系 Key：venue_dir_map_unavailable
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
地圖暫時無法載入。考場清單仍可使用。

### 修訂中文
地圖暫時無法載入，仍可查閱考場清單。

### 原始英文
The map could not be loaded. The venue list is still available.

### 修訂英文
The map is temporarily unavailable. You can still browse the test centre list.

### 處理方式
修改

## UI-190｜管理員｜考場維護

- 文字類型：表單操作說明
- 顯示位置：按下「由地址帶入座標」且定位成功後，表單旁的狀態句。座標要再按儲存才寫入。
- 程式來源：admin/venues.php
- 語系 Key：venue_geocode_ok
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
已帶入座標。儲存後才會寫入考場。

### 修訂中文
已帶入座標，請儲存考場資訊。

### 原始英文
Coordinates filled. They are stored when you save the venue.

### 修訂英文
Coordinates added. Save to apply the changes.

### 處理方式
修改

## UI-191｜管理員｜考場維護

- 文字類型：表單操作說明
- 顯示位置：地址定位失敗時。不是欄位驗證錯誤。
- 程式來源：admin/venues.php
- 語系 Key：venue_geocode_fail
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
地址定位失敗。請手動輸入緯度與經度。

### 修訂中文
地址定位失敗。請手動輸入緯度與經度。

### 原始英文
Address lookup failed. Enter the latitude and longitude yourself.

### 修訂英文
Address lookup failed. Enter the latitude and longitude manually.

### 處理方式
修改

## UI-192｜講師｜講師儀表板

- 文字類型：統計卡片標題
- 顯示位置：第一張統計卡。卡上沒有第二行說明。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_stats()
- 語系 Key：dash_stat_sessions
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
累積完成場次

### 修訂中文
累積完成場次

### 原始英文
Completed sessions

### 修訂英文
Completed sessions

### 處理方式
保留

## UI-193｜講師｜講師儀表板

- 文字類型：統計卡片標題
- 顯示位置：第二張統計卡。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_stats()
- 語系 Key：dash_stat_attempts
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
累積檢定人次

### 修訂中文
累積檢定人次

### 原始英文
Examinee attempts

### 修訂英文
Certification attempts

### 處理方式
修改

## UI-194｜講師｜講師儀表板

- 文字類型：統計卡片標題
- 顯示位置：第三張統計卡。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_stats()
- 語系 Key：dash_stat_passed
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
累積通過人次

### 修訂中文
累積通過人次

### 原始英文
Passed attempts

### 修訂英文
Successful attempts

### 處理方式
修改

## UI-195｜講師｜講師儀表板

- 文字類型：統計卡片標題
- 顯示位置：第四張統計卡。數字為百分比；分母為 0 時改顯示 UI-199。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_stats()
- 語系 Key：dash_stat_rate
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
檢定通過率

### 修訂中文
檢定通過率

### 原始英文
Pass rate

### 修訂英文
Pass rate

### 處理方式
保留

## UI-196｜講師｜講師儀表板

- 文字類型：區塊標題
- 顯示位置：有完成場次時，月份長條圖標題。標題下沒有另外的說明句。
- 程式來源：classes/dashboard_helper.php render_stat_monthly()
- 語系 Key：dash_stat_monthly
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
每月檢定成果

### 修訂中文
每月檢定成果

### 原始英文
Monthly results

### 修訂英文
Monthly certification results

### 處理方式
修改

## UI-197｜講師｜講師儀表板

- 文字類型：區塊標題
- 顯示位置：有完成場次時，等級列表標題。
- 程式來源：classes/dashboard_helper.php render_stat_levels()
- 語系 Key：dash_stat_levels
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
各檢定等級成果

### 修訂中文
各檢定等級成果

### 原始英文
Results by level

### 修訂英文
Results by level

### 處理方式
保留

## UI-198｜講師｜講師儀表板

- 文字類型：空狀態
- 顯示位置：沒有已完成場次時，四張零值卡片下方。
- 程式來源：classes/dashboard_helper.php render_dashboard_instruct_stats()
- 語系 Key：dash_stat_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
尚無已完成的檢定場次。

### 修訂中文
尚無已完成的檢定場次。

### 原始英文
No completed sessions yet.

### 修訂英文
No completed sessions yet.

### 處理方式
保留

## UI-199｜講師｜講師儀表板

- 文字類型：無分母顯示
- 顯示位置：通過率卡片，以及各等級列。已判定人次為 0 時取代百分比。
- 程式來源：classes/dashboard_helper.php format_stat_rate()
- 語系 Key：dash_stat_rate_na
- 共用位置：通過率卡片與等級列表
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。這是一個字元，不是句子。

### 原始中文
—

### 修訂中文
—

### 原始英文
—

### 修訂英文
—

### 處理方式
保留

## UI-200｜講師｜我的開課

- 文字類型：表單操作說明
- 顯示位置：「我的場次」搜尋框標籤與輸入提示，同一句。
- 程式來源：classes/my_courses_view.php render_filters()
- 語系 Key：my_courses_search
- 共用位置：同一頁的標籤與 placeholder
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
搜尋場次名稱或編號

### 修訂中文
搜尋場次名稱或編號

### 原始英文
Search by session name or number

### 修訂英文
Search by session name or number

### 處理方式
保留

## UI-201｜講師｜我的開課

- 文字類型：空狀態
- 顯示位置：「我的場次」篩選後沒有場次。
- 程式來源：classes/my_courses_view.php render_sessions()
- 語系 Key：my_courses_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
沒有符合條件的場次。

### 修訂中文
沒有符合條件的場次。

### 原始英文
No sessions match the filter.

### 修訂英文
No matching sessions.

### 處理方式
修改

## UI-202｜講師｜我的開課

- 文字類型：空狀態
- 顯示位置：「場次申請」沒有申請時，「我的申請」標題下方。
- 程式來源：classes/my_courses_view.php render_applications()
- 語系 Key：my_courses_apply_empty
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。不要改回 UI-040 的舊鍵。

### 原始中文
目前沒有申請。

### 修訂中文
尚無場次申請。

### 原始英文
No applications.

### 修訂英文
No session applications yet.

### 處理方式
修改

## UI-203｜講師｜我的開課

- 文字類型：頁籤名稱
- 顯示位置：頁面上方第一個頁籤。
- 程式來源：classes/my_courses_view.php render_tabs()
- 語系 Key：my_courses_tab_sessions
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
我的場次

### 修訂中文
我的場次

### 原始英文
My sessions

### 修訂英文
My sessions

### 處理方式
保留

## UI-204｜講師｜我的開課

- 文字類型：頁籤名稱
- 顯示位置：頁面上方第二個頁籤。
- 程式來源：classes/my_courses_view.php render_tabs()
- 語系 Key：my_courses_tab_apply
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
場次申請

### 修訂中文
場次申請

### 原始英文
Session applications

### 修訂英文
Session applications

### 處理方式
保留

## UI-205｜管理員｜考場維護

- 文字類型：表單欄位名稱
- 顯示位置：考場表單勾選項。決定是否出現在合格考場，與「啟用」分開。
- 程式來源：admin/venues.php
- 語系 Key：venue_listed
- 共用位置：無
- 動態參數或 Placeholder：無
- 修改限制：可改外掛語系。

### 原始中文
公開於考場一覽

### 修訂中文
公開於考場一覽

### 原始英文
Show in the venue directory

### 修訂英文
Show in the test centre directory

### 處理方式
修改

## 未列入

- 側欄名稱：合格考場、我的開課。
- 按鈕：清除篩選、地圖、清單、返回全部考場、由地址帶入座標。
- 只作為欄位名稱：國家／地區、縣市、完整地址、緯度、經度、官方網站、公開聯絡資訊、場次狀態、檢定等級、年度、全部。
- 驗證錯誤：緯度、經度、網址、聯絡資訊長度。
