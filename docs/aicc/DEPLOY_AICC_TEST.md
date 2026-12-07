# AICC 測試站部署與回溯說明

**適用站台：AICC 獨立測試站 only**  
**禁止：** 原始 Moodle 檢定站、AICC 正式站（除非 Owner 另行授權）

## 環境

- Moodle 3.10.4
- PHP 7.2.24
- MariaDB 10.3.28
- 既有 `local_tm_certification`（自 `0.12.10`／`2026090100` 升級）

## 安裝套件

1. 僅使用 `dist/aicc/` 內、檔名符合  
   `local_tm_certification_AICC_v{version}_{YYYYMMDD}.zip` 的套件。  
2. ZIP 內部根目錄必須是 `local_tm_certification/`。  
3. 上傳前核對 SHA-256（見當次交付清單）。  
4. 以 Moodle「安裝外掛」或解壓至 `{moodle}/local/tm_certification/`。  
5. 網站管理 → 通知 → 升級。遠端 pluginfo cURL 錯誤可忽略，繼續本地升級。

## 升級後必查

1. `version.php` 顯示 `*-AICC`。  
2. 自訂個人資料欄位出現 `tmnationalid`（鎖定／選填／預設不可見）。  
3. 資料表：`local_tm_cert_niduniq`、`local_tm_cert_nidaudit`、`local_tm_cert_acctqlog`。  
4. 後台選單出現「帳號查詢管理」「身分證資料補登」。  
5. 帳號查詢總開關／Email／身分證查詢預設為 **關閉**。  
6. 既有場次、名冊、證書、批次匯入仍可用（回歸）。

## 公開個資查詢

未完成適法／隱私審查前 **不得啟用**。CAPTCHA／IP 限制不能取代身分驗證。

## 回溯

1. 還原外掛檔案至升級前版本（或重裝原始站相容 ZIP；**勿**用 AICC ZIP 裝回原始站）。  
2. Moodle 外掛版本號無法自動降級；若需清 AICC 表，僅在測試庫執行（正式資料禁止）。  
3. 個人資料欄位 `tmnationalid` 可保留或由 Admin 手動刪除（刪前備份）。

## 誤部署風險

檔名含 `AICC` **不是**技術鎖。部署前請人工確認站台識別（站名／URL／設定指紋）。建議後續評估安裝前站台識別檢查。
