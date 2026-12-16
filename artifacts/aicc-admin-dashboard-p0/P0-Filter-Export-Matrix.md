# P0-C：篩選器與 Excel Raw Data 欄位對照表

## 1. 時間篩選與粒度規格（Spec #9：B－進階）

### 1.1 時間區間選項
| 模式 | 說明 | 預設 |
|---|---|---|
| `all` | 全部歷史 | **預設** |
| `this_month` | 本月（當月 1 日 00:00 至當月最後一日 23:59:59） | — |
| `this_quarter` | 本季（Q1–Q4 起訖） | — |
| `this_year` | 本年度（當年 1/1 至 12/31） | — |
| `last_12m` | 最近 12 個月（含本月往前 12 個月） | — |
| `year` | 指定年度（單選下拉：依資料最早年份至今年） | — |
| `month` | 指定月份（`YYYY-MM`） | — |
| `custom` | 自訂日期區間（起日 `date_from`、迄日 `date_to`） | — |

### 1.2 圖表統計粒度切換
- **月粒度（`month`）**／**年粒度（`year`）** 切換，僅影響時間趨勢圖表 X 軸聚合，不開發同期比較或成長率。

### 1.3 不受期間篩選影響之項目（介面強制標示「全歷史累計」／「即時狀態」）
- 累計總數 KPI（累計學生、累計講師、累計考場、累計場次）
- 講師資格效期即時分布（有效／即將到期／已到期／待設定）
- 行政管理資訊 4 項（即將舉辦 30 天內、進行中場次、講師資格即將到期 30 天內、講師資格已到期）

---

## 2. 基礎資料篩選器規格（Spec #10：A－基礎）

- 支援：**關鍵字搜尋**、**時間區間**、**既有欄位單選下拉篩選**、**清除全部篩選**。
- 不同欄位一律採 **AND** 條件。
- **不開發**：多選篩選、自訂顯示欄位、儲存篩選條件、跨頁籤保留篩選。

---

## 3. Excel Raw Data 匯出規範（Spec #11：B－既有具業務價值欄位）

- **檔案格式**：單一 `.xlsx` 檔案、單一工作表（建議採用 Moodle 3.10.4 內建 `lib/excellib.class.php` `MoodleExcelWorkbook`）。
- **資料範圍**：匯出符合目前篩選條件之**全部資料**，不受畫面分頁限制。
- **不包含**：公式、圖表、樞紐分析表、多工作表；文字列一律經公式注入中和（`csv_neutralize`）。
- **嚴格排除敏感資料**：身分證字號（`tmnationalid` / `local_tm_cert_niduniq`）、密碼與雜湊（`user.password` / `local_tm_cert_pwbackup`）、簽到 Token（`sessions.checkintoken`）、邀請碼、稽核 IP 等**絕對不匯出**。

---

## 4. 各頁籤欄位對照表（業務實體定義、畫面顯示、Excel 匯出、篩選器）

### 4.1 學生頁籤 — 每列實體：**1 位不重複學生（`{user}.id`）**
> 去重原則：依 `{user}.id` 彙總，避免因多次報名造成列重複。

