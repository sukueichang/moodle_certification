# AICC 測試站安裝與失敗回滾

**僅 AICC 獨立測試站。禁止原始站／AICC 正式站（除非 Owner 另行授權）。**

相容：Moodle **3.10.4**、PHP **7.2.24**（外掛 `requires` ≥ 3.9）。

---

## 0. 安裝前備份（標準必做）

正式回滾依賴安裝前備份，**不是**手動 DROP 資料表或刪欄位。

1. **外掛目錄備份**  
   複製或 `tar` 整份 `{moodle}/local/tm_certification/`（升級前版本）。
2. **測試站資料庫備份**  
   全庫 dump（建議）。至少涵蓋 `mdl_config_plugins`、`mdl_user*`、`mdl_user_info_*`、外掛相關表。
3. **必要資料目錄**  
   若測站有自訂檔案／證書快取，備份 `$CFG->dataroot` 中與本站相關的部分（至少確認可還原）。
4. 記錄目前 `version.php` 的 `version`／`release` 與 Git Tag／ZIP SHA-256。

---

## 1. 安裝（測試候選 RC）

1. 取用 `dist/aicc/local_tm_certification_AICC_v{version}-AICC_{YYYYMMDD}.zip`。  
2. 核對 SHA-256（見同目錄 `DELIVERY_*.txt`）。  
3. 上傳至 Moodle「安裝外掛 ZIP」**或**解壓覆蓋 `{moodle}/local/tm_certification/`（內部根目錄必須是 `local_tm_certification/`；Windows 請用 `tar.exe` 打包，路徑分隔為 `/`）。  
4. 網站管理 → 通知 → 升級。  
5. 確認 `version.php` release 含 `AICC`，且表 `local_tm_cert_niduniq`／`nidaudit`／`acctqlog` 存在。  
6. 執行：  
   `php local/tm_certification/cli/aicc_p1_site_acceptance.php --cleanup=1 --allow-mail=0`  
7. **公開查詢維持關閉**（隱私確認＋總開關皆勿開，除非測站合成驗收且已設郵件隔離）。

---

## 2. 失敗回滾（標準流程）

Moodle **不支援**外掛 version 自動降級。標準回滾：

1. 停止測試流量（或維護模式）。  
2. **還原外掛目錄**為安裝前備份（或上一版已驗證 AICC ZIP）。  
3. **還原測試站資料庫**為安裝前 dump。  
4. 若有資料目錄變更，一併還原。  
5. 清除 Moodle 快取：  
   `php admin/cli/purge_caches.php`  
6. 重新開啟通知／登入頁，確認外掛版本與核心功能可用。

### 明確禁止作為「標準回滾」

- 手動 `DROP` `local_tm_cert_niduniq`／`nidaudit`／`acctqlog`  
- 手動刪除自訂欄位 `tmnationalid`  
- 只覆蓋 PHP 檔卻不還原 DB（造成 version／schema 不一致）

上述僅可在 **Owner 明確授權的拋棄式測庫實驗** 使用，不得寫入正式測站 SOP。

---

## 3. 測試站寄信隔離（網頁＋CLI）

`--allow-mail=0`（CLI 預設）**只**阻止驗收腳本主動走「有效帳號＋有效 resetToken」的寄信路徑；**不能**保護網頁端密碼復原。

測站進行網頁密碼復原驗收前，**必須**擇一設定（建議寫入 `config.php`，僅測站）：

| 方式 | 說明 |
|------|------|
| `$CFG->noemailever = true;` | Moodle 不寄出任何郵件（最安全） |
| `$CFG->divertallemailsto = 'sink@example.test';` | 全部改寄到捕信信箱 |
| 測站 SMTP → MailHog／Mailtrap 等 | 不連真實外部收件者 |

驗收完成後確認上述隔離仍在；**不得**在未隔離環境對真實 Email 測密碼復原。

CLI `--allow-mail=1` 僅在確認隔離後使用。

---

## 4. 合成資料清理範圍

`aicc_p1_site_acceptance.php --cleanup=1` **只**刪除本次腳本建立的合成使用者及其：

- `local_tm_cert_niduniq`／`nidaudit`（該 userid）  
- 該使用者 `tmnationalid` profile 資料  
- 以 `delete_user()` 軟刪合成帳號  

**不會**刪除既有正式／歷史學員、不會 DROP 外掛表、不會清整份 `acctqlog`。

---

## 5. 誤裝防護

ZIP 檔名含 `AICC` **不是**技術鎖。部署前人工確認站名／URL（`/mymoodle-dev/` 或 `/mymoodle/` 皆依該站 `wwwroot`）。  
**禁止**安裝到原始檢定站。
