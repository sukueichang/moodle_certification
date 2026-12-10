# Phase 9 — 0.21.5 motion consistency evidence

Date: 2026-12-09
Harness: tools/aicc_phase9_0215_motion_runtime_test.html
Method: Chromium + CDP Runtime.evaluate (live shell vs Admin preview)

## Results (13/13 PASS)

- default --aicc-motion is 280ms
- live + preview KPI use aicc-enter-rise
- live + preview cert cards use aicc-enter-rise
- buttons have no entrance animation
- button transition uses 280ms (--aicc-motion)
- KPI transition not hardcoded short ms
- replay uses aicc-motion-play (same as live), not is-motion-replay
- after replay preview KPI still aicc-enter-rise
- preview --aicc-motion updates to 600ms
- live/preview same animationName+Duration at 600ms
- motion disable → preview --aicc-motion=0ms
- motion off → live entrance duration 0
- login motion independent while dash off

## ZIP

- local_tm_certification_AICC_v0.21.5.zip
- SHA-256: 1f0e4af7cdd4e1fd1ba1c4b8bbb8d49e019daac7c3feae90cf87258d0855aad9
- Size: 3543070
- BACKSLASH_ENTRIES: 0

## Commit

d59363ae7362b20aefd25518fe712de1821e527e

