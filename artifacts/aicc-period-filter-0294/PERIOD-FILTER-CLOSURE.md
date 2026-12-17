# AICC Dashboard 期間篩選／0.29.4 結案紀錄

日期：2026-12-17  
狀態：已結案。Owner 實機驗收通過，已合併 `aicc/main` 並建立正式 Tag。

## Owner 結論

- Owner 已完成 `0.29.4-AICC` 實機操作驗收，確認展開／收合功能及 UX 動畫流暢。
- 正式授權 Commit、Push、PR、合併至 `aicc/main`、Annotated Tag `aicc-v0.29.4`，以及本系列結案。
- 本次只處理 AICC。不合併 Site A 或其他產品線。
- 結案不修改已驗收產品程式、不重新打包、不操作 VM、不重新部署。

## 結案範圍

| 版本 | 內容 | Owner／測試狀態 |
|---|---|---|
| 0.29.2-AICC | 統一講師與 Admin Dashboard 時間篩選、統計卡片、明細及 Excel | 本機測試通過。當時 Moodle 實機畫面 NOT VERIFIED |
| 0.29.3-AICC | 特定年度篩選；圖表標題改為「檢定應考人次」 | 本機測試通過。當時 Moodle 實機畫面 NOT VERIFIED |
| 0.29.4-AICC | 前 5 筆預覽、顯示更多／收合、UX 微互動 | Owner 實機確認展開／收合及 UX 動畫流暢；本機 harness 審查通過 |

正式收版版本：`0.29.4-AICC`（`2026121703`）。

## 驗收區分

### Owner 實際確認

- 展開／收合功能。
- UX 動畫流暢。

### 本機測試通過

- `php tools/aicc_stat_monthly_fold_test.php`：FAIL=0
- `php tools/aicc_stat_monthly_fold_static_check.php`：FAIL=0
- `php tools/aicc_dashboard_date_filter_test.php`：FAIL=0
- `php tools/aicc_r02_cohort_test.php`：FAIL=0
- `php tools/aicc_dashboard_period_cards_static_check.php`：FAIL=0
- `php tools/aicc_r02_r03_r06_static_check.php`：PASS
- 本機瀏覽器 harness：0／1／5／6／12 筆、七種篩選載入、展開後切換篩選、快速切換、鍵盤、reduced motion、桌面與手機。見 `docs/aicc/UIUX_REVIEW_0.29.4.md`。

### 尚未驗證，不得標記為通過

- 0.29.2／0.29.3 交付當時的 Moodle 實機畫面。
- 真實 iOS／Android 與跨瀏覽器矩陣。
- 連續 60fps 動畫錄影。已提供截圖 GIF 與高度取樣。
- 正式站安裝與升級。本次結案不部署。

## 版本及 ZIP

- 正式版本：`0.29.4-AICC`
- Moodle plugin version：`2026121703`
- ZIP：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-period-filter\dist\aicc\local_tm_certification_AICC_v0.29.4_20261217.zip`
- 大小：4,135,761 bytes
- SHA-256：`E2263E61CCACC765492D7FDC3248D3F05100F5EBC01C87B0B0ACEE665E47C00F`
- ZIP 反斜線路徑：0
- ZIP 是否重新打包：否
- 與工作區外掛比對：194/194 位元組一致
- 0.29.3 ZIP 仍保留，SHA-256 `96060E538186D5D43D105BA82BABE12142D02AFB7224E7E96428D689F1F564BE`
- 0.29.2 ZIP 仍保留，SHA-256 `E311DB2FCD53A42E69BF2547AE7707D9C2294FE655A36D590F83ADCFE6425E2C`

## Git 收版

- Branch：`feature/aicc-dashboard-period-filter`
- Worktree：`C:\Users\waylon.su\Desktop\tm_course_registration\aicc-period-filter`
- 收版前遠端 `aicc/main`：`690d36975bee21bae4bcf3f696c24a7bb497deb5`／`0.29.1-AICC`
- 遠端 `aicc/main` 無平行新版本，無版本衝突
- 產品 commit：`3b3a37acb08601f91143a064b48d5aca06e33470`
- PR：[#17](https://github.com/sukueichang/moodle_certification/pull/17)，已合併至 `aicc/main`
- 合併 commit：`3effdfccfe0731bfbb02e3d9fccb3b7c629b0223`
- 正式 Tag：`aicc-v0.29.4`，Annotated Tag，指向 `3effdfccfe0731bfbb02e3d9fccb3b7c629b0223`
- Tag object：`ce2ab7d9971bd201834f58e06858886ecc3e7641`
- 合併後 `aicc/main` 外掛與已驗收 ZIP：194/194 位元組一致
- 來源分支未刪除

## 後續待辦

以下 Admin 額外管理卡片規格尚未經 Owner 最終確認，不納入本次結案，不得自行開發：

- R03：累計學生／講師／考場統計定義
- R04：各縣市考場數時間篩選定義
- R05：講師資格狀態與時間篩選關係
- R06：期間新增場次文案調整

見 `docs/aicc/ADMIN_DASHBOARD_PERIOD_CARDS_PROPOSAL.md`。
