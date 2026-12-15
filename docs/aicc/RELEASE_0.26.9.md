# 0.26.9-AICC 正式發布紀錄

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

## Owner 實機驗收（2026-12-15）

Owner 確認本系列（含 R01～R18、場次刪除方案 B、刪除日誌可讀性）實機測試通過，授權走正式站。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.26.9-AICC` |
| Moodle version id | `2026121502` |
| 已驗收產品 Commit | `95bba0f282dcf34bf11b3c0f73390cca1a3091e6` |
| Feature branch | `feature/aicc-r01-r07-dashboard-sessions` |
| 合併目標 | `aicc/main` |
| Release Tag | `aicc-v0.26.9` |
| ZIP | `dist/aicc/local_tm_certification_0.26.9-AICC.zip` |
| ZIP 大小 | 4,006,700 bytes |
| SHA-256 | `211E4A8C6FC673637EF735A7F7EB5ABACF230A992E8BE84C6C7F6CFEA3ED7478` |
| ZIP 反斜線路徑 | 0 |

## 系列摘要（0.26.0 → 0.26.9）

| 版本 | 重點 |
|------|------|
| 0.26.0～0.26.5 | R01～R15：雙 Logo、Dashboard 篩選／統計、講師直接開課、科系必填、我的開課簡化、證書預覽、報名摘要與批次文案等 |
| 0.26.6 | R16～R18：名單按鈕、間距、講師場次刪除（CAPTCHA＋日誌） |
| 0.26.7 | 整場刪除對齊 roster A～D 生命週期 |
| 0.26.8 | 方案 B：Admin／講師共用刪除閘門；Phase A／B；pending 稽核；live reassess |
| 0.26.9 | 刪除操作日誌前台依 `opid` 合併顯示；結果／處理摘要自然語言；後端原始列保留 |

## 已知限制（不阻擋結案）

- Phase B 失敗無法還原已刪場次（設計取捨）。
- CLI `aicc_session_delete_ab_test.php --run` 於部分環境仍為 NOT VERIFIED；實機刪除路徑已由 Owner 驗收。

## Site A／隔離

- 本 Release 只合併 `aicc/main`。未合併 `master`／Site A。未改 Moodle Core／Theme 原始碼。

## 正式站部署（Agent 不操作 VM）

由 Owner 上傳上述 ZIP → 網站管理 → 通知升級 → 清快取。

失敗時換回上一已驗證 AICC ZIP 再升級回去。升級後請確認：

1. 外掛版本顯示 `0.26.9-AICC`／`2026121502`
2. 場次刪除日誌：同一次操作只顯示一筆最終結果；處理摘要為白話
3. 既有 R01～R18 入口行為與驗收站一致

## 分支清理

Feature branch **暫不刪除**。條件：PR 已合併、Tag 已推送、**且** Owner 確認正式站部署成功後，再清本系列 Feature Branch。
