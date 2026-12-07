# C6 實機驗收清單（AICC 測試站）— 未標正式完成

狀態：`PENDING_SITE`（本文件為準備狀態；**不是**正式驗收完成）。

自動化優先：`php local/tm_certification/cli/aicc_p1_site_acceptance.php`（見 `SITE_ACCEPTANCE_RUNBOOK.md`）。  
無法全自動項目列於「人工／半自動」。

| ID | 項目 | 自動化 | 狀態 | 證據位置 |
|----|------|--------|------|----------|
| C6-01 | 外掛安裝及 DB 升級（表／profile field／version AICC） | CLI | PENDING_SITE | CLI `install.*` |
| C6-02 | 身分證唯一性 | CLI | PENDING_SITE | CLI `nid.unique_reject` |
| C6-03 | 並行寫入／DB unique index | CLI | PENDING_SITE | CLI `nid.db_unique_index` |
| C6-04 | Moodle 原生欄位繞過（直接寫 user_info_data） | CLI | PENDING_SITE | CLI `bypass.reconcile_invalid` |
| C6-05 | Admin 可寫／可看全文 | CLI | PENDING_SITE | CLI `nid.set_admin`／`acl.admin_full` |
| C6-06 | 考生不可自改 | CLI | PENDING_SITE | CLI `acl.examinee_cannot_edit` |
| C6-07 | 無關使用者完全隱藏 | CLI | PENDING_SITE | CLI `acl.unrelated_hidden` |
| C6-08 | 講師範圍內可改／不可清 | 半自動 | PENDING_SITE | 名冊 UI（自動化需場次 fixture） |
| C6-09 | 未登入 API 不回傳身分證欄 | 半自動 | PENDING_SITE | `api/v1` + status 預設 off |
| C6-10 | HTML／API／日誌／匯出無完整個資 | CLI＋半自動 | PENDING_SITE | CLI audit／exception CSV；後台目視 |
| C6-11 | Excel／CSV 補登與衝突 | CLI 部分 | PENDING_SITE | CLI `backfill.*`；Admin 上傳 UI |
| C6-12 | CAPTCHA TTL／單次使用 | CLI | PENDING_SITE | CLI `captcha.*` |
| C6-13 | 查詢頻率限制 | 半自動 | PENDING_SITE | 連續打 API；查 `acctqlog` |
| C6-14 | 證書僅 issued | CLI 註記＋半自動 | PENDING_SITE | CLI `cert.*`；開查詢後對照 customcert |
| C6-15 | Moodle 原生密碼復原（resetToken + core_login_process_password_reset） | CLI 部分 | PENDING_SITE | CLI `--allow-mail=0` 預設；網頁驗收須 `$CFG->noemailever`／divert／sink |
| C6-16 | 日誌保存／清理 | 半自動 | PENDING_SITE | 對照全站 logstore／legacy cleanup；`acctqlog` 無獨立期限 |
| C6-17 | 原有檢定功能回歸 | 半自動 | PENDING_SITE | 場次／名冊／術科／證書下載煙霧 |

## 洩漏面特別檢查

- [ ] `local_tm_cert_nidaudit` 僅遮蔽值  
- [ ] `local_tm_cert_acctqlog.querymasked` 無完整 Email／NID  
- [ ] 補登異常 CSV 預設遮蔽  
- [ ] 公開 API JSON 無 `nationalId` 欄  
- [ ] 名冊講師視圖輸入框不預填完整字號（僅顯示 mask）  

## Owner／GM 測站最小操作

1. 於 **AICC 測試站**安裝 RC ZIP → 升級通知。  
2. Moodle root 執行 site acceptance CLI，保存 report。  
3. 人工跑 C6-08／C6-13／C6-17 煙霧。  
4. **不要**開啟公開個資查詢，除非適法審查通過。  
