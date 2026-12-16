# P0-Review — AICC Admin Dashboard Analytics（獨立審查）

## 1. Review metadata

| 項目 | 內容 |
|---|---|
| 日期 | 2026-12-12 |
| 審查角色 | Independent reviewer（未修改正式外掛 PHP/CSS；僅修正 Prototype 一項規格違規） |
| 方法 | 閱讀 `prototype/index.html` + `P0-Owner-Decisions.md` + `P0-Metric-Matrix.md`（支援總覽）+ `P0-Filter-Export-Matrix.md` 對照；**實際以 Read 工具檢視** 7 張截圖；並以瀏覽器開啟 `http://127.0.0.1:8765/index.html` 抽樣互動驗證 |
| 截圖 | `desktop-overview.png`, `desktop-instructors.png`, `desktop-students.png`, `desktop-sessions-this-year.png`, `desktop-certs.png`, `mobile-overview.png`, `mobile-sessions.png` |
| 審查對象 | `artifacts/aicc-admin-dashboard-p0/prototype/index.html`（Offline HTML Mock） |

---

## 2. Spec #1–#14 verdict table

| Spec | 內容摘要 | 判定 | 一句證據 |
|---|---|---|---|
| #1 | Architecture B：內部頁籤 | **PASS** | 7 個內頁籤（總覽／學生／講師／考場／場次／檢定成果／證書）置於同一 Admin Dashboard 殼層，側欄僅「統計儀表板」為分析入口 |
| #2 | Overview C：完整 | **PASS** | 累計 KPI、期間新增、檢定／證書摘要、時間趨勢（月／年）、級別／地區分布、講師推動與考場使用摘要、行政管理 4 項齊備 |
| #3 | Students B：進階（排除補考／跨講師／考場／學校分布） | **PASS** | 人數／人次、級別報名、趨勢與明細在範圍內；未見補考、跨講師、考場或學校分布圖 |
| #4 | Instructors C：完整 | **PARTIAL** | 累計／新增、效期、活躍、趨勢、地區／機構、明細含場次／報名／應考／通過率／證書／級別分布；但缺少「待設定（pending）」獨立標籤（OD-02） |
| #5 | Venues B：進階（無地圖／考場通過率／證書／級別場次分析） | **PARTIAL** | 無地圖、無考場通過率／證書／級別場次分析；累計／活躍／縣市／趨勢／明細符合 B；明細缺 `venues.active` 啟用狀態欄（OD-05 建議） |
| #6 | Sessions A：基礎（僅級別／狀態計數） | **PASS** | KPI＋各級別場次＋各狀態場次＋明細；無額外分析圖表 |
| #7 | Results+Certs A：基礎；排除待核發 | **PASS** | 檢定成果 5 項人次／通過率（分母不含待定）；證書明示「不含待核發／僅計已核發」；無 receivable／pending-issue 指標 |
| #8 | Admin ops A：僅總覽精簡 4 項；點擊→既有頁；無通知／待辦 | **PASS** | 總覽「即將 30 天／進行中／講師即將到期 30 天／已到期」；點擊 toast「將導向既有管理頁（示意）」；無通知／todos |
| #9 | Time filter B：進階；累計／即時忽略期間並標示 | **PASS** | 全部歷史／本月／本季／本年度／近 12 月／指定年／月／自訂＋圖表月／年粒度；無 YoY／成長比較；累計卡「全歷史累計」、ops「即時狀態 · 不受期間篩選」 |
| #10 | Filters A：關鍵字＋時間＋單選＋清除全部＋AND；無多選／儲存／跨頁籤保留 | **PASS**（審查時曾 FAIL，已修） | 瀏覽器確認切頁曾保留時間／縣市；已改為切換頁籤時重置篩選至預設（見 §7） |
| #11 | Excel B：既有業務欄；單一 xlsx 單 sheet；原型 mock OK | **PASS** | 各頁籤「匯出 Excel（示意）」toast 說明不實際下載；範圍＝目前篩選結果 |
| #12 | History A：統一統計 | **PASS** | 全站 mock 同源聚合；歷史區間與「全部歷史」同一套邏輯 |
| #13 | Logic A：最小開發 | **PASS** | 純離線 HTML／JS Mock；未引入新資料表／欄位／第三方套件 |
| #14 | Testing B：標準 | **PARTIAL** | 本審查＋截圖＋瀏覽器抽樣完成；無自動化回歸腳本（P0 原型可接受，正式 P1 需補） |

