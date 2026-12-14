# RELEASE 0.26.6-AICC

**版本：** `0.26.6-AICC`（`$plugin->version = 2026121410`）  
**分支：** `feature/aicc-r01-r07-dashboard-sessions`  
**基準：** 0.26.5-AICC（R11～R15）  
**範圍：** R16～R18。未改 Theme／Core；未合併；未 Tag；未部署。

## 需求完成矩陣

| ID | 狀態 | 驗收重點 |
|---|---|---|
| R16 | 完成 | roster 僅上方「新增學員」；名單區下方重複按鈕已移除 |
| R17 | 完成 | 我的開課／名單／enrol／場次表單局部間距；Dashboard／登入未改 |
| R18 | 完成 | 講師刪除（資格閘、確認、圖像 CAPTCHA、sessdellog）；Admin 刪除不變 |

## Admin 刪除盤點

見 `docs/aicc/R18_SESSION_DELETE_INVENTORY.md`。

摘要：`delete_session` 僅刪 `local_tm_cert_enrols` + `local_tm_cert_sessions`。不刪 user／quiz／證書／課程選課。講師路徑沿用同一函式，但僅在無禁止類檢定紀錄時執行。

## 允許／禁止刪除規則（講師）

依實際資料判斷（非僅狀態／人數）：

| 條件 | 結果 |
|---|---|
| 非本人場次 | 拒絕 |
| 有 rollcall | 拒絕 |
| 有對應筆試 quiz_attempts | 拒絕 |
| 有術科／assess 分數 | 拒絕 |
| 有檢定 overall 結果 | 拒絕 |
| 名冊學員於場次期間有證書核發 | 拒絕 |
| 以上皆無 | 允許（可有報名學員） |

## 確認彈窗文案（最終）

標題：確認刪除此場次？  
影響條列：

- 此檢定場次將永久移除。
- 已加入此場次的學員報名紀錄將被移除（目前 N 人）。
- 學員帳號及其他場次的紀錄不受影響。
- Moodle 課程選課、筆試／證書等其他資料不會一併刪除。
- 刪除後無法直接復原。

## 人機驗證

沿用 AICC 圖像 CAPTCHA（`captcha_manager` 繪製），獨立 session key，綁定 userid＋sessionid，TTL 300s，單次使用，後端驗證。不引入滑動拼圖／外部服務。

流程：刪除 → 資格檢查 → 影響確認 → CAPTCHA → 後端再檢查 → `delete_session` → 寫日誌 → 回我的開課。

## 操作日誌

表：`local_tm_cert_sessdellog`（場次刪除後仍在）。  
**Admin 查閱：** 網站管理路徑「場次管理」`admin/sessions.php` 頁面下方「場次刪除操作紀錄」。

## 視覺證據（隔離 harness）

- `docs/aicc/visual_harness/ops_r16_r18_0.26.6.html`
- `dist/aicc/evidence/0.26.6/ops-r16-r18-desktop.png`
- `dist/aicc/evidence/0.26.6/ops-r16-r18-phone.png`
- DOM：`r16bottom=0 r16top=1 cardGap=12px 16px`

## 已知限制

- Moodle 實機：**NOT VERIFIED**（未授權 VM）。
- 證書與場次無直接 FK；證書阻擋採「名冊學員＋等級證書＋場次開始前後」啟發式，並與成績／結果閘門併用。
- Security Review 後續修補（同版）：POST/ACL 防日誌洪水、刪除交易內 fail-closed 日誌、`FOR UPDATE` TOCTOU、CAPTCHA 改由 service 內驗證、筆試已啟用但未對應 quiz 時 fail-closed。
