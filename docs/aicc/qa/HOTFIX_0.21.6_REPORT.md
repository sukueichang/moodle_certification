# AICC 0.21.6-AICC — Hotfix 修復報告與瀏覽器 E2E 驗證

| 欄位 | 內容 |
|------|------|
| 版本 | `0.21.6-AICC`（`$plugin->version = 2026120916`） |
| 基準 | `0.21.5-AICC`（commit `e961215`） |
| 分支 | `hotfix/aicc-0.21.6`（獨立本機 Hotfix 分支，未合併、未建正式 Tag、未發布） |
| 測試環境 | 真實瀏覽器（Playwright Chromium）＋本機獨立 Moodle 3.10.4＋**PHP 7.2.34**＋MariaDB 10.3.39（未操作正式站／VM） |
| 語法檢查 | PHP 7.2.34：`84/84` PASS；PHP 7.4.33：`84/84` PASS |
| 自動化 E2E 結果 | **34 / 34 PASS，0 FAIL**（`evidence/hotfix_0216_results.json`） |
| 交付 ZIP | `dist/aicc/local_tm_certification_AICC_v0.21.6.zip`（保留 `v0.21.5.zip`） |

---

## 1. 缺陷修復矩陣

| 編號 | 項目 | 修改檔案 | 驗證結果 | 證據 |
|------|------|----------|----------|------|
| **DEF-01** | 審核表 Actions 裁切（≤1440px） | `admin/review.php`、`styles/ops_pages.css` | **PASS**（1920／1440／1280／1024／768／390 全部 `wrapScrollW === wrapClientW` 且 Approve 按鈕於視埠內完整可見） | `HF0216-DEF01-{1920,1440,1280,1024,768,390}.png` |
| **DEF-02** | 無效 `sessionid` 表名揭露 | `classes/session_manager.php`、`classes/rollcall_manager.php`、`admin/cert_download.php`、`lang/{en,zh_tw,zh_cn}` | **PASS**（7 頁全顯示友善提示、0 表名／SQL／路徑暴露、保留 `error_log`、未放寬 ACL） | `HF0216-DEF02-my_result.png`、`HF0216-DEF02-roster.png` |
| **DEF-04** | 單筆新增學員身分證欄位 | `admin/enrol.php`、`classes/batch_helper.php`、`lang/{en,zh_tw,zh_cn}` | **PASS**（單筆表單具選填欄位、預覽遮蔽顯示、共用 `national_id_manager` 寫入 `tmnationalid`＋唯一性＋稽核） | `HF0216-DEF04-single-form.png`、`HF0216-DEF04-single-preview.png` |
| **DEF-05** | 批次匯入說明與範本不一致 | `lang/{en,zh_tw,zh_cn}/local_tm_certification.php` | **PASS**（EN／ZH_TW／ZH_CN 說明皆明確列出選填身分證與 CSV／TXT，與 `batch_template.php` 一致；未新增 XLSX） | `HF0216-DEF05-batch-intro.png` |
| **Req 5** | 身分證資料處理一致性（單筆＋CSV） | `classes/batch_helper.php`、`admin/enrol.php` | **PASS**（留空不清除、空白可補登、相同無多餘異動、不同提示衝突不覆寫、錯誤格式拒絕、重複拒絕、結果分離且失敗必為 `NOTIFY_WARNING`；名冊人工修改保留正常） | `HF0216-REQ5-conflict-preview.png`、`HF0216-REQ5-conflict-result.png`、`HF0216-CSV-preview.png`、`HF0216-CSV-result.png`、`HF0216-ROSTER-nid.png` |
| **Req 6** | 登入頁身分證查詢 E2E | 僅於獨立測試站透過 Admin 前台暫時啟用並還原（未改程式預設值） | **PASS**（單筆／CSV／名冊皆可查、無原字號外洩、格式錯拒絕、查無資料、CAPTCHA 錯拒／對通、角色限制排除非授權角色、頻率限制觸發、關閉後查詢入口消失且忘記密碼保留） | `HF0216-AQ-admin-enabled.png`、`HF0216-AQ-query-single.png`、`HF0216-AQ-ratelimit.png`、`HF0216-AQ-disabled-forgot-kept.png` |
| **不修改項** | DEF-03（Overall Pass × In progress）、XLSX、核心／Theme | 未修改 | 維持原設計 | — |

---

## 2. 回歸與 PHP 7.2 相容性驗證

- **PHP 7.2.34 執行期**：本輪全部 34 項瀏覽器 E2E 皆直接運行於 **PHP 7.2.34** 內建伺服器＋MariaDB 10.3.39（無 Fatal／Parse error／Deprecation 崩潰）。
- **檢定主路徑回歸**：
  - 講師儀表板、場次名冊、CSV 真實 Filepicker 批次匯入、術科成績頁（`HF0216-REG-practical.png`）：**PASS**。
  - 學員 `my_result.php`（Overall Pass 呈現）與 `my_certificates.php`（`HF0216-REG-myresult.png`、`HF0216-REG-mycerts.png`）：**PASS**。
- **備註**：本機 PHP 7.2.34 為 Windows 7.2 系列最終 patch，與正式站 7.2.24 屬同一 PHP 7.2 minor；若需 7.2.24 bit-exact 驗證，待 Owner 於測站安裝 `v0.21.6.zip` 後複驗即可。
