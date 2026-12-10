# PENDING_SITE — 無法在本機完成的實機驗收（P6–P7）

標記：`PENDING_SITE`＝需 Moodle 3.10.4 測站／真實角色帳號／瀏覽器。

| ID | 項目 | 原因 | 自動化輔助 |
|----|------|------|------------|
| PS-01 | Admin／審核／講師／學員四角色實際畫面與權限 | 需真實角色指派與登入 | `HUMAN_ACCEPTANCE_TEST_P6_P7.md` §角色 |
| PS-02 | 全部改版頁外觀 tokens 目視（字體／對比） | 需瀏覽器＋appearance 切換 | 外觀後台預覽＋實機抽樣 |
| PS-03 | 桌面／平板／手機 RWD | 需裝置或瀏覽器模擬 | 人工 checklist §RWD |
| PS-04 | Modal／確認視窗／多步驟實機操作 | 需互動 | U16／U21／U23／enrol stepper |
| PS-05 | 檢定／報名／成績／證書端到端 | 需課程與資料 | 業務抽樣腳本（測站） |
| PS-06 | 升級後既有設定保留 | 需從 `0.17.1` 升級到 `0.18.0` | 升級前後截圖設定值 |
| PS-07 | Moodle native 設定 ↔ AICC 設定雙向寫入同一值 | 需後台操作 | U24–U27 來回存檔驗證 |
| PS-08 | 圖示／FA 在表單必填與日期選擇器 | 需瀏覽器 | 延續 P4 Hotfix 抽樣 |
| PS-09 | 多語系 en／zh_tw（zh_cn）切換 | 需語言包 | 設定中心字串抽樣 |
| PS-10 | MariaDB 10.3.28 升級路徑 | 需測站 DB | 標準 Moodle 升級頁 |

## 本機已完成（非 PENDING）

- 靜態／契約／API 誤用回歸（P4 圖示、P5 role_fix_names、P6 設定中心、P7 orchestrator）
- U01–U38 規格矩陣文件化
- ZIP 路徑分隔符驗證（`tar.exe`，0 筆 `\`）
