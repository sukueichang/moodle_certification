# Phase 8 — Dashboard「我的證書」展示區

## 技術盤點

| 項目 | 現況 |
|------|------|
| 證書模組 | Moodle `mod_customcert`；外掛透過 `certificate_helper` 讀取對應檢定課程證書 |
| 核發紀錄 | `customcert_issues`（`issueid`）；`STATUS_ISSUED` vs `STATUS_RECEIVABLE` |
| PDF 產生 | `mod_customcert\template::generate_pdf`；外掛 `generate_pdf_for_user` **會**在尚無 issue 時核發 |
| 歷史已核發 | `get_user_exam_certificates` 已含歷史 issue 列 |
| PDF→圖 | 需 PHP **Imagick**（PDF delegate 通常要 **Ghostscript**） |
| 既有縮圖／pluginfile | Phase 8 前無；新增 `certificate_thumbnail` filearea |

## 實作方式

1. **`certificate_thumbnail_service`**
   - 僅 `STATUS_ISSUED` + `issueid > 0`
   - `pdf_bytes_for_issued()`：驗證 `customcert_issues` 所有權後再 `generate_pdf`，**不**呼叫 `issue_certificate`
   - Imagick 轉第一頁 JPEG；Moodle File API 快取；fingerprint（issue + template + width）失效舊檔
   - 縮圖失敗 fail-soft；儀表板仍可載入
2. **`local_tm_certification_pluginfile`**：登入 + 本人／管理員；禁止公開猜 URL
3. **儀表板**：學員／講師 home body 注入 gallery；零張已核發 → 不輸出 DOM
4. **Appearance**：`dash_certs_enabled`（預設開）、`dash_certs_thumb_width`（120–480，預設 220）+ 即時預覽

## VM 相依（需 Owner 核准後才可安裝）

開發／打包機偵測：**Imagick 未載入、Ghostscript 未見於 PATH**。  
正式／測站若要顯示真實 PDF 縮圖，需安裝：

- PHP `imagick` 擴充（含 PDF 格式）
- Ghostscript（Imagick PDF delegate）

**未安裝時行為**：展示區仍列出已核發證書之等級與日期；媒體區為中性比例框（無虛構證書圖）。

## 未改動

證書核發／下載／資格判定、Moodle 核心／Theme、原始檢定站、Phase 0–7 UI。
