# 測試證據 — AICC UI Phase 4（0.16.0-AICC）

| 欄位 | 內容 |
|------|------|
| 日期 | 2026-12-08 |
| 版本 | `0.16.0-AICC`（`2026120813`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| 前置 | P3 人工驗收通過（`0.15.0`／`8ae3110`） |

## 工程測試（不只 lint）

| 項目 | 結果 |
|------|------|
| PHP lint（10 頁＋dashboard_helper） | Pass |
| `php tools/aicc_p4_ui_static_regression.php` | Pass（shell 配對、無 btn btn-*、無 generaltable、confirm／stepper／submitbutton 保留） |
| 靜態審查：權限／sesskey／redirect 未移除 | Pass |
| roster confirm URL（cancelid／confirmremove／sesskey） | Pass |
| enrol submitbutton／原 add_action_buttons(false) 無取消鈕被刪 | Pass |
| CSS 作用域 `.aicc-shell` + ops_pages.css | Pass |
| 業務 manager／API 邏輯 diff | 無功能性刪除（僅 UI 包裝） |

## 功能回歸焦點（Owner 測站）

| 頁 | 重點 |
|----|------|
| U03 apply | 送出申請／無資格提示仍在 shell |
| U07–U08 sessions／edit | 列表操作、結束／重開／刪除 confirm、表單儲存 |
| U09 review | 篩選、核准／駁回確認流 |
| U13–U14 enrol | 單筆／批次 tab、預覽→確認寫入、stepper |
| U15–U16 roster | 名冊表、移除確認面板、匯出連結 |
| U17 scores | 分數儲存 sticky bar |
| U18 QR | 顯示／重新產生 |
| U19–U20 cert batch | 搜尋勾選下載 |

## 未開

Phase 5（U10–U12、U21–U23）未改。
