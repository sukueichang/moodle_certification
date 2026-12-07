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

- 歷史 RC：`aicc-v0.13.3-rc1`／`aicc-v0.13.3-rc2`（`0.13.3-AICC`，保留不覆蓋）
- 目前測試候選：`aicc-v0.13.4-rc1`（對應外掛 `0.13.4-AICC`）
- 之後正式：`aicc-v0.13.4`（同一版本號、去掉 `-rc`；**新建** Tag，不改寫 RC）

## 目前狀態

- **不是**正式驗收完成。
- 僅建立／推送 **RC** Tag；不建立無 `-rc` 的正式 Tag，直到 Owner 核准。
