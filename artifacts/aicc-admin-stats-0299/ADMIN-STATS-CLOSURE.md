# 0.29.9-AICC 收版紀錄

Owner 於 2026-12-17 回覆「這版ok了, 請收版」。正式版本 `0.29.9-AICC`（`2026121708`）。

## 範圍

本系列自 `0.29.5-AICC` 起，包含 R03～R10，以及其後的 R05 統一效期、移除資格正常統計卡、R09／R10 修正。正式安裝包以 0.29.9 ZIP 為準。

## 安裝包

- 檔案：`dist/aicc/local_tm_certification_AICC_v0.29.9_20261217.zip`
- 大小：4,141,299 bytes
- SHA-256：`CCB24856E85D6EDC2AF296CB0870D0DE9D9B45BE0C748A30D554A0AF048E3DF4`
- ZIP 與工作區外掛：196/196 位元組一致
- zip 內含 `\` 的路徑：0
- 結案不重包

## 不得改寫為通過

先前各版標記的 PHP 7.2.24、其他 viewport、zh_cn、完整權限矩陣，以及本機未重現、未由 Owner 本次確認擴大的項目，維持 NOT VERIFIED。本機 harness 與本機 Moodle 量測不改寫成正式站全面 PASS。

## 隔離

只合併 `aicc/main`。不合併 `master`、`site-a/main` 或 `auth/main`。不操作 VM、正式站、正式資料庫。來源分支不刪除。

## Git 收版

- Branch：`feature/aicc-dashboard-admin-stats`
- 產品 commit：`94673c732c5cd4eb9d6cbf145f5b58f84a112ef8`
- PR：[#19](https://github.com/sukueichang/moodle_certification/pull/19)，已合併至 `aicc/main`
- 合併 commit：`5d979fbe2d91548e89bcbc901dc5621030c2aacf`
- 正式 Tag：`aicc-v0.29.9`，Annotated Tag，指向 `5d979fbe2d91548e89bcbc901dc5621030c2aacf`
- Tag object：`24c004a6b64a7d4dfc8c2eb956312d9bd8c564be`
- 來源分支未刪除
