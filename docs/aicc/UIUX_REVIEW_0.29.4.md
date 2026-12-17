# 0.29.4-AICC UI/UX 獨立審查

審查對象：「檢定應考人次」展開／收合與微互動。  
審查方式：實際瀏覽器開啟本機 harness，不以靜態程式檢查代替畫面驗收。  
審查環境：Chrome，桌面 1280×800，手機 390×844。  
本機審查當時 Moodle 實機三頁未授權 VM／正式站，該輪標記 **NOT VERIFIED**。其後 Owner 完成實機操作驗收，確認展開／收合功能及 UX 動畫流暢。Owner 確認不把其他未測項改寫為 PASS。

## 審查結論

本機共用元件在三個 harness 頁面的預設收合、按鈕位置、展開／收合、長條比例與下方卡片位移一致。動畫高度有連續插值，沒有瞬間切換、內容重疊或水平溢位。

審查中修正兩項：

1. 手機按鈕 `min-height: 40px` 被 `.aicc-shell .aicc-stat-monthly__toggle` 的 36px 蓋掉。已提高手機規則權重，實測高度 40px。
2. 收合後若按鈕已在畫面外，只捲回按鈕會讓按鈕頂端差 0.23px 仍在畫面外，圖表標題也看不到。改為收合後把整張圖表捲回可視範圍。複測後標題與按鈕都在畫面內。

## 畫面與互動

| 項目 | 結果 | 佐證 |
|------|------|------|
| 初次載入只顯示前 5 筆，按鈕為「顯示更多」且置中 | PASS | `23-admin-n12-collapsed-desktop.png` |
| 展開後顯示全部 12 筆，按鈕為「收合」，箭頭朝上 | PASS | `24-admin-n12-expanded-desktop.png` |
| 收合後回到前 5 筆 | PASS | `25-admin-n12-collapsed-after-rapid-desktop.png` |
| 0 筆無按鈕 | PASS | `28-admin-n0-desktop.png` |
| 1 筆無按鈕 | PASS | `29-admin-n1-desktop.png` |
| 5 筆完整顯示、無按鈕 | PASS | `30-admin-n5-desktop.png` |
| 6 筆有按鈕，展開後第 6 筆出現 | PASS | `31`／`32` |
| 講師檢定儀表板桌面收合／展開 | PASS | `33`／`34` |
| 講師我的開課桌面收合／展開 | PASS | `35`／`36` |
| 手機 Admin 收合／展開，無水平溢位 | PASS | `38`／`39` |
| 手機講師檢定儀表板、我的開課收合 | PASS | `41`／`42` |
| 按鈕淺色底、細邊框、圓角、右側 Chevron | PASS | 上列截圖 |
| 圖表與按鈕之間低對比分隔線 | PASS | 上列截圖 |
| Hover 底色加深與柔和陰影 | PASS | computed style；`26-admin-n12-hover-desktop.png` 變化很輕，符合微互動 |
| Active 微縮約 scale(0.96) | PASS | 按住量測 `scale(0.961)` |
| focus-visible、aria-expanded、aria-controls、Enter 操作 | PASS | `27-admin-n12-focus-visible-desktop.png` |
| 快速連續點擊 10 次後狀態不錯亂 | PASS | 結束為收合、高度 0、文案「顯示更多」 |
| 七種時間篩選載入後都回到收合 | PASS（harness 重新載入） | 全部／本年／本月／本週／特定年度／特定月份／自訂區間 |
| 展開後切到「本月」回到收合 | PASS | 點擊篩選晶片後重新載入 |
| 前 5 筆長條比例展開前後不變 | PASS | 36／29／36／43／50 |
| 前 5 筆長條動畫不重播 | PASS | `currentTime` 維持完成值 |
| 下方卡片隨高度移動 | PASS | 收合時 `sessionsTop` 713 → 496 |
| 高度連續插值，不是瞬間切換 | PASS | `ANIMATION_SAMPLES.md` |
| 額外列依序淡入，延遲上限 220ms | PASS | n=12 延遲 0–132ms；n=36 最後一列 220ms |
| prefers-reduced-motion | PASS | transition `0s`，30ms 內展開完成 |
| 收合後圖表與按鈕回到可視範圍 | PASS | `40-admin-n36-collapse-scroll-restore-mobile.png` |
| 三頁互動一致 | PASS（harness） | Admin／講師／我的開課共用同一 renderer、CSS、JS |
| Moodle 實機 Admin／講師／我的開課 | Owner 確認展開／收合及 UX 動畫流暢 | 本機 harness 審查當時未開 VM；其後 Owner 實機驗收 |
| 真實 Excel／明細／統計卡在 Moodle 實機回歸 | NOT VERIFIED | 本機靜態與 cohort 測試無退化；Owner 本次確認範圍未包含這項 |

## 動畫品質

- 主高度動畫使用量測後的 `max-height`，480ms，`cubic-bezier(0.22, 1, 0.36, 1)`。CSS Grid `0fr → 1fr` 在先前瀏覽器驗證無法穩定插值，因此改用等效且已能量到連續高度的作法。
- 沒有用 `display: none/block` 當主動畫。
- 收合高度：217 → 140 → 84 → 48 → 26 → 14 → 7 → 3 → 1 → 0。
- 展開高度：0 → 77 → 133 → 169 → 191 → 203 → 210 → 214 → 216 → 217。
- 未觀察到閃爍、高度跳動、內容重疊或突兀的整頁跳動。
- GIF：`artifacts/aicc-monthly-fold-0294/monthly-fold-expand-collapse.gif`。這是實際截圖組成的前後狀態，不是 60fps 錄影。逐幀流暢度以高度取樣為準。

## 未完成項

- Owner 已確認 Moodle 實機展開／收合功能及 UX 動畫流暢
- 真實資料的七種篩選統計結果實機畫面：NOT VERIFIED（harness 只驗證切換後回到收合；期間口径由既有日期測試覆蓋）
- 連續動畫錄影：NOT VERIFIED；已提供截圖 GIF 與高度取樣
- 真實 Excel／明細／統計卡實機回歸：NOT VERIFIED