| 頁籤 | 業務欄位 | 實際來源 | 畫面顯示 | Excel 匯出 | 篩選器 | 備註 |
|---|---|---|---|---|---|---|
| 學生 | 考生編號 | `local_tm_cert_candidates.candidateid`（fallback `user.username` 6 碼） | 是 | 是 | 關鍵字 | 終身 6 碼 |
| 學生 | 姓名 | `user.lastname` + `user.firstname` | 是 | 是 | 關鍵字 | 姓＋名 |
| 學生 | 電子郵件 | `user.email` | 是 | 是 | 關鍵字 | 非敏感聯絡欄 |
| 學生 | 所屬機構／學校 | `user.institution` | 是 | 是 | 關鍵字 | 空白顯示「—」 |
| 學生 | 部門／系所 | `user.department` | 否 | 是 | 否 | 畫面未顯示但具業務價值 |
| 學生 | 縣市 | `user.city` | 否 | 是 | 否 | 既有欄位 |
| 學生 | 帳號建立日期 | `user.timecreated` | 是 | 是 | 時間區間 | 原始業務日期（遷移已保留） |
| 學生 | 報名人次 | `COUNT(e.id)` (`status=1`) | 是 | 是 | 否 | 期間內／全部 |
| 學生 | 實際應考人次 | `instructor_stats` 應考認定 | 是 | 是 | 否 | 排除缺席 |
| 學生 | 最高報考／通過級別 | `sessions.certlevel` | 是 | 是 | 單選（級別） | `basic`/`intermediate`/`advanced` |
| 學生 | 檢定結果狀態 | `overall_for()` 彙總 | 是 | 是 | 單選（結果） | 通過／未通過／待定／未應考 |
| 學生 | 最後應考日期 | `MAX(sessions.starttime)` | 否 | 是 | 否 | 業務參考欄 |
| 學生 | 是否已核發證書 | `EXISTS(customcert_issues)` | 否 | 是 | 否 | 僅計實際已核發 |

*(明確排除：`tmnationalid`、`local_tm_cert_niduniq`、`user.password`、`pwbackup`)*

---

### 4.2 講師頁籤 — 每列實體：**1 位不重複講師（`{user}.id`）**
> 去重原則：依 `{user}.id` 彙總，授權級別以逗號串接顯示，避免因多級別資格造成列重複。

| 頁籤 | 業務欄位 | 實際來源 | 畫面顯示 | Excel 匯出 | 篩選器 | 備註 |
|---|---|---|---|---|---|---|
| 講師 | 講師姓名 | `user.lastname` + `user.firstname` | 是 | 是 | 關鍵字 | — |
| 講師 | 帳號 | `user.username` | 否 | 是 | 關鍵字 | — |
| 講師 | 電子郵件 | `user.email` | 是 | 是 | 關鍵字 | — |
| 講師 | 所屬機構 | `user.institution` | 是 | 是 | 關鍵字 | 空值標「未填寫」 |
| 講師 | 地區／縣市 | `user.city`（fallback `user.country`） | 是 | 是 | 單選（縣市） | 空值標「未填寫」 |
| 講師 | 授權級別 | `local_tm_cert_instlvl.certlevel` (`active=1`) | 是 | 是 | 單選（級別） | 逗號串接 |
| 講師 | 資格效期狀態 | `catalog_manager::get_instructor_certificate_status()` | 是 | 是 | 單選（效期狀態） | 有效／即將到期／已到期／待設定 |
| 講師 | 取證日期 | `local_tm_cert_instrcert.certifiedat` | 否 | 是 | 時間區間 | 原始業務日期 |
| 講師 | 續證日期 | `local_tm_cert_instrcert.renewedat` | 否 | 是 | 否 | — |
| 講師 | 效期到期日 | 動態計算 `expiresat` | 是 | 是 | 否 | 依級別有效月數與開課展延設定 |
| 講師 | 活躍狀態 | 期間開課數 `>= 1` vs `0` | 是 | 是 | 單選（活躍狀態） | 見 OD-02 |
| 講師 | 開課場次數（及各級別場次） | `local_tm_cert_sessions` | 是 | 是 | 否 | Excel 拆出初／中／高三欄 |
| 講師 | 報名人數／人次 | `local_tm_cert_enrols` | 是 | 是 | 否 | — |
| 講師 | 應考人數／人次 | `instructor_stats` 規則 | 是 | 是 | 否 | — |
| 講師 | 檢定通過率 | `instructor_stats` `passed/denominator` | 是 | 是 | 否 | 與講師 Dashboard 一致 |
| 講師 | 核發證書數 | `{customcert_issues}` 歸屬統計 | 是 | 是 | 否 | 見 OD-03 歸屬說明 |
| 講師 | 最後開課日期 | `MAX(sessions.starttime)` | 是 | 是 | 否 | 無則「—」 |

---

### 4.3 考場頁籤 — 每列實體：**1 筆考場紀錄（`local_tm_cert_venues.id`）**
> 註：依 OD-05 確認後，若改為實體據點彙總則每列為 `DISTINCT venuecode`；預設以 `local_tm_cert_venues.id` 為列，避免遺失級別與認證日期。

