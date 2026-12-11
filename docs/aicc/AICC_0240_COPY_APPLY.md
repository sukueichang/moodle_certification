# AICC 0.24.0 既有文案套用

來源：Owner 提供的 AICC_UI_Copy_Inventory_Reviewed.md。zh_cn 未改。

條目 184。修改鍵 120。保留 30。移除 3。Hardcoded 2。

## 衝突
無

## 英文套用
- 更新 117
- 已相同 3
- 原文不一致 0
- 缺鍵 0
- Placeholder 阻擋 0

## 繁中套用
- 更新 120
- 已相同 0
- 原文不一致 0
- 缺鍵 0
- Placeholder 阻擋 0

## 英文原文不一致
無

## 繁中原文不一致
無

## 英文缺鍵
無

## 繁中缺鍵
無

## 英文 Placeholder
無

## 繁中 Placeholder
無

## 畫面移除

語系 Key 仍留在檔案，畫面不再輸出，也沒有寫入「（移除，不顯示）」。

- UI-022：帳號設定語言分頁不再輸出說明段。標題與表單保留。
- UI-041：講師資源庫不再把副標傳進殼層。學員教材副標仍在。
- UI-127：設定中心底部「導覽整合」整塊拿掉。那段說明是該區塊的唯一內容，留下標題會多一塊空白。

## 品牌

UI-001、UI-002 的中文預設仍是 `appearance_manager::defaults()`。已儲存、且與出廠預設不同的品牌字維持原樣。只有仍是出廠預設時，畫面改走語系：英文為 TM Academy Certification、AICC Certification Portal。外觀設定表單裡的欄位值沒有被改寫。zh_cn 未改。

## 視覺

此工作樹沒有可登入的 Moodle。未操作 VM，也沒有截圖。桌面與手機畫面驗證維持 NOT TESTED。

## 移除條目（程式另行處理，不寫入畫面文字）
- UI-022 aicc_account_language_help
- UI-041 materials_instructor_intro
- UI-127 settings_nav_integration_desc

## Hardcoded
- UI-001 修改
- UI-002 修改