---

## 3. Issues found

| ID | 嚴重度 | 說明 | 修訂狀態 |
|---|---|---|---|
| I-01 | **P1** | Spec #10：切換頁籤時時間／關鍵字／級別／縣市等篩選會跨頁籤保留（瀏覽器：總覽設「本年度」+「台北市」→ 證書頁仍套用，出現 0 張證書）。 | **已修**：切頁呼叫 `resetFiltersToDefault()` |
| I-02 | **P2** | 講師明細：期間內「場次」有套用期間篩選，但「報名(人/次)／應考(人/次)／通過率／證書數／級別分布」為全歷史 enrich 值，期間語意不一致。 | 未修（屬正式口徑／原型示意；建議 P1 一律期間化或明確標「全歷史」） |
| I-03 | **P2** | 講師效期僅 valid／expiring／expired；OD-02／Filter Matrix 要求 `pending`（待設定取證日）獨立標籤，不併入已到期。 | 未修（需 Owner 確認 OD-02 後補 mock／正式邏輯） |
| I-04 | **P2** | 考場明細缺 `active`（後台啟用）欄；OD-05 建議明細同時保留啟用狀態與活躍（有場次）定義。 | 未修 |
| I-05 | **P2** | 學生「通過／未通過人數」對 pass／fail 分別 `uniq`，同一人先未通過後通過會同時計入兩邊（瀏覽器本年度見 16/12，應考人數僅 19）。已有 OD-07 badge，但仍易誤導。 | 未修（等 OD-07）；建議副標改「人次」或改為建議口徑 B 並標「不重複人數」 |
| I-06 | **P3** | 證書頁除「已核發數」外另有「累計已核發／初中高／涉及學生數」— 超出 Metric Matrix 證書頁 1 項指標（輕微超範圍，但仍排除待核發）。 | 未修（見 §4） |
| I-07 | **P3** | 場次頁「進行中／即將」副標寫「即時推導」，實際計數來自期間篩選後的 `list`（與總覽 ops 的真正即時不同）。 | 未修；建議改副標「期間內狀態」或拆即時 KPI |
| I-08 | **P3** | 講師明細欄位多（14 欄），桌面需橫向捲動；行動裝置同樣依賴 `overflow:auto`（可接受但偏擠）。 | 未修 |
| I-09 | **P3** | 行動版篩選列直向堆疊後，首屏幾乎只見篩選＋少數 KPI（`mobile-overview`／`mobile-sessions`），內容需大幅下捲。 | 未修（可用摺疊篩選優化，非阻擋） |

---

## 4. Over-development notes

- **證書頁額外 KPI（I-06）**：Spec #7 為 A－基礎且 Matrix 僅 1 項「已核發證書數量」。原型加「累計／級別拆分／涉及學生」屬輕微 scope creep，但**未**加入待核發／receivable，不構成 #7 排除項違規。
- **總覽趨勢同時有 SVG sparkline + 長條列表**：仍屬 Overview C 允許的時間趨勢呈現，不判超標。
- **未發現**以下禁止項：YoY／成長比較、地圖、考場通過率分析、學生補考／跨講師分布、通知／待辦中心、多選／儲存篩選、多工作表 Excel。
- 整體開發深度與「最小開發／沿用 `instructor_stats` 口徑」方向一致；超標僅輕微。

---

## 5. Mobile / desktop visual findings

