# 0.24.4-AICC 正式發布紀錄

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

## Owner 實機驗收（2026-12-11）

0.24.3-AICC 功能驗收通過。郭軒宏（User 1585）的兩筆檢定場次與三筆未軟刪開課申請，Site A 與 AICC 一致。不修改申請可見性、統計公式或講師隔離。不為這個案例重新匯入。

0.24.4-AICC 場次申請表單跑版驗收全部通過。Owner 授權合併並結案。結案不再改功能程式，也不重包已驗收的 ZIP。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.24.4-AICC` |
| Moodle version id | `2026121112` |
| 已驗收 Commit | `35b6df7fd96b41c1f2194f25ea18c2fe1253a0b3` |
| Feature branch | `feature/aicc-map-dashboard-copy` |
| 合併目標 | `aicc/main`（相對 `f04f7c9` 為快轉，無合併衝突） |
| Release Tag | `aicc-v0.24.4`（指向 `35b6df7`，不是其後的文件 commit） |
| ZIP | `dist/aicc/local_tm_certification_AICC_v0.24.4_20261211.zip` |
| ZIP 大小 | 3,966,548 bytes |
| SHA-256 | `F923C6B9FB8B7D25F8582787A697FD210637A1CA8B42F65180139F4D3DB33F08` |
| ZIP 對 35b6df7 外掛檔 | 154/154 一致，0 extra，0 筆反斜線 |

## 系列

| 版本 | Version id | 已交付 Commit | 內容 |
|------|------------|----------------|------|
| 0.24.0-AICC | `2026121008` | `792107c` | 公開考場、講師 Dashboard、我的開課 |
| 0.24.1-AICC | `2026121021` | `61e775c` | 考場地圖拖曳；人次只計已確認出席 |
| 0.24.2-AICC | `2026121109` | `570c8d9` | 已完成判定但沒有點名仍計人次 |
| 0.24.3-AICC | `2026121111` | `cfd3546` | Google 地圖網址帶入座標；統計卡間距 |
| 0.24.4-AICC | `2026121112` | `35b6df7` | 場次申請表單日期控制項橫排 |

0.24.0 起考場表新增國家、城市、地址、經緯度、是否公開、網站與聯絡方式。這些欄位已在較早升級寫入。0.24.4 的升級點沒有新欄位。

## 版本隔離

- 相對 `aicc/main`（`f04f7c9`）的差異只在 `local_tm_certification/`、`docs/`、`tools/`。沒有 Theme 或 Moodle Core。
- `version.php` 的 release 是 `0.24.4-AICC`。
- 未合併 `master`（`868851e`）或 `feature/site-a-migration-export`（`149a453`，Tag `site-a-v0.12.12`）。
- 診斷腳本在 `tools/`，不在驗收 ZIP 內。

## 已知待追蹤（不阻擋結案）

- 正式環境地址定位按鈕失敗的網頁端根因尚未取得。CLI 與 Moodle curl 類別對 Nominatim 的連線曾成功。Google 地圖網址、手動經緯度與拖曳標記可獨立使用。
- 全站歷史資料尚未與 Site A 全面比對。郭軒宏這一案不需要補移轉。SOP：`AICC_HISTORY_MIGRATION_SOP.md`。正式匯入仍未授權。

## Site A 隔離

- Site A：`feature/site-a-migration-export` @ `149a453`，Tag `site-a-v0.12.12`，版本 `0.12.12`。
- 本 Release 只合併 `aicc/main`。未改 Moodle Core／Theme。未操作 VM，未重新部署，未重新匯入。
