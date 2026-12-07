# AICC 測試站安裝與失敗回滾

**僅 AICC 獨立測試站。禁止原始站／AICC 正式站（除非 Owner 另行授權）。**

## 安裝（測試候選 RC）

1. 取用 `dist/aicc/local_tm_certification_AICC_v{version}-AICC_{YYYYMMDD}.zip`。  
2. 核對 SHA-256（見同目錄 `DELIVERY_*.txt`）。  
3. 上傳至 Moodle「安裝外掛ZIP」**或**解壓覆蓋 `{moodle}/local/tm_certification/`（內部根目錄必須是 `local_tm_certification/`）。  
4. 網站管理 → 通知 → 升級。  
5. 確認 `version.php` release 含 `AICC`，且表 `local_tm_cert_niduniq`／`nidaudit`／`acctqlog` 存在。  
6. 執行：  
   `php local/tm_certification/cli/aicc_p1_site_acceptance.php`  
7. 公開查詢維持關閉。

相容：Moodle **3.10.4**、PHP **7.2.24**（外掛 `requires` ≥ 3.9）。

## 失敗回滾

Moodle **不支援**外掛 version 自動降級。回滾採「檔案還原＋資料保留／清理」：

### A. 僅升級失敗（savepoint 未完成）

1. 還原 `{moodle}/local/tm_certification/` 為升級前備份目錄或上一版 AICC ZIP。  
2. 若 DB 已部分建表，可保留空表或於**測試庫**刪除：  
   `local_tm_cert_niduniq`、`local_tm_cert_nidaudit`、`local_tm_cert_acctqlog`。  
3. 刪除自訂欄位 shortname `tmnationalid`（若已建立且無正式資料）。  
4. 清除 Moodle 快取後再開通知頁。

### B. 升級成功但功能不可接受

1. 關閉帳號查詢三開關（若曾開啟）。  
2. 用上一版 AICC ZIP 覆蓋程式碼。  
3. **不要**在正式資料執行 DROP；測試站可清 AICC 三表與合成帳號。  
4. `config_plugins` 中 `local_tm_certification` 的 version 可能仍顯示新版——測站可用備份還原整個 DB，或接受「程式舊／version 新」僅作緊急止血（不建議留存）。

### C. 建議測站事前備份

- 檔案：`local/tm_certification/` 目錄 tar。  
- DB：全庫或至少 `mdl_config_plugins`、`mdl_user_info_*`、外掛表。  

## 誤裝防護

ZIP 檔名含 `AICC` **不是**技術鎖。部署前人工確認站名／URL。  
