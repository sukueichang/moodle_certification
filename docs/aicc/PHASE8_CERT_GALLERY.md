# Phase 8 — Dashboard「我的證書」展示區

## 技術盤點

| 項目 | 現況 |
|------|------|
| 證書模組 | Moodle `mod_customcert`；外掛透過 `certificate_helper` 讀取對應檢定課程證書 |
| 核發紀錄 | `customcert_issues`（`issueid`）；`STATUS_ISSUED` vs `STATUS_RECEIVABLE` |
| PDF 產生 | `mod_customcert\template::generate_pdf`；縮圖路徑**不**呼叫 `issue_certificate` |
| 歷史已核發 | `get_user_exam_certificates` 已含歷史 issue 列 |
| PDF→圖 | **Imagick**（優先）→ **Ghostscript CLI** 備援（固定 `/bin/gs` 或 `/usr/bin/gs`） |
| 快取 | Moodle File API `certificate_thumbnail`；fingerprint 失效；失敗標記 TTL 6h |

## 實作方式

1. **`certificate_thumbnail_service`**
   - 僅 `STATUS_ISSUED` + `issueid > 0`
   - `pdf_bytes_for_issued()`：驗證 `customcert_issues` 所有權後再 `generate_pdf`
   - Imagick 或 GS CLI（`-dSAFER`、timeout、暫存清理、15 MiB 上限）轉第一頁 JPEG
   - 失敗寫入 `fail-p1-w*-*.txt` 標記，TTL 內不重試（避免每次登入打 GS）
   - 僅處理系統產生的證書 PDF（檢查 `%PDF` magic；不接受上傳檔）
2. **`local_tm_certification_pluginfile`**：登入 + 本人／管理員
3. **儀表板**：學員／講師；零張已核發 → 不輸出 DOM
4. **Appearance**：展示區開關（預設開）＋縮圖寬度＋引擎狀態提示

## Ghostscript 9.25 安全說明（不得只看版本號）

- 上游 **9.25** 曾有 SAFER 逃逸（CVE-2018-17961 / 18073 / 18284 等）及後續 forceput 類問題（CVE-2019-383x、CVE-2019-148xx）。
- CentOS/RHEL **常把 VERSION 留在 9.25**，修補在 **RPM RELEASE**（例如 `9.25-2.el8_0.1`、`9.25-5.el8_1.1`…）。
- 外掛會讀 `rpm -q ghostscript` 並標示 `patched_or_newer` / `partial` / `vulnerable` / `unknown`；**仍請 Owner 對照當前 CESA/RHSA**。
- 緩解：只餵自產證書 PDF、固定信任路徑、`-dSAFER`、逾時與暫存隔離。不因此自動升級 VM 套件。

## AICC VM 盤點（Owner，2026-12-09）

- CentOS 8；PHP 7.2.24；CLI 無 Imagick；無 ImageMagick `convert`
- Ghostscript 9.25 已裝，路徑 `/bin/gs`
- 本外掛**不**改 VM、不安裝套件、不改 PHP `disable_functions`

## VM 診斷與轉圖驗證

在 Moodle 根目錄、建議以 php-fpm 同使用者執行：

```bash
sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php
sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php --probe-pdf=1
sudo -u apache php local/tm_certification/cli/diagnose_cert_thumbnails.php --issueid=<已核發issueid> --width=220
```

另請比對 FPM 與 CLI 的 `disable_functions`（若 `proc_open`/`exec` 被禁，GS 備援無法使用）。

## 未改動

證書核發／下載／資格判定、Moodle 核心／Theme、原始檢定站、Phase 0–7 UI。
