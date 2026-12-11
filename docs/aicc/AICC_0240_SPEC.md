# AICC 0.24.0 開發契約（P0）

基準：`f04f7c9694c8197aad97b395779ddc5f6c8fdd65`（0.23.4-AICC／`2026121007`）。  
本文件只鎖定現況與後續實作邊界。P1 文案交付前不改業務程式。

## 角色與入口

導覽來源：`dashboard_helper::shell_nav_for_view()`。角色頁面不是寫死 role shortname，權限走 `permissions_manager` 與 `admin_menu` 的 capability。

| 視圖 | Sidebar |
|---|---|
| 學員 `examinee` | 首頁、教材、我的證書 |
| 講師 `instruct` | 首頁、教材、講師專屬資源（課程 mapping 可用時）、場次申請、我的證書；具批次下載權限時加證書批次 |
| 管理 | 首頁＋ `admin_menu` 營運項與設定項（場次、申請審核、考場、講師等級、評量、外觀等） |

共用殼層：`dashboard_helper`（header、sidebar、user menu）、`javascript/dashboard_shell.js`、外掛 CSS。禁止改 Moodle Core 與 `theme/aicc`。

目前沒有「我的開課」頁。講師場次清單與申請摘要在 `dashboard_helper::render_dashboard_instruct_panels()`。申請表單在 `apply.php`。管理審核在 `admin/review.php`。

## 考場資料（現況）

表：`local_tm_cert_venues`。

既有欄位：`id`、`venuecode`、`name`、`certlevel`、`passedat`、`active`、`timecreated`、`timemodified`、`createdby`。  
唯一鍵：`(venuecode, certlevel)`。同一考場代碼可因等級分成多列。

不存在：國家／地區、縣市、完整地址、緯度、經度、公開於考場一覽、官方網站、公開聯絡資訊。

`active` 預設 1，是營運啟用旗標。`catalog_manager::get_venues()` 預設只回傳 active。這不是「公開於考場一覽」開關。  
`passedat` 是既有合格日期欄，本階段不把它做成新的效期篩選。

### 公開規則（對齊 Owner，避免和 `active` 衝突）

- 考場一覽不依 `active`、不依 `passedat` 自動剔除。
- 另增手動公開欄位，與 `active` 分開。既有列升級後預設公開，讓「所有已建立考場」出現在清單；Admin 可再關閉。
- 清單上不得把考場標成「有效認證」。
- 缺座標仍可出現在清單。缺地址但有有效座標仍可有地圖標記。
- 前台不回傳內部備註、申請文件、講師私人 email／電話。

新增欄位皆選填（公開旗標除外，它有預設值）。只允許 Admin 寫入，沿用 sesskey。

## 角色優先

`resolve_dashboard_view` 順序是管理（含審核）＞講師＞學員。管理帳號看到的是管理殼層，不會同時套講師 Sidebar。講師身份來自身分 capability 與設定中的角色 id，不寫死 shortname。

## 場次與成果資料（現況，Dashboard 不得加表）

| 資料 | 來源 | 與統計的關係 |
|---|---|---|
| 場次歸屬 | `local_tm_cert_sessions.instructorid` | 只統計此欄可確認的講師。空值不得自行分配。遷移匯入會寫入對應到的 `instructorid` |
| 場次狀態 | `session_manager::STATUS_OPEN = 1`、`STATUS_ENDED = 0` | 沒有「取消場次」狀態，不新增。完成場次＝`STATUS_ENDED`。進行中不計入完成場次 |
| 場次時間 | `starttime`（Unix） | 月份趨勢用開始時間，以年＋月分組，不把不同年的同一月合併 |
| 一次檢定 | `local_tm_cert_enrols` 一列 | `ENROL_APPROVED=1` 才算應試人次。`ENROL_PENDING=0` 與 `ENROL_CANCELLED=2`（自場次移除）不算。重考是另一筆名冊，不是 Quiz attempt |
| 通過判定 | `assessment_manager::evaluate_overall()` | `overall === true` 通過；`overall === false` 未通過；`overall === null` 尚未評完，不進通過率分母。Quiz attempt 只服務筆試分項，不得逐次 attempt 加總 |
| 缺考 | `local_tm_cert_rollcall.status = absent` | 該名冊列不進通過率分母。沒有另外的缺考欄位 |
| 申請 | `local_tm_cert_apps` | `0 pending`／`1 approved`／`2 rejected`。申請不是成果 |

### 指標對應（P3 契約）

| 指標 | 計算 | 不計入 |
|---|---|---|
| 累積完成場次 | 該講師 `instructorid` 且 `status = STATUS_ENDED` 的場次數 | 進行中場次；`instructorid` 為 0 的場次 |
| 累積檢定人次 | 上述統計範圍內 `ENROL_APPROVED` 名冊列數 | 待審、已移除、Quiz attempt 次數 |
| 累積通過人次 | 上述名冊中 `evaluate_overall().overall === true` | 未評完、未通過、缺考 |
| 檢定通過率 | 通過人次 ÷（`overall` 已是 true 或 false、且非缺考）的人次 | 分母 0 時顯示「—」 |
| 每月趨勢 | 同上口徑，桶為場次 `starttime` 的年－月 | 不提供年度篩選 |
| 各等級 | 同上口徑，依場次 `certlevel` | 不新增等級 |

取消場次：資料庫沒有這個狀態。不把「已結束」當成取消，也不另建狀態。此限制保留在交付說明。

統計查詢須按講師一次取出場次、名冊、點名與分項結果，禁止對每筆名冊各打一輪查詢。不得把結果寫回資料庫。

## 版本

下一版目標 `0.24.0-AICC`。Moodle version id 必須大於 `2026121007`。`db/upgrade.php` 最後的 savepoint 是 `2026121001`；`2026121002`–`2026121007` 沒有結構變更。只有考場新欄位需要 upgrade script。Dashboard 與我的開課不加表、不加欄。

## 已知限制

- 不操作 VM，不部署。
- 0.23.4 三項實機安全驗證維持 NOT TESTED。
- 文案正式套用必須等 Owner 回傳核准 Markdown。P1 只盤點，不改原文。
