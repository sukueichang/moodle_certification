# AICC 測試站驗收操作指令（GM／自動化優先）

## 本機（開發機，無 Moodle）

```powershell
cd "C:\Users\waylon.su\Desktop\tm_course_registration\Moodle certification plugin"
php tools\national_id_validate_test.php
php tools\aicc_p1_acceptance_test.php
```

預期：兩者 exit 0。

## AICC 測試站（Moodle root）

假設外掛路徑：`{moodle}/local/tm_certification/`。

```bash
# 1) 升級後指紋
php admin/cli/upgrade.php --non-interactive

# 2) 自動化實機驗收（合成資料；預設不寄外部信）
php local/tm_certification/cli/aicc_p1_site_acceptance.php --cleanup=1 --allow-mail=0

# 3) 網頁密碼復原驗收前，測站必須已設郵件隔離（擇一）：
#    $CFG->noemailever = true;
#    或 $CFG->divertallemailsto = 'sink@…';
#    或 SMTP → MailHog／Mailtrap
#    （--allow-mail=0 只保護 CLI，不保護網頁復原）
# php local/tm_certification/cli/aicc_p1_site_acceptance.php --cleanup=1 --allow-mail=1
```

報告輸出：`$CFG->dataroot/temp/aicc_p1_acceptance/report_*.txt`

回滾標準見 `INSTALL_AND_ROLLBACK.md`（安裝前備份外掛目錄＋DB＋必要 dataroot；失敗時完整還原＋purge caches）。

## 半自動（CLI 無法獨力完成）

1. **講師名冊 NID**：建立測試場次→講師登入→名冊編輯身分證→考生登入確認不可改。  
2. **頻率限制**：暫時啟用查詢（僅測站）→同 IP 連續請求 > per-minute → `rate_limited`；完成後**關閉**。  
3. **回歸煙霧**：開課申請、名冊 CSV、術科、證書下載各一筆。  
4. **日誌清理**：網站管理確認 legacy log／logstore 保留天數；確認無獨立 acctqlog 期限設定。

## 明確不做

- 不部署正式站  
- 不對真實學員資料測試  
- 不標記正式驗收完成 Tag（無 `-rc`）  