### Desktop
- 殼層（深色側欄、`--blue/#005f7e`、`--green/#74b42a`、卡片圓角、內頁籤）符合 AICC Admin 設計語言；Mock 標示清楚（`Prototype / Mock Data`、`Offline HTML`、側欄「虛構資料」）。
- KPI 網格 4 欄、圖表 2 欄在桌面可讀；總覽資訊密度高但分區清楚。
- 講師／學生／場次等寬表有 `min-width:720px` + 橫向捲動，無明顯遮擋。
- OD badges（OD-01／02／03／04／05／06／07）於相關 KPI／區段可見，利於 Owner 決策對照。

### Mobile（截圖 + CSS `@media`）
- ≤900px 側欄收合＋漢堡選單；頁籤自動換行，無水平溢出。
- ≤640px KPI／篩選改單欄，可用。
- 首屏被篩選列佔用偏多（I-09）；表格依賴橫向捲動（預期行為）。
- 未觀察到文字互相遮擋或點擊目標明顯重疊。

### Mock / PII
- Email 為 `mock.*@example.edu.tw`／`demo.org.tw`／`fictional.tw`；姓名為常見中文組合假資料；無身分證／密碼／token。符合「明確 Mock、無真實 PII」。

---

## 6. Unverified items

| 項目 | 原因 |
|---|---|
| 正式 PHP 與 `instructor_stats` 數值 100% 一致 | 本階段僅 Prototype Mock，無法對真實 DB 對帳 |
| Excel 實際 `.xlsx` 單 sheet／欄位／敏感欄排除 | 原型僅 toast 示意；正式實作依 OD-08／Filter Matrix |
| 行政管理點擊後真實 `admin/sessions.php?state=`／`instructors.php?expstatus=` | 原型 mock；OD-06 註明 P1 才補 GET 參數 |
| 全部時間模式 × 全部頁籤的組合回歸 | 瀏覽器抽樣（本年度、縣市、切頁、清除）；其餘依程式碼靜態審查 |
| 截圖 `desktop-certs.png` 與「本年度」核發日細節 | 瀏覽器驗證期間篩選有效；截圖當下篩選狀態可能與抽樣不同 |

---

## 7. Prototype fixes made by reviewer

僅修改 `prototype/index.html`（未動正式外掛）：

1. **Spec #10 跨頁籤篩選保留（P1）**  
   - 新增 `resetFiltersToDefault()`。  
   - 切換頁籤時重置時間／粒度／關鍵字／級別／狀態／縣市／結果至預設（`全部歷史` 等）。  
   - 「清除全部」改呼叫同一函式，避免邏輯分叉。  
   - 同頁籤重複點擊不重置（`if(next===state.tab) return`）。

---

## 8. Metrics / inventory grounding（摘要）

- NEEDS_DECISION 指標多以 OD badge 標示（OD-01 學生母體、OD-02 講師活躍／新增、OD-03 證書歸屬、OD-04 地區／機構、OD-05 考場計數、OD-06 場次狀態、OD-07 通過率／人數）。
- 通過率示意採「通過／(通過+未通過)、待定不入分母」— 與 `instructor_stats` 分母精神一致（正式需 100% 沿用引擎）。
- 人數 vs 人次：學生／講師頁有「人／次」並列；檢定成果頁以人次為主（Spec #7 A）正確。
- Matrix 合計 50 指標、0 UNSUPPORTED；原型覆蓋各頁籤主路徑，未宣稱已解 OD。

---

## 9. Final recommendation

### **READY FOR OWNER REVIEW**

P1 跨頁籤篩選違規已於 Prototype 修正。剩餘 **P2×4** 多屬 OD-02／05／07 待 Owner 確認或 P1 正式口徑一致化，**不阻擋**將本 Prototype＋矩陣＋決策文件送交 Owner 審查。

建議 Owner 優先確認：OD-01、OD-02（含 pending）、OD-05（列計數 vs venuecode；明細保留 active）、OD-07（學生通過人數口徑），再進入 P1。

---

*審查結束。*
