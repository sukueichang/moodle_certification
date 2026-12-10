# AICC 0.24.0 進度

更新日期：2026-12-10

## 基準

| 項目 | 確認結果 |
|---|---|
| 遠端 `origin/aicc/main` | `f04f7c9694c8197aad97b395779ddc5f6c8fdd65` |
| 指定基準 Commit | 相同。訊息：Merge branch `feature/aicc-material-center-layout-language` into `aicc/main` (0.23.4-AICC) |
| Tag `aicc-v0.23.4` | 指向同一 commit |
| `version.php` | `2026121007`／`0.23.4-AICC` |
| 遠端 main 相對此 commit | 0 筆額外 commit |
| 本機舊 `aicc/main` 指標 | 仍停在 `3edbe7f`（落後）。本次分支直接從指定 commit 建立，未把本機舊指標快進 |
| 舊工作區 | `feature/aicc-material-center-layout-language` 有未提交文件，未帶入本分支 |
| Feature branch | `feature/aicc-map-dashboard-copy` |
| Worktree | `C:\Users\waylon.su\Desktop\tm_course_registration\aicc-0240` |
| Site A worktree | `D:\aicc-moodle-qa\worktree-site-a` @ `149a453`，未刪除、未修改 |

## 階段

| 階段 | 狀態 | 說明 |
|---|---|---|
| P0 | 完成 | 基準比對完成。第二輪唯讀盤點已併入 `AICC_0240_SPEC.md`（角色優先、考場欄位、統計口徑） |
| P1 | 盤點完成，隨本階段文件提交 | `docs/aicc/AICC_UI_Copy_Inventory.md`：184 筆、45 頁、Hardcoded 2、共用語系 Key 28、缺語系 0。未改原文 |
| P2–P8 | 未開始 | P1 交付前不實作地圖與 Dashboard |

## 0.23.4 尚未實機驗證（維持 NOT TESTED）

來源：`docs/aicc/RELEASE_0.23.4.md`。

- 無名冊 self／manual enrollment 越權：靜態 PASS，實機 NOT TESTED
- 講師角色撤銷後的資源權限：靜態 PASS，實機 NOT TESTED
- 教材操作前後 `user_enrolments` 唯讀 SQL 比對：實機 SQL NOT TESTED

本階段不操作 VM，不把上述項目改成 PASS。

## 測試環境

本階段禁止操作 VM、禁止自行部署。瀏覽器驗收留到 P6，且只在不碰正式站的前提下進行。P0 未開啟瀏覽器。
