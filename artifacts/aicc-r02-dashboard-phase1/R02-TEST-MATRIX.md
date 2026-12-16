# R02 第一階段測試及驗收矩陣

日期：2026-12-16  
環境：本機 QA `http://127.0.0.1:8080`，PHP 7.2.34。非正式站。

| ID | 項目 | 方法 | 結果 |
|---|---|---|---|
| T-C1 | 已通過後再考 | `tools/aicc_r02_cohort_test.php` PHP 7.2 | PASS |
| T-C2 | 跨年重考才通過；2025 通過率可更新；等級列分子用 ever-passed | 同上 | PASS |
| T-C3 | 不同級別 | 同上 | PASS |
| T-RATE | 期間通過率用曾經通過，可更新且 ≤100% | 同上 | PASS |
| T-ZERO | 零分母 | 同上 | PASS |
| T-POL | 教材政策：考生身分全級、封鎖帳號、講師專區 | `tools/aicc_material_center_policy_test.php` | PASS 37/37 |
| T-0232 | 既有教材／登入回歸（政策段） | `tools/aicc_0232_regression_test.php` | PASS 14/14 |
| T-0233-VER | 舊測試釘死 0.23.4 版本字串 | `tools/aicc_0233_regression_test.php` | 版本釘選 FAIL（預期，非功能回歸） |
| T-PHP72 | 變更 PHP `php -l` | PHP 7.2.34 | PASS |
| T-LANG | 外掛語言包與外掛檔舊稱掃描 | 檔案掃描 | 外掛內無「機械手臂／AI Cobot」 |
| T-UI-HOME | 講師儀表板全站、卡片不可點、無 Excel；`/my/?aicc_period=year` 累積 15/40/26、期間通過率 65.7%、初級 23/35 · 65.7% | 本機瀏覽器 | PASS |
| T-UI-MINE | 我的開課本年：累積 5/4/2、期間通過率 33.3%、初級 1/3 · 33.3%、每月 2026-01/12 | 本機瀏覽器 | PASS |
| T-UI-MOBILE | 講師儀表板與我的開課手機：註記、月圖、等級、場次操作可捲動到達 | 本機 390px | PASS |
| T-ACL | 學員／訪客不可匯出；訪客教材導向登入；非檢定學生教材拒絕；學員不可看講師專區；未選課可下載已對應教材；筆試仍要求選課 | 本機 HTTP | PASS（證據在 `http/`） |
| T-XLSX | 講師本年匯出單一 xlsx | 本機 HTTP | PASS；公式注入由程式與審查確認 |
| T-BRIDGE | 跨站密碼同步 | 本機無完整兩站正式環境 | NOT VERIFIED（Owner 實機） |
| T-MAP | 中級／高級教材實際檔案 | 本機僅對應初級課程 | NOT VERIFIED（Owner 對應課程後實機） |
| T-ADMIN | Admin 第二階段 | — | DEFERRED |

未驗證不得寫成正式站 PASS。

## Owner 最終狀態（2026-12-16）

Owner 已完成 `0.29.1-AICC` 最終實機複驗，九項複驗全部通過。R02-01～R02-13、R02-16～R02-18 驗收通過。R02-14 暫緩。R02-15 結案。

上表本機結果維持原紀錄。本機當時的 NOT VERIFIED 項，不因 Owner 九項複驗通過而改寫為測試 PASS。個別未驗證清單見 `artifacts/aicc-r02-0291/R02-CLOSURE.md`。
