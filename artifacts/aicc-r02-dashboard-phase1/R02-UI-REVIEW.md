# AICC R02 Phase-1 — Independent UI/UX Review (Live QA screenshots)

- Date: 2026-12-16
- Reviewer: independent (did not implement; no product code modified)
- Scope: live Moodle QA screenshots (not a static prototype)

## Files reviewed (17/17)

qa-instruct-dashboard-en, -all-en, -year-en, -zh, -mobile-zh;
qa-my-courses-en, -year-en, -attempts-detail-en, -rate-detail-en, -zh, -mobile-zh;
qa-materials-instructor-en, -instructor-zh-mobile, -student-en, -student-zh-mobile;
qa-student-dashboard-mobile-en, -student-dashboard-zh-mobile (all `.png`).

## Verdict: PASS WITH NOTES — P1 count: 0

## Checklist

| Item | Result | Notes |
|---|---|---|
| Information density | Pass | 4 KPI cards, chart and level panel fit one desktop viewport on both pages. |
| Readable stats | Pass | Teal large figures are clear. Rate note is small (see P2-1). |
| Spacing | Pass | Consistent card gaps and padding. |
| Overflow | Pass (visible) | No horizontal overflow in the visible areas. Detail table is tight on mobile (P2-3). |
| AICC visual consistency | Pass | Dark teal shell, light work area, teal KPIs and green left accent are consistent. |
| Mobile operability | Pass | Hamburger menu, wrapped chips and stacked cards. Touch targets are adequate. |
| Rate note | Pass | EN "Calculated from the eventual pass result of first-time candidates" and ZH "依首次應考者之最終通過結果計算" appear on the rate card in dashboard and my-courses. Label changes All → "Pass rate" and chip → "Period pass rate". |
| Monthly chart | Pass | Titled "Monthly certification attempts" (dashboard EN), "Monthly attempts" per the My courses spec, and 每月應考人次 (ZH). Follows the chip (year view shows 2026 only). |
| Level results | Pass | Basic 26/38 · 68.4%; Intermediate and Advanced show 0/x · — or 0.0%, with no denied state. Follows the chip. |
| Session list | Pass | My courses keeps the session list below the stats. Roster, Enter scores and Delete actions are intact. |
| Materials cards | Pass | Level cards with a File tag, dashed empty states and a full-width Download button. EN/ZH and instructor/student are identical, as intended. |
| EN/ZH | Pass | The ZH title is AI協作型機器人能力檢定, with no 機械手臂. No truncation seen. |
| Spec: dashboard cards not clickable, no Excel | Pass | No "Click for details" and no Export. |
| Spec: My courses cards clickable, Excel present | Pass | "Click for details" is shown, and Export Excel is present. |
| Spec: cumulative cards ignore chip | Pass | Dashboard year view keeps 15/40/26. Rate (65.7%), monthly and levels change. |

## Findings

### P1
None.

### P2
1. The rate note (~7–8px, grey) is very small and low contrast on desktop, particularly on the dashboard and in My courses. Raise it to ≥11px and darken the colour. It is acceptable on mobile.
2. EN session dates use an ambiguous `dd/mm/yy` format (e.g. 11/12/26), while ZH uses 2026/12/11. Consider an unambiguous format such as 11 Dec 2026.
3. In the mobile detail panel (attempts/rate), the 5-column table is cramped. "Result" sits at the right edge, and the visible rows suggest tight or clipped columns. Use a horizontal scroll wrapper or a stacked-row layout. Also, the detail opens below Export Excel, so users must scroll to find it. Consider scroll-into-view.
4. In the mobile header, the role badge, avatar and status chips are centre/right aligned inconsistently (dashboard zh and student EN) and don't align with the left-aligned title. Left-align or right-align them as one group.
5. In My courses the chart panels use a heavier drop shadow and an "Export Excel" button that floats between the cards and the chart, while the dashboard uses flat cards. Align the shadow style and place Export in a toolbar row.

### P3
1. The monthly bar scale is dominated by outliers (26 in 2026-02), so small months look like stubs. Consider a note or a non-linear minimum bar width.
2. In the "All" view there are 8+ month rows with no year grouping. It would be cleaner to trim or scroll.
3. Session names are all "[Basic] Certification Course", so rows are hard to distinguish on the dashboard. The My courses `#id` helps, but the dashboard has none.
4. The "Click for details" hint is low-emphasis grey. A chevron or underline would improve affordance.
5. The "Certification dashboard" nav label wraps to two lines in the EN sidebar.
6. The instructor name order differs between EN and ZH greetings (data-driven; no action needed).
7. The `.aicc-panel` blue tag in the attempts-detail screenshot is a DevTools/hover artefact, not product UI.

## Residual not verified

- No production device or real-hardware testing; only the screenshot viewports provided.
- The mobile screenshots are cropped at the top of the page, so the mobile rate note, monthly chart, level panel and session list were not seen.
- The date picker (Specific month / Custom range), hover states, focus states and keyboard navigation were not visible.
- The Intermediate/Advanced 0/0 state is assumed to be due to only the Basic course being mapped, per the spec notes.
- The Excel file content was not inspected.
- The tablet breakpoint and long-name/large-number overflow were not covered.
