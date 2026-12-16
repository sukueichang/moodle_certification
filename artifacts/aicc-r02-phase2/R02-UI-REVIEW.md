# AICC R02 Phase-2 — Independent UI/UX Review (Live QA screenshots)

- Date: 2026-12-16
- Reviewer: independent (did not implement; no product code modified; no commit)
- Scope: live Moodle QA screenshots of the Admin Dashboard and management pages, not a static prototype
- Environment: local QA `http://127.0.0.1:8080`, Traditional Chinese (`zh_tw`), year filter
- Live check: browser was already signed in as User Admin. Used only to inspect below-the-fold dashboard sections and mobile table overflow that the provided viewport captures cropped. No credentials requested or recorded.

## Files reviewed (7/7)

| File | Viewport | Page |
|---|---|---|
| `admin-dashboard-desktop-year-zh-final.png` | 1920×1080 | Admin dashboard, 本年 |
| `admin-dashboard-mobile-year-zh-final.png` | 390×844 | Admin dashboard, 本年 |
| `admin-students-year-new-desktop-zh.png` | 1920×1080 | 學生明細, 本年 + 只看期間新增 |
| `admin-students-mobile-year-new-zh.png` | 390×844 | 學生明細, 本年 + 只看期間新增 |
| `admin-instructors-year-new-list-zh.png` | 1920×1080 | 講師等級授權與效期, 本年 + 只看期間新增 |
| `admin-venues-year-active-list-zh.png` | 1920×1080 | 考場維護, 本年 + 活躍 |
| `admin-sessions-year-ended-zh.png` | 1920×1080 | 檢定場次, 本年 + 已結束 |

## Verdict: PASS WITH NOTES — P1 count: 0

The live Admin Dashboard is one stacked page. Shared cards, time filter, monthly chart, level results, management cards, and the session list are present and readable on desktop and mobile. Management pages keep the original maintenance actions and add filters/export without hiding that UI. Labels on the reviewed AICC surfaces are Traditional Chinese. Cancelled certificate-stat and todo blocks are absent.

Notes below are P2/P3. None of them block the phase-2 UI checks.

## Checklist

| Item | Result | Evidence |
|---|---|---|
| Admin dashboard is one page, not a seven-tab prototype | Pass | Desktop year capture shows 時間篩選, four shared cards, 每月應考人次, 各檢定等級成果, and the start of 管理統計 on one `/my/` page. No tab strip. Live full-page view continues into the remaining management cards and 所有檢定場次. Old P0 tabs (總覽 / 學生 / 講師 / 考場 / 場次 / 檢定成果 / 證書) are not present. |
| Shared cards readable on desktop and mobile | Pass | Desktop 本年: 累積檢定場次 15, 累積檢定人次 40, 累積通過人次 26, 期間通過率 65.7%, each with 點擊查看明細. Mobile stacks the same cards at full work-area width. Rate note is readable on mobile. |
| Time filter readable on desktop and mobile | Pass | Chips 全部 / 本年 / 本月 / 本週 / 特定月份 / 自訂區間. 本年 is the selected teal chip on every reviewed year view. Mobile wraps chips onto two rows without clipping. |
| Monthly chart readable on desktop and mobile | Pass | Title 每月應考人次. Year view months 2026-01=2, 2026-02=26, 2026-04=5, 2026-12=2. Mobile bars and values remain aligned. |
| Level results readable on desktop and mobile | Pass | 初級 23/35 · 65.7%; 中級 0/0 · —; 高級 0/0 · —. Desktop side panel and mobile stacked rows are both readable. |
| Management cards readable on desktop and mobile | Pass | Desktop first viewport shows 累計學生人數 60 and 期間新增學生 56; live scroll shows the full 16-card grid plus 各級別場次數 and 各縣市考場數. Mobile stacks each management card. |
| Session list readable on desktop and mobile | Pass (live supplement) | Provided dashboard screenshots crop above the list. Live year view shows 10 session cards with date, level, instructor, venue, headcount, status, 名單 and 輸入成績. Mobile wraps the meta line and keeps both actions tappable. |
| Management pages keep existing edit actions | Pass | Instructors: 儲存效期設定, level checkboxes, 取得證書日, 儲存變更. Venues: 新增／編輯考場, 儲存考場, 取消, 編修, 刪除. Sessions: 建立場次, 編修, 學員名單, 重新開啟, 刪除場次. Students is a drill-down list; filters/export do not replace a missing maintenance form. |
| Filters/export added without hiding original maintenance UI | Pass | Each reviewed management page adds 時間篩選, search, 搜尋 / 清除 / 匯出 Excel, and page-specific filters. Instructors keep the validity settings card above the list. Venues keep the add/edit form above the list. Sessions keep the action column. |
| Labels Traditional Chinese and consistent | Pass with notes | Page titles, chips, card names, buttons, and table headers are zh_tw. Residual mixed/English tokens are listed under P2. |
| No cancelled certificate-stat or todo blocks | Pass | No 證書統計 panel, no 行政待辦 / 待辦事項 block, no pending-review KPI trio from the old P0 inventory. 證書批次下載 remains a sidebar/action link, not a dashboard stats block. Moodle default side blocks (時間軸, 私人檔案, 線上使用者, 最新消息, 行事曆) are still on `/my/`. |

