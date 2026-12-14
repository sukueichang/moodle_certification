# R18 — Admin 場次刪除機制與資料影響盤點（P0）

**基準程式：** `session_manager::delete_session`（`classes/session_manager.php`）  
**Admin 入口：** `admin/sessions.php`（`action=delete` + sesskey + JS `confirm`）  
**盤點日期：** 2026-12-14

## 實際刪除程式碼

```php
$DB->delete_records('local_tm_cert_enrols', ['sessionid' => $id]);
$DB->delete_records('local_tm_cert_sessions', ['id' => $id]);
```

僅此兩步。不刪 Moodle `user`、不取消課程選課、不刪 quiz／customcert。

## 分類

### 1. 會被永久刪除
| 資料 | 說明 |
|---|---|
| `local_tm_cert_sessions` 該列 | 場次基本資料 |
| `local_tm_cert_enrols` 該場次所有列 | 本場次學員報名／名冊 |

### 2. 僅解除關聯／可能殘留 orphan
| 資料 | 說明 |
|---|---|
| `local_tm_cert_apps.sessionid` | **0.26.6 起**刪除時改為 `NULL`（申請列保留，僅解除場次關聯） |
| `local_tm_cert_rollcall` | **不會**被 `delete_session` 刪除 → 若有簽到會 orphan（講師路徑有紀錄則禁止刪除） |
| `local_tm_cert_assess_res` | 依 enrolid；enrol 刪後成績列 orphan（講師路徑有分數則禁止刪除） |

### P0 獨立盤點對照
獨立 read-only 盤點（[P0 刪除盤點](0280b81c-f3c0-4271-a114-06a783be5156)）與上表一致：不刪 user／quiz／證書／選課；Admin 仍為 GET+JS confirm（依規格不改 Admin UI）；講師路徑另做 ownership／資格閘／POST 確認／CAPTCHA／`sessdellog`。

### 3. 不受影響、仍保留
| 資料 | 說明 |
|---|---|
| Moodle `user` 帳號 | 不刪 |
| 其他場次 `local_tm_cert_enrols` | 不刪 |
| `quiz_attempts`／成績簿 | 不刪 |
| `customcert_issues`／證書檔 | 不刪 |
| Moodle 課程選課（manual enrol） | 不取消 |
| `local_tm_cert_candidates`／`niduniq` | 不刪 |
| `local_tm_cert_pwbackup` | 不刪 |

### 4. 間接影響
- 講師／Dashboard 統計不再計入該場次。
- 名冊、QR、術科頁無法再開該 `sessionid`。
- 若曾有 orphan 的 rollcall／assess_res，Admin 刪除後更難對帳（既有風險）。

## 講師開放評估

| 風險 | 結論 |
|---|---|
| 刪除學員帳號 | **無**（機制不刪 user） |
| 刪其他場次報名 | **無** |
| 刪其他場次成績／證書 | **無** |
| 影響其他課程選課 | **無** |
| 有檢定紀錄時 orphan | **有**（Admin 既有缺口）→ 講師路徑必須以紀錄閘門阻擋，不得在有 rollcall／作答／成績／結果／證書時呼叫刪除 |

**決策（0.26.6）：** 可沿用同一 `delete_session` 給講師，但僅在「無禁止類檢定相關紀錄」時執行；Admin 行為不變。不另建平行刪除引擎。

## 0.26.7 修正 — 學員生命週期對齊名單移除

Owner 確認後：整場刪除前對**非 cancelled** 報名列依序呼叫 `assess_roster_removal` → `remove_from_roster`（A～D 規則不變），再 `delete_session` 清除場次與剩餘列。

| 角色 | 場次資格 | 學員清理 |
|---|---|---|
| 講師 | 仍禁止有 rollcall／quiz／成績／結果／證書 | 與名單移除相同 |
| Admin | 原資格不變（可刪有歷史紀錄場次） | 與名單移除相同；有歷史時 UI 警告簽到會被清 |

確認彈窗以預判筆數說明影響；執行前 fingerprint 不符則中止。日誌 `detailjson.stats` 含刪帳／保留／釋放編號／還原密碼等計數。

## CAPTCHA

既有 `captcha_manager`（帳號查詢／登入圖像驗證）：session 綁定、TTL、單次使用、後端驗證、無外部套件。  
**R18 採用：** 同機制、獨立 `SESSION_KEY`，並綁定 `userid` + `sessionid` + 刪除意圖。不另做滑動拼圖（避免新相依；圖像 CAPTCHA 已滿足安全與鍵盤操作）。

## 操作日誌

既有：`local_tm_cert_nidaudit`、`local_tm_cert_acctqlog`、`local_tm_cert_orphan_log`（皆非場次刪除）。  
Moodle 標準 logstore 可寫 event，但查閱分散。  
**R18：** 新增 `local_tm_cert_sessdellog`（場次刪除後仍可查）；Admin 於「場次管理」頁下方或專頁查閱。