| 頁籤 | 業務欄位 | 實際來源 | 畫面顯示 | Excel 匯出 | 篩選器 | 備註 |
|---|---|---|---|---|---|---|
| 考場 | 考場代碼 | `local_tm_cert_venues.venuecode` | 是 | 是 | 關鍵字 | — |
| 考場 | 考場名稱 | `local_tm_cert_venues.name` | 是 | 是 | 關鍵字 | — |
| 考場 | 檢定級別 | `local_tm_cert_venues.certlevel` | 是 | 是 | 單選（級別） | `basic`/`intermediate`/`advanced` |
| 考場 | 國家 | `local_tm_cert_venues.country` | 否 | 是 | 否 | 既有欄位 |
| 考場 | 縣市 | `local_tm_cert_venues.city` | 是 | 是 | 單選（縣市） | 空值標「未填寫」 |
| 考場 | 地址 | `local_tm_cert_venues.address` | 否 | 是 | 關鍵字 | 業務價值欄 |
| 考場 | 認證通過日期 | `local_tm_cert_venues.passedat` | 否 | 是 | 時間區間 | fallback `timecreated` |
| 考場 | 啟用狀態 | `local_tm_cert_venues.active` | 否 | 是 | 否 | `1=啟用 / 0=停用` |
| 考場 | 活躍狀態 | 期間舉辦場次 `>= 1` vs `0` | 是 | 是 | 單選（活躍狀態） | 見 OD-05 |
| 考場 | 開課場次數 | `COUNT(sessions.id)` | 是 | 是 | 否 | — |
| 考場 | 報名人數／人次 | `local_tm_cert_enrols` | 是 | 是 | 否 | — |
| 考場 | 應考人數／人次 | `instructor_stats` 規則 | 是 | 是 | 否 | — |
| 考場 | 最後舉辦日期 | `MAX(sessions.starttime <= now)` | 是 | 是 | 否 | 無則「—」 |
| 考場 | 即將舉辦場次數 | `COUNT(s.id WHERE status=1 AND starttime>now)` | 是 | 是 | 否 | — |
| 考場 | 聯絡方式／網站 | `venues.contact`, `venues.website` | 否 | 是 | 否 | 公開業務欄位 |

---

### 4.4 場次頁籤 — 每列實體：**1 場檢定場次（`local_tm_cert_sessions.id`）**

| 頁籤 | 業務欄位 | 實際來源 | 畫面顯示 | Excel 匯出 | 篩選器 | 備註 |
|---|---|---|---|---|---|---|
| 場次 | 場次 ID | `local_tm_cert_sessions.id` | 否 | 是 | 否 | 唯一識別 |
| 場次 | 場次名稱 | `local_tm_cert_sessions.name` | 是 | 是 | 關鍵字 | — |
| 場次 | 檢定級別 | `local_tm_cert_sessions.certlevel` | 是 | 是 | 單選（級別） | — |
| 場次 | 場次狀態 | 依 `status, starttime, endtime` 推導 | 是 | 是 | 單選（狀態） | 即將舉辦／進行中／已結束（OD-06） |
| 場次 | 開始時間 | `local_tm_cert_sessions.starttime` | 是 | 是 | 時間區間 | 業務日期 |
| 場次 | 結束時間 | `local_tm_cert_sessions.endtime` | 是 | 是 | 否 | — |
| 場次 | 授課講師 | `{user}` (`s.instructorid = u.id`) | 是 | 是 | 關鍵字 | — |
| 場次 | 考場名稱 | `local_tm_cert_venues.name`（fallback `s.venue`） | 是 | 是 | 關鍵字 | — |
| 場次 | 考場縣市 | `local_tm_cert_venues.city` | 是 | 是 | 單選（縣市） | — |
| 場次 | 報名人次 | `COUNT(enrols.id)` (`status=1`) | 是 | 是 | 否 | — |
| 場次 | 實際應考人次 | `instructor_stats` 規則 | 是 | 是 | 否 | — |
| 場次 | 建立日期 | `local_tm_cert_sessions.timecreated` | 否 | 是 | 否 | 參考欄 |

