# Phase 0–7 最終進度矩陣（AICC UI）

| Phase | 範圍 | 狀態 | 最終版本 | 證據 |
|-------|------|------|----------|------|
| 0 | 盤點／隔離／契約 | Done | — | `C0_INVENTORY.md`、`AICC_SCOPE_AND_ISOLATION.md` |
| 1 | Design System | **驗收** | `0.14.0`→`0.14.1` | `ACCEPTANCE_P1_P2.md` |
| 2 | Admin 外觀後台 | **驗收** | `0.14.1-AICC` | `APPEARANCE_ADMIN.md` |
| 3 | 學員 U04–U06 | **驗收** | `0.15.0-AICC` | `ACCEPTANCE_P3.md` |
| 4 | 營運 U03/U07–U20 | **驗收** | `0.16.1-AICC` | `ACCEPTANCE_P4.md`（含圖示 Hotfix） |
| 5 | Admin 工具 U10–12/U21–23 | **驗收** | `0.17.1-AICC` | `ACCEPTANCE_P5.md`（含 U22 Hotfix） |
| 6 | 設定中心 U24–U29 | **工程完成** | `0.18.0`→`0.18.1` | `TEST_EVIDENCE_P6_P7.md` |
| 7 | 全站整合／回歸 | **工程完成**（實機 PENDING_SITE；含 Sidebar Hotfix） | `0.18.1-AICC` | `PENDING_SITE_P6_P7.md`、`TEST_EVIDENCE_RC_HOTFIX_SHELL_TOGGLE.md` |

## RC 交付

| 項目 | 值 |
|------|-----|
| 版本 | `0.18.2-AICC`（`2026120819`） |
| 分支 | `feature/aicc-dashboard-ui-preview` |
| ZIP（唯一／覆寫更新） | `dist/aicc/local_tm_certification_AICC_UI-test-RC.zip` |
| 合併政策 | Owner 最終驗收前 **不** 合併 `aicc/main`、不打正式 Release Tag、不部署正式站 |

## 明確不做

- 不修改 Moodle 核心
- 不修改 Grok Theme
- 不影響原始檢定站
- 不覆蓋歷史 ZIP