## Findings

### P1

None.

### P2

1. **Mobile student table is cramped and hides 資料來源 until horizontal scroll.** On `admin-students-mobile-year-new-zh.png`, 考生編號 and 原始日期 wrap to stacked characters (`考 / 生 / 編 / 號`, `2026 / 年 / 02月 / 2日`). Live 390px measurement: wrap width 278px, table 354px, 資料來源 starts off the right edge. The column is reachable by scrolling `.aicc-table-wrap`, but the provided screenshot shows no scrollbar cue. Prefer a stacked-row layout or sticky first column plus a visible overflow hint.

2. **Desktop rate note is still small and low-contrast.** On the shared 期間通過率 card, 「依首次應考者之最終通過結果計算」 is grey microcopy under 65.7%. Same issue as phase-1. Raise size and contrast.

3. **學生明細 資料來源 uses raw English keys.** Desktop table values are `enrol, attendance`, and live rows also show `role, candidate, enrol`. On a Traditional Chinese admin page these should be localized labels such as 報名 / 點名 / 角色 / 考生.

4. **Instructor maintenance label mixes English.** The form shows 「Renew 證書日」 beside 「取得證書日」. Use a Traditional Chinese label, e.g. 展延證書日.

5. **Dashboard county summary uses English city names.** Live year view: 「各縣市考場數：Kaohsiung 1 · Taipei 8 · 未填縣市 1」. If stored city values are English, still present Chinese display names for the zh_tw dashboard.

6. **Session date formatting is inconsistent.** Dashboard and session list mix `2026/12/11`, `2026/12/9`, `2026/09/1`, and `2026/08/2`. Session management also mixes 24-hour start times with 上午 / 下午 end times (`2026/01/15 09:00 - 上午 10:00`). Use one padded date and one time style.

7. **學生明細 leaves 檢定儀表板 highlighted in the sidebar.** Desktop and mobile student captures show the dashboard nav item active while the page title is 學生明細. Highlight the actual current destination, or add 學生明細 to the nav if it is a standing page.

8. **Desktop year dashboard capture clips 管理統計 numbers at the fold.** The provided 1920×1080 screenshot shows the first management-card row, but 累計講師人數 / 期間新增講師 values sit on the bottom edge. This is a density/fold issue, not missing data; live scroll shows 7 and 4. Consider slightly tighter chart/card spacing so the first management row is fully readable without scrolling.

### P3

1. Session names are all `[Basic] Certification Course`, so rows are hard to tell apart except by time and instructor.
2. Mobile dashboard first viewport shows only the first two shared cards. Remaining cards, chart, levels, management grid, and session list require scrolling; stacking itself is fine.
3. 學生明細 has no visible result count or pagination in the provided desktop capture.
4. Shared card icons render as empty teal squares on desktop and mobile.
5. Sidebar item 「Dashboard 顯示」 keeps an English word in an otherwise Traditional Chinese menu.
6. Moodle chrome still includes the English string 「Hide my online status from other users」 and footer 「Data retention summary」. These are core blocks, not AICC dashboard copy.
7. Live mobile 檢定場次 table wraps 「檢定等級」 one character per line and needs horizontal scroll to reach 編修 / 學員名單 / 重新開啟 / 刪除場次. Filters and 建立場次 remain visible. This was not in the provided screenshot set.

## Residual not verified / not visible in the provided screenshots

- Desktop dashboard session list, remaining management cards after the first row, county/level summary lines: below the 1920×1080 crop. Confirmed only by live scroll.
- Mobile dashboard: provided capture stops at the second shared card. Chart, level results, management cards, and session list were confirmed only by live 390×844 scroll.
- 特定月份 and 自訂區間 date pickers, and any month/custom-range layouts.
- Card drill-down detail panels after 點擊查看明細.
- Filter chips other than 本年 (全部 / 本月 / 本週 / 特定月份 / 自訂區間 visual states).
- Instructor, venue, and session pages on mobile: not in the provided screenshot set. Live session mobile was spot-checked only.
- Venue add/edit form top fields: the provided venues capture starts at the lower form (通過日期 / 儲存考場) and the filtered list. Live page still shows the full 新增／編輯考場 form above.
- English (`en`) Admin Dashboard.
- Hover, focus, keyboard order, and real-device iOS/Android.
- Tablet breakpoint, long names, and large-number overflow.
- Excel file contents and download success.
- Search submit behaviour and empty-result states.
- Production hardware; review used Chromium against local QA plus the supplied PNGs.

## Method note

Primary evidence is the seven supplied PNGs. Live admin pages were opened only after confirming an existing User Admin session. The live year dashboard matched the supplied desktop/mobile year captures for cards, chart, levels, and the visible 管理統計 start.