*(明確排除：`sessions.checkintoken`)*

---

### 4.5 檢定成果頁籤 — 每列實體：**1 筆場次報名應考紀錄（`local_tm_cert_enrols.id`）**
> 去重原則：每列唯一對應 `(sessionid, userid)`（`uq_session_user`），不重複展開多筆評量明細。

| 頁籤 | 業務欄位 | 實際來源 | 畫面顯示 | Excel 匯出 | 篩選器 | 備註 |
|---|---|---|---|---|---|---|
| 檢定成果 | 考生編號 | `local_tm_cert_candidates.candidateid` | 是 | 是 | 關鍵字 | — |
| 檢定成果 | 學生姓名 | `user.lastname` + `user.firstname` | 是 | 是 | 關鍵字 | — |
| 檢定成果 | 電子郵件 | `user.email` | 否 | 是 | 關鍵字 | — |
| 檢定成果 | 所屬機構 | `user.institution` | 否 | 是 | 關鍵字 | — |
| 檢定成果 | 場次名稱 | `local_tm_cert_sessions.name` | 是 | 是 | 關鍵字 | — |
| 檢定成果 | 檢定日期 | `local_tm_cert_sessions.starttime` | 是 | 是 | 時間區間 | 業務日期 |
| 檢定成果 | 檢定級別 | `local_tm_cert_sessions.certlevel` | 是 | 是 | 單選（級別） | — |
| 檢定成果 | 授課講師 | `{user}` (`s.instructorid`) | 是 | 是 | 關鍵字 | — |
| 檢定成果 | 考場名稱 | `local_tm_cert_venues.name` | 否 | 是 | 否 | — |
| 檢定成果 | 點名狀態 | `local_tm_cert_rollcall.status` | 是 | 是 | 單選（點名） | 出席／遲到／缺席／未點名 |
| 檢定成果 | 筆試分數 | `grade_grades` / `quiz_attempts` | 是 | 是 | 否 | 空值顯示「—」（不視為 0） |
| 檢定成果 | 實作分數 | `local_tm_cert_assess_res.score`（fallback `enrols.practicalscore`） | 是 | 是 | 否 | 空值顯示「—」 |
| 檢定成果 | 檢定總評 | `overall_for()` | 是 | 是 | 單選（結果） | 通過／未通過／待定 |

---

### 4.6 證書頁籤 — 每列實體：**1 張已核發證書（`{customcert_issues}.id`）**
> 僅含實際已核發紀錄（`STATUS_ISSUED`），嚴格排除待核發（`STATUS_RECEIVABLE`）。

| 頁籤 | 業務欄位 | 實際來源 | 畫面顯示 | Excel 匯出 | 篩選器 | 備註 |
|---|---|---|---|---|---|---|
| 證書 | 證書編號 | `{customcert_issues}.code` | 是 | 是 | 關鍵字 | 唯一證書碼 |
| 證書 | 考生編號 | `local_tm_cert_candidates.candidateid` | 是 | 是 | 關鍵字 | — |
| 證書 | 持有人姓名 | `user.lastname` + `user.firstname` | 是 | 是 | 關鍵字 | — |
| 證書 | 電子郵件 | `user.email` | 是 | 是 | 關鍵字 | — |
| 證書 | 所屬機構 | `user.institution` | 是 | 是 | 關鍵字 | — |
| 證書 | 檢定級別 | `mapping_course_{level}` 反查 | 是 | 是 | 單選（級別） | `basic`/`intermediate`/`advanced` |
| 證書 | 課程名稱 | `{course}.fullname` | 否 | 是 | 否 | 業務參考欄 |
| 證書 | 核發日期 | `{customcert_issues}.timecreated` | 是 | 是 | 時間區間 | 原始業務核發日（遷移已保留） |
| 證書 | 對應場次／講師 | 同級別最近通過場次關聯（可為空） | 否 | 是 | 否 | 歷史直接領證者標「—」（OD-03） |
