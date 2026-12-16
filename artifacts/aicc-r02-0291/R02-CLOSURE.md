# AICC R02／0.29.1 結案紀錄

日期：2026-12-16  
狀態：已結案。Owner 最終實機複驗通過，已合併 `aicc/main` 並建立正式 Tag。

## Owner 結論

- Owner 已完成 `0.29.1-AICC` 最終實機複驗，九項複驗全部通過，確認目前版本功能及 UI 無問題。
- 正式授權 GitHub Push、PR、合併至 `aicc/main`、Annotated Tag `aicc-v0.29.1`，以及 R02 開發結案。
- 本次只處理 AICC／Site B。不合併 Site A 或其他產品線。
- 結案不修改功能程式、不升版、不重新打包、不操作 VM、不重新部署。

## 規格與驗收矩陣

| 編號 | 項目 | 最終狀態 |
|---|---|---|
| R02-01 | 檢定人次去重與首次有效應考日 | Owner 驗收通過 |
| R02-02 | 每月應考人次 | Owner 驗收通過 |
| R02-03 | 通過人次歸首次通過日 | Owner 驗收通過 |
| R02-04 | 講師全站 Dashboard | Owner 驗收通過 |
| R02-05 | 我的開課個人統計 | Owner 驗收通過 |
| R02-06 | Admin 共用全站 Dashboard | Owner 驗收通過 |
| R02-07 | Admin 精簡管理統計 | Owner 驗收通過 |
| R02-08 | 先全歷史去重再套時間篩選 | Owner 驗收通過 |
| R02-09 | 分階段交付 | Owner 驗收通過 |
| R02-10 | 中英文用詞 | Owner 驗收通過 |
| R02-11 | 檢定學生教材 | Owner 驗收通過 |
| R02-12 | 我的開課期間卡、明細、Excel | Owner 驗收通過 |
| R02-13 | Admin Dashboard 卡片樣式 | Owner 驗收通過 |
| R02-14 | 考場維護列表整併 | DEFERRED，維持現況，不阻擋結案 |
| R02-15 | 高級檢定成果 | CLOSED，不修改 |
| R02-16 | 講師刪除場次按鈕顯示條件 | Owner 實機複驗通過 |
| R02-17 | 新增場次按鈕位置 | Owner 實機複驗通過 |
| R02-18 | 全站左側 Panel 統一 | Owner 實機複驗通過 |

## 實際測試通過項目

以下只記錄既有證據中已實際執行且通過的項目，不擴大成未做的測試。

- 第一階段 cohort／教材政策／本機講師 Dashboard 與我的開課 UI：見 `artifacts/aicc-r02-dashboard-phase1/R02-TEST-MATRIX.md`。
- R02-12 我的開課期間卡：見 `artifacts/aicc-r02-phase2/R02-12-TEST.md`。
- 0.29.0 Admin Dashboard、管理統計、篩選與 Excel 本機檢查：見 `artifacts/aicc-r02-phase2/R02-PHASE2-CHECKS.md`。
- 0.29.1 本機專項：Admin／講師卡片、刪除按鈕顯示與直接 URL 拒絕、新增場次入口、Admin／講師／學員選單、英文選單、學員未授權 URL。見 `R02-0291-TEST.md`。
- 獨立審查：0.29.1 程式、權限及刪除安全、Panel、UI 截圖審查。見 `R02-0291-REVIEW.md`。
- Owner 最終實機複驗：九項全部通過。

## 尚未驗證的個別技術項目

這些項目維持 NOT VERIFIED，不補寫為 PASS。

- 本機未安裝 `zh_cn` 語言包，簡中實機畫面。
- 本機沒有純審核、非管理帳號；純審核選單與合格考場 ACL 既有差異。
- 除網站管理員外的多角色組合。
- 0.29.1 本機未重新執行：CAPTCHA 拼圖完成、實際刪除交易、Excel 匯出、名冊成績寫入、教材檔案內容、密碼同步。
- 學員手機選單。
- 真實 iOS／Android 與跨瀏覽器矩陣。
- 0.29.0 本機當時未驗證項，例如遷移帳號實機日期、空白考場代碼實機列、跨站密碼同步、中級／高級教材實際檔案。見 `artifacts/aicc-r02-phase2/R02-PHASE2-DELIVERY.md` 第 12 節。
- 第一階段本機當時的跨站密碼同步、中級／高級教材實際檔案。見 `R02-TEST-MATRIX.md`。

## 版本及 ZIP

- 正式版本：`0.29.1-AICC`
- Moodle plugin version：`2026121612`
- 已驗收產品 commit：`d3057e3efdb711b4c52d5bc9bbdd9405725c36b5`
- ZIP：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02\dist\aicc\local_tm_certification_AICC_v0.29.1_20261216.zip`
- 大小：4,131,228 bytes
- SHA-256：`94F37C9D6E45AFFF5B09B2592C0D0A3425FDC6F6E61F6BA314983805E3A563CC`
- ZIP 是否重新打包：否
- 與產品 commit 換行正規化比對：193/193
- 0.29.0 ZIP 仍保留，SHA-256 `E9B46DC9AF48BDA7DD8AA37B92A56C7EEECDE0B045E6C6E2654E2A41821460A7`
- 0.27.5 密碼同步及其他既有 AICC 功能完整保留

## Git 收版

- Branch：`feature/aicc-r02-dashboard-phase1`
- Worktree：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-r02`
- 收版前遠端 `aicc/main`：`8ea8f783c9b705beef565f86edb25083e00d8588`
- PR：[#15](https://github.com/sukueichang/moodle_certification/pull/15)，已合併至 `aicc/main`
- 合併 commit：`d3f9ddafd1d99da74837f85ce3b9b5187a4efb60`
- 正式 Tag：`aicc-v0.29.1`，Annotated Tag，指向 `d3f9ddafd1d99da74837f85ce3b9b5187a4efb60`
- Tag 外掛內容與已驗收 ZIP 換行正規化後 193/193 一致
- VM／重新部署：未執行
