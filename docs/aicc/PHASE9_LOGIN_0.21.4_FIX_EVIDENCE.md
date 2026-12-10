# Phase 9 — 0.21.4 UI/UX runtime evidence

Date: 2026-12-09
Harness: tools/aicc_phase9_0214_runtime_test.html (+ aicc_login_ui_fixture.html)
Method: Chromium browser + CDP Runtime.evaluate (not static HTML presence checks)

## Results (13/13 PASS)

- toolbar has no Open dashboard control
- Apply / Reset / Undo retained
- ZH query/forgot computed styles match
- EN query/forgot computed styles match
- certs tab auto-switches to examinee preview
- cert thumb width live → 160px
- cert thumb width live → 300px
- sample certificate SVG present (not blank grey)
- certs gallery hides when disabled
- replay button applies is-motion-replay
- preview uses --aicc-motion=320ms
- motion duration change live-replays at 600ms
- motion disable → --aicc-motion=0ms

## Login fixture CDP (button vs anchor)

Both `查詢我的帳號` (BUTTON) and `忘記密碼` (A): height 34px, padding 0 12px, border 1px #b7c9d1, bg white, color #005f7e, font-weight 700, radius 10px.

## ZIP

- local_tm_certification_AICC_v0.21.4.zip
- SHA-256: 030ef925d76a8f86da7171e9e3774faedcc8b052e0edfb8fdf99a10d29bdeea1
- Size: 3542775
- BACKSLASH_ENTRIES: 0

## Commit

474a0015b7bbc4fc2c198ecefcbc55daecb2a8ba

