# AICC Release 0.25.0-AICC — UX 微互動優化結案紀錄

| 欄位 | 內容 |
|------|------|
| 版本 | `0.25.0-AICC`（Moodle `$plugin->version = 2026121113`） |
| 基準分支／Commit | `aicc/main` @ `d9324de`（`0.24.4-AICC`） |
| 開發分支 | `feature/aicc-ux-microinteractions` |
| Owner 驗收產品 Commit | `982718c` |
| 正式標籤 | Annotated Tag `aicc-v0.25.0` |
| 安裝包 | `dist/aicc/local_tm_certification_0.25.0-AICC.zip`（`3,969,861` bytes，173 筆、0 反斜線） |
| SHA-256 | `E34DF291DCE56E7FB0EEE664D94B4CAA445DD2F4F68B71B58803ADC5DAB31696` |
| 結案日期 | 2026-12-11 |

## Owner Site B 實機驗收（10/10 PASS）

- PASS | #1＋#14 按鈕按壓回饋
- PASS | #2 分頁指示器滑動
- PASS | #3 Dashboard 數字滾動
- PASS | #6 卡片微光懸停
- PASS | #7 圖示形變
- PASS | #15 身分證 Modal 淡入
- PASS | #16 Dropdown 淡入
- PASS | #18 表格資料列背景過渡
- PASS | #19 考場卡片選取過渡
- PASS | #23 統計條進場動畫

## 已知限制保留紀錄（不阻擋結案）

1. 身分證 Modal（`#aicc-nid-modal`）開啟時 `nid_roster.js` 初始焦點順序（`input.focus()` 早於 `removeAttribute('hidden')`）為 `0.24.4-AICC` 既有問題，本次未修改。
2. 本機自動化與獨立審查以 Chromium（MSEdge）為主；真實 iOS Safari、Android Chrome 裝置及其他未完成瀏覽器矩陣驗證不誤報為全部通過。
3. 效能未提供完整量化前後對照數據。

## 站台隔離確認

- 僅合併至 `aicc/main`（Site B），未合併 `master` 或觸及 Site A（`site-a-v0.12.12` @ `149a453`）。
- 未修改 Moodle 核心、Theme、MapLibre 或資料庫結構。
