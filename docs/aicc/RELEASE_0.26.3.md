# Release 0.26.3-AICC — BUG-01／BUG-02 UI 修正

本版本僅適用於 AICC 檢定站。

## 版本

| 項目 | 值 |
|------|-----|
| Release | `0.26.3-AICC` |
| version.php | `2026121405` |
| 開發分支 | `feature/aicc-r01-r07-dashboard-sessions` |

## 根因（BUG-01）

1. 首頁 Dashboard 透過 `before_standard_top_of_body_html` 注入 `styles_dashboard.css`，**未帶版本 query**，瀏覽器／中間快取可繼續提供升級前的舊 CSS（無 chip 樣式）。
2. 既有 critical inline CSS 保護 shell，但**不含時間篩選器規則**，舊 CSS 時 chip 會退化成 Theme 預設連結文字。
3. 篩選器選擇器權重過低，Boost `#region-main a` 可覆寫 `display`／`padding`／`border`。

計算邏輯未改。

## 根因（BUG-02）

區塊各自使用不同 margin；CSS 未載入時 margin 全失效而緊貼。改為單一 `.aicc-dash-stack { gap: 16px }`（對齊既有 panel `margin-bottom: 16px`）。

## 修正

- `dashboard_helper::asset_url()`：CSS／JS 以 `?v=&m=` 破快取
- critical CSS 納入 date-filter + stack
- 高權重／`!important` chip 樣式（對齊 `.aicc-btn` 作法）
- 講師／學員內容包進 `.aicc-dash-stack`

## 視覺驗證（隔離瀏覽器，非 Moodle 實機）

| 項目 | 結果 |
|------|------|
| 桌面截圖 | `docs/aicc/visual_harness/0.26.3-desktop.png` |
| 手機截圖（390px） | `docs/aicc/visual_harness/0.26.3-mobile.png` |
| computed：active chip | `display:flex`，bg `#005f7e`，radius `999px` |
| computed：區塊間距 | 皆為 `16px` |
| Moodle 實機 UI | **NOT VERIFIED**（待 Owner） |

## 升級

自 `0.26.2` 升級外掛即可。建議 Owner 升級後強制重新整理（Ctrl+F5）一次。
