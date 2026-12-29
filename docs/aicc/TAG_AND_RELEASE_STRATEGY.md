# AICC Git Tag／Release 策略

## 原則

- Tag／Release **必須**含 `aicc` 前綴；與原始檢定站完全分離。
- **禁止**覆蓋、搬移、刪除既有 Tag／Release（含原始站與 AICC 歷史）。
- **禁止**把 AICC Tag 推上視為原始站正式版。
- Release Notes 必註：「本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。」

## 命名

| 用途 | Git Tag | Release 名稱 | 說明 |
|------|---------|--------------|------|
| 測試候選（RC） | `aicc-v{version}-rc{N}` | `AICC Certification Plugin v{version} RC{N}` | 測站安裝／契約對齊用 |
| 正式驗收通過 | `aicc-v{version}` | `AICC Certification Plugin v{version}` | **僅** Owner 宣告測站驗收通過後建立 |

範例：

- 歷史 RC：`aicc-v0.13.3-rc1`／`aicc-v0.13.3-rc2`（保留不覆蓋）
- 契約對齊安裝候選：`aicc-v0.13.4-rc1`／`aicc-v0.13.4-rc2`（外掛 `0.13.4-AICC`；建議用 **rc2**）
- 之後正式外掛 Tag：`aicc-v0.13.4`（**僅**測站外掛驗收通過後新建，不改寫 RC）

## 目前狀態

- 外掛正式驗收 Tag：目前為 **`aicc-v0.33.0`**（`0.33.0-AICC`／`2026122903`；合格考場資料整合；指向合併 commit `39c7928`）。既有 Tag 含 `aicc-v0.32.0`、`aicc-v0.31.0`、`aicc-v0.29.9`、`aicc-v0.24.4`、`aicc-v0.23.4`、`aicc-v0.22.2`，一律保留不覆蓋。本版本僅適用於 AICC 檢定站。
- API Interface Contract：**Approved**（2026-12-08）。
- 原始站 `master`／`feature/site-a-migration-export`（`site-a-v0.12.12`）與既有非 AICC Tag／ZIP：**未覆蓋**。
- 禁止把 AICC Tag 當作原始站正式版。
