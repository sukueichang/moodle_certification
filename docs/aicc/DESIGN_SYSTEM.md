# AICC Design System（Phase 1）

| 欄位 | 內容 |
|------|------|
| 狀態 | Phase 1 實作（0.14.0-AICC） |
| 基準 | Dashboard V2 `b7e6339`／`0.13.8-AICC` |
| 範圍 | 僅 `local_tm_certification`；不污染 Moodle 核心／Grok Theme |

## 來源檔

| 檔案 | 角色 |
|------|------|
| `styles/fonts.css` | 站內 WOFF2 `@font-face`（無 CDN） |
| `styles/design_system.css` | Tokens 預設＋元件（Button／KPI／Card／Pill／Empty／Alert／Table／Form／Confirm／Stepper） |
| `styles_dashboard.css` | App Shell／Sidebar／Header（消費 tokens） |
| `styles.css` | 既有業務頁 `.tm-cert-*`（逐步對齊 tokens） |
| `classes/appearance_manager.php` | 設定讀寫＋scoped CSS 變數輸出 |
| `javascript/dashboard_shell.js` | Sidebar 收合 |

## 作用域規則

所有 DS 規則限定於：

- `.aicc-scope`
- `.aicc-shell`
- `.aicc-home-wrap`
- `body.aicc-dash-page`

動態 CSS 變數由 `appearance_manager::css_variables_block()` 注入同作用域，**不**單獨寫死污染全域 Moodle 元件。

## 元件清單

- Design Tokens（色、字、字重、間距、圓角、陰影、動畫、Sidebar 寬、內容寬）
- App Shell／Sidebar／Header／分組導覽
- Button（primary／ghost／accent／warn／sm）
- Card／Panel／Session card
- KPI
- Badge／Pill
- Empty State
- Alert
- Data Table（`.aicc-table`）
- Form chrome（section／actions）
- Confirm panel／Stepper（結構已備，業務頁後續接入）
- Focus-visible 鍵盤規範

## 字體

見 `fonts/LICENSE.txt`。Noto Sans TC（OFL）＋ Geist／Geist Mono（OFL），latin／繁中子集 WOFF2。

## Dashboard 雙入口

首頁嵌入與 `index.php` 共用 shell／tokens／appearance 變數，維持視覺一致。
