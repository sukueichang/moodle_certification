# 正式站唯讀盤點 SOP（P1-1）

| 項目 | 內容 |
|------|------|
| 工具 | `tools/instructor_bridge_inventory/site_inventory.php` |
| 執行者 | **Owner**（Agent 不得連正式 VM／DB） |
| 性質 | 唯讀；不改資料、不改設定、不安裝套件、不重啟服務 |
| 輸出 | 去識別化統計報告（無密碼／Hash／Token／金鑰） |

---

## 1. 準備

1. 將 `site_inventory.php` 複製到您可執行 PHP CLI 的位置（可留在本 Repo，或暫放到伺服器非 web 目錄）。
2. 確認 CLI PHP 為 **7.2.x**（Moodle 3.10.4 **不可**用 PHP 8 跑此腳本 bootstrap；本機 QA 示例：`D:\aicc-moodle-qa\runtime\php72\php.exe`）。
3. 準備兩站 Moodle 根目錄路徑（含 `config.php` 的目錄）。

---

## 2. TM Online Training（執行一次）

在可讀取該站 `config.php` 的主機上：

```bash
php /path/to/site_inventory.php /path/to/tm-moodle --site=tm \
  --out=/tmp/tm_inventory_$(date +%Y%m%d).txt \
  --json=/tmp/tm_inventory_$(date +%Y%m%d).json
```

Windows（PowerShell）示例：

```powershell
php "C:\path\to\site_inventory.php" "D:\path\to\moodle" --site=tm `
  --out="$env:TEMP\tm_inventory.txt" `
  --json="$env:TEMP\tm_inventory.json"
```

---

## 3. AICC（執行一次）

```bash
php /path/to/site_inventory.php /path/to/aicc-moodle --site=aicc \
  --out=/tmp/aicc_inventory_$(date +%Y%m%d).txt \
  --json=/tmp/aicc_inventory_$(date +%Y%m%d).json
```

---

## 4. 回傳給專案

請將兩份 `.txt`（必要）與 `.json`（建議）交回 Cursor 對話或安全檔案通道。

**勿**把含個別真實 Email／姓名清單的未遮罩匯出提交 Git。  
本工具預設只輸出統計；若您另外手動 SQL 匯出個資差異，請僅在受控環境處理。

---

## 5. 報告欄位說明（摘要）

| 區塊 | 用途 |
|------|------|
| Moodle / runtime | Core 版、PHP、DB、wwwroot、是否 HTTPS |
| local_tm_certification | 外掛是否安裝、version／release |
| Authentication | 已安裝／已啟用 auth、各 auth 使用者數、LDAP |
| Site flags | Email 規則、alternate login、WS／Mobile |
| Instructor roles | `roles_instruct` 對應 role id／人數 |
| AICC login manager | 自製登入是否啟用、是否指向外掛（僅 `--site=aicc`） |
| mig_map | user 對照列數、重複 source／target、講師覆蓋率（AICC） |
| Conflicts | 重複 username／email 群組數 |
| Change evidence | Logstore 是否有 user_updated／password_updated（**不能**當欄位級真理） |
| Cron | lastcronstart、外掛 scheduled tasks |

---

## 6. 安全檢查清單

- [ ] 確認指令路徑正確，未對錯站台
- [ ] 輸出檔不含密碼或 Hash
- [ ] 執行後無需還原（本工具不寫入）
- [ ] 正式站若禁止 CLI，改由具備權限的維運帳號在主機本機執行

---

## 7. 本機煙測（開發機，非正式）

若有隔離 Moodle（例如 QA）：

```powershell
php tools\instructor_bridge_inventory\site_inventory.php D:\aicc-moodle-qa\moodle --site=aicc --out=$env:TEMP\aicc_inv_smoke.txt
```
