# P0-B：統計指標與計算邏輯對照矩陣

> 支援狀態定義：
> - `SUPPORTED`：既有程式或資料可直接支援。
> - `DERIVABLE`：透過簡單的既有資料關聯或聚合即可取得。
> - `NEEDS_DECISION`：資料語意、計算方式或歷史資料存在疑義（詳見 `P0-Owner-Decisions.md`）。
> - `UNSUPPORTED`：缺乏必要資料，無法可靠計算。

---

## 0. 統計支援總覽

| 分類頁籤 | 已確認指標數 | SUPPORTED | DERIVABLE | NEEDS_DECISION | UNSUPPORTED |
|---|---:|---:|---:|---:|---:|
| 總覽（含行政管理資訊） | 12 | 4 | 5 | 3 | 0 |
| 學生 | 9 | 2 | 5 | 2 | 0 |
| 講師 | 11 | 2 | 5 | 4 | 0 |
| 考場 | 8 | 2 | 4 | 2 | 0 |
| 場次 | 4 | 2 | 1 | 1 | 0 |
| 檢定成果 | 5 | 4 | 0 | 1 | 0 |
| 證書 | 1 | 1 | 0 | 0 | 0 |
| **合計** | **50** | **17** | **20** | **13** | **0** |

> 註：總覽頁籤中引用的跨頁籤指標採同源計算口徑；所有 `NEEDS_DECISION` 項目已彙整為 8 項精簡決策題於 `P0-Owner-Decisions.md`，不新增資料表或欄位即可在 Owner 確認口徑後全面實作。

---

## 1. 總覽（含精簡行政管理資訊）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 累計學生數 | `{user}`, `local_tm_cert_candidates`, `local_tm_cert_enrols` | `u.id` 去重（`u.deleted = 0`） | 全站不重複學生數（受 OD-01 母體口徑影響） | 不受期間篩選影響（明確標示累計） | 無全站彙總 | `NEEDS_DECISION` (OD-01) |
| 累計講師數 | `{role_assignments}`, `{context}`, `{user}`, `local_tm_cert_instlvl` | 系統角色 `roles_instruct` 或 `instlvl.active = 1`（`u.deleted = 0 AND u.suspended = 0`） | 全站不重複講師數 | 不受期間篩選影響 | `catalog_manager::get_instructor_users_from_mapping()` | `SUPPORTED` |
| 累計考場數 | `local_tm_cert_venues` | `id` 或 `DISTINCT venuecode` | 全站考場數（受 OD-05 多級別列計數口徑影響） | 不受期間篩選影響 | `catalog_manager::get_venues()` | `NEEDS_DECISION` (OD-05) |
| 累計場次數 | `local_tm_cert_sessions` | 直接計數 | `COUNT(id)` | 不受期間篩選影響 | `session_manager::get_sessions()` | `SUPPORTED` |
| 指定期間新增數量（學生／講師／考場／場次） | 同上 4 實體表 | 依各自業務日期欄位過濾 `[from, to]` | 期間內新增計數 | 學生 `u.timecreated`；講師見 OD-02；考場 `passedat`/`timecreated`；場次 `starttime`（或 `timecreated`） | 無 | `DERIVABLE` |
| 檢定成果及證書摘要 | `local_tm_cert_enrols`, `local_tm_cert_rollcall`, `local_tm_cert_assess_*`, `{customcert_issues}` | 同「檢定成果」與「證書」頁籤 | 應考人次、通過率、已核發證書數 | 檢定成果依 `session.starttime`；證書依 `ci.timecreated` | `instructor_stats` 邏輯、`certificate_helper` SQL | `DERIVABLE` |
| 時間趨勢圖表 | `local_tm_cert_sessions`, `local_tm_cert_enrols`, `{customcert_issues}` | 依月／年粒度分組聚合 | 期間內各月／年場次、應考人次與核發證書趨勢 | `session.starttime`、`ci.timecreated` | `instructor_stats` 月度分組模式 | `DERIVABLE` |
| 檢定級別分布 | `local_tm_cert_sessions` (`certlevel`) + `local_tm_cert_enrols` | `e.sessionid = s.id` | 各級別（`basic`/`intermediate`/`advanced`）場次與應考人次分布 | `s.starttime` | `session_manager::level_options()` | `DERIVABLE` |
| 地區分布 | `local_tm_cert_venues` (`city`, `country`) + `local_tm_cert_sessions` (`venueid`) | `s.venueid = v.id` | 各縣市考場數與舉辦場次數（空值列為「未填寫」，不視為 0） | 考場累計／場次依 `s.starttime` | `venue_directory::search()` facet 模式 | `DERIVABLE` |
| 講師推動統計摘要 | `local_tm_cert_sessions`, `local_tm_cert_enrols`, `local_tm_cert_instlvl` | `s.instructorid = u.id` | 活躍講師數、Top 講師開課場次與通過率摘要（不擴大講師頁籤範圍） | `s.starttime` | `instructor_stats` 模式 | `NEEDS_DECISION` (OD-02) |
| 考場使用統計摘要 | `local_tm_cert_venues`, `local_tm_cert_sessions`, `local_tm_cert_enrols` | `s.venueid = v.id` | 活躍考場數、Top 考場舉辦場次與應考人次摘要（不擴大考場頁籤範圍） | `s.starttime` | 無 | `SUPPORTED`（與 OD-05 連動） |
| 行政管理資訊（4 項即時指標） | `local_tm_cert_sessions` (`status, starttime, endtime`)、`local_tm_cert_instrcert` + `local_tm_cert_instlvl` | 即時比對 `$now` 與 `$now + 30 days` | 1. 即將舉辦場次（未來 30 天）<br>2. 進行中場次<br>3. 講師資格即將到期（未來 30 天）<br>4. 講師資格已到期 | **即時狀態，不受歷史期間影響** | `catalog_manager::get_instructor_levels_status()`、`session_manager::sync_auto_end()` | `SUPPORTED`（跳轉參數需於 P1 補齊，見 OD-06） |

---

## 2. 學生頁籤（規格 #3：B－進階）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 累計學生人數 | `{user}`, `local_tm_cert_candidates`, `local_tm_cert_enrols` | `u.id` 去重，`u.deleted = 0` | 全站去重學生總數 | 不受期間篩選影響 | 無 | `NEEDS_DECISION` (OD-01) |
| 期間新增學生人數 | 同上 | 篩選原始建立日期於 `[from, to]` | 期間內新增不重複學生數 | `{user}.timecreated`（遷移已保留原值；不用 `candidates.timecreated` 以免受 `legacy_name_migrator` 污染） | 無 | `DERIVABLE` |
| 報名人數（不重複） | `local_tm_cert_enrols` (`userid, status`), `local_tm_cert_sessions` (`starttime`) | `e.sessionid = s.id` | `COUNT(DISTINCT e.userid)` WHERE `e.status = 1`（或 `<> 2`） | `s.starttime`（場次日期）或 `e.timecreated` | `session_manager::count_enrols()` | `SUPPORTED` |
| 報名人次 | `local_tm_cert_enrols` (`id, status`), `local_tm_cert_sessions` | `e.sessionid = s.id` | `COUNT(e.id)` WHERE `e.status = 1`（或 `<> 2`） | `s.starttime` | `dashboard_helper::count_enrols_since()` | `SUPPORTED` |
| 各級別報名人數 | `local_tm_cert_enrols`, `local_tm_cert_sessions` (`certlevel`) | `e.sessionid = s.id` GROUP BY `s.certlevel` | 各級別 `COUNT(DISTINCT e.userid)` | `s.starttime` | 無 | `DERIVABLE` |
| 實際應考人數（不重複） | `local_tm_cert_enrols`, `local_tm_cert_rollcall`, `local_tm_cert_assess_*`, `local_tm_cert_sessions` | 同 `instructor_stats` 應考認定 | 符合應考條件之 `COUNT(DISTINCT e.userid)` | `s.starttime` | `instructor_stats` 規則 | `DERIVABLE` |
| 實際應考人次 | 同上 | 同 `instructor_stats` 應考認定 | 符合應考條件之 `COUNT(e.id)` | `s.starttime` | `instructor_stats::add_attempt()` | `DERIVABLE` |
| 通過及未通過檢定人數 | 同上 + `overall_for()` | 依 `e.userid` 去重或人次彙總 | 需確認：同一學生跨場次「先未通過後通過」於學生頁籤如何歸類人數 | `s.starttime` | `instructor_stats::overall_for()` | `NEEDS_DECISION` (OD-07) |
| 學生新增時間趨勢／各級別應考時間趨勢 | `{user}`、`local_tm_cert_enrols` + `local_tm_cert_sessions` | 依月（`YYYY-MM`）或年（`YYYY`）分組 | 期間內各月／年新增學生數；各級別月／年應考人次 | 新增：`u.timecreated`；應考：`s.starttime` | `instructor_stats` 月度分組模式 | `DERIVABLE` |

---

## 3. 講師頁籤（規格 #4：C－完整）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 累計及期間新增講師人數 | `{role_assignments}`, `{user}`, `local_tm_cert_instlvl`, `local_tm_cert_instrcert` | `u.id` 去重 | 累計總數不受期間影響；期間新增依業務取證／授權日期 | `COALESCE(NULLIF(certifiedat,0), MIN(instlvl.timecreated), u.timecreated)` | `catalog_manager::get_instructor_users_from_mapping()` | `NEEDS_DECISION` (OD-02) |
| 有效資格／已到期／即將到期人數 | `local_tm_cert_instlvl`, `local_tm_cert_instrcert`, `local_tm_cert_sessions`（若啟用開課展延） | 呼叫 `catalog_manager` 計算每位講師 `expiresat` | `valid`（`expiresat >= now + 30d`）、即將到期（`now < expiresat < now + 30d`）、`expired`（`now >= expiresat`）；`pending`（未設取證日）另列不視為 0 | 即時狀態（不受期間篩選） | `catalog_manager::get_instructor_certificate_status()` / `get_instructor_levels_status()` | `SUPPORTED` |
| 新增講師時間趨勢 | `local_tm_cert_instrcert`, `local_tm_cert_instlvl`, `{user}` | 依月／年分組 | 期間內每月／年新增講師數 | 同新增講師時間依據（OD-02） | 無 | `DERIVABLE` |
| 活躍及非活躍講師人數 | 講師母體 LEFT JOIN `local_tm_cert_sessions` (`instructorid`) | `s.instructorid = u.id` | 活躍 = 期間內（或近 12 個月）開課場次 >= 1；非活躍 = 0（待確認） | `s.starttime` | 無 | `NEEDS_DECISION` (OD-02) |
| 各講師開課場次 | `local_tm_cert_sessions` (`instructorid, starttime, status`) | GROUP BY `instructorid` | 期間內該講師負責之場次數（可區分全部 vs 已結束） | `s.starttime` | `instructor_stats::load_sessions()` | `SUPPORTED` |
| 各講師報名及應考人數／人次 | `local_tm_cert_sessions` JOIN `local_tm_cert_enrols` + `rollcall` + `assess` | `e.sessionid = s.id` GROUP BY `s.instructorid` | 報名人次 `COUNT(e.id)`、報名人數 `COUNT(DISTINCT e.userid)`、應考人次與應考人數 | `s.starttime` | `instructor_stats` 邏輯 | `DERIVABLE` |
| 各講師最後開課日期 | `local_tm_cert_sessions` (`instructorid, starttime`) | `MAX(s.starttime)` | 最近一場開課之 `starttime`（無則顯示「—」） | 全歷史或期間內（建議全歷史最後開課日） | `catalog_manager::get_instructor_last_taught_at()` | `DERIVABLE` |
| 各講師檢定通過率 | 同 `instructor_stats::summary($userid)` | 100% 沿用講師 Dashboard 口徑 | `passed / denominator`（僅已結束場次，排除缺席與待定分母） | `s.starttime` | `instructor_stats::summary()` | `DERIVABLE`（批次化避免 N+1） |
| 各講師證書核發數量 | `{customcert_issues}` + `{customcert}` + `local_tm_cert_enrols` + `local_tm_cert_sessions` | `{customcert_issues}` 無 `sessionid`/`instructorid` 欄位 | 需確認歸屬規則：以同級別最近通過場次之講師歸屬（見 OD-03） | `ci.timecreated` | `certificate_helper` SQL | `NEEDS_DECISION` (OD-03) |
| 各講師級別開課分布 | `local_tm_cert_sessions` (`instructorid, certlevel`) | GROUP BY `instructorid, certlevel` | 各講師於 `basic`/`intermediate`/`advanced` 開課場次數 | `s.starttime` | `session_manager::level_options()` | `DERIVABLE` |
| 講師地區及所屬機構分布 | `{user}` (`city, country, institution`) | 講師母體 GROUP BY `city`, `institution` | 依 `{user}.city`（空值標「未填寫」）與 `{user}.institution`（空值標「未填寫」）彙總 | 累計（講師主檔） | 無 | `NEEDS_DECISION` (OD-04) |

---

## 4. 考場頁籤（規格 #5：B－進階）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 累計及期間新增考場數 | `local_tm_cert_venues` (`id, venuecode, certlevel, passedat, timecreated`) | 依 `id` 或 `DISTINCT venuecode` | 需確認多級別列計數方式（OD-05）；新增日期優先 `COALESCE(NULLIF(passedat,0), timecreated)` | `passedat` / `timecreated` | `catalog_manager::get_venues()` | `NEEDS_DECISION` (OD-05) |
| 各縣市考場數 | `local_tm_cert_venues` (`city, country`) | GROUP BY `TRIM(city)` | 各縣市考場數量（空白歸類為「未填寫」，不視為 0） | 累計 | `venue_directory::search()` facet | `SUPPORTED` |
| 考場新增時間趨勢 | `local_tm_cert_venues` (`passedat, timecreated`) | 依月／年分組 | 期間內每月／年新增考場數 | `COALESCE(NULLIF(passedat,0), timecreated)` | 無 | `DERIVABLE` |
| 活躍及非活躍考場數 | `local_tm_cert_venues` LEFT JOIN `local_tm_cert_sessions` (`venueid`) | `s.venueid = v.id` | 需確認活躍定義：期間內有舉辦場次 vs `venues.active = 1`（OD-05） | `s.starttime` | 無 | `NEEDS_DECISION` (OD-05) |
| 各考場開課場次 | `local_tm_cert_sessions` (`venueid`) | `s.venueid = v.id` GROUP BY `v.id` | 期間內各考場舉辦場次數 | `s.starttime` | 無 | `SUPPORTED` |
| 各考場報名及應考人數／人次 | `local_tm_cert_sessions` JOIN `local_tm_cert_enrols` + `rollcall` + `assess` | `e.sessionid = s.id` GROUP BY `s.venueid` | 各考場報名人數／人次、實際應考人數／人次 | `s.starttime` | `instructor_stats` 邏輯 | `DERIVABLE` |
| 各考場最後舉辦日期 | `local_tm_cert_sessions` (`venueid, starttime`) | `MAX(s.starttime)` WHERE `s.starttime <= :now` | 最近一場已舉辦場次之 `starttime`（無則「—」） | 全歷史 | 無 | `DERIVABLE` |
| 各考場即將舉辦場次 | `local_tm_cert_sessions` (`venueid, status, starttime`) | `s.venueid = v.id` | `COUNT(s.id)` WHERE `s.status = 1 AND s.starttime > :now` | 即時（未來） | 無 | `DERIVABLE` |

---

## 5. 場次頁籤（規格 #6：A－基礎）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 累計場次數 | `local_tm_cert_sessions` | 直接計數 | `COUNT(id)`（不受期間篩選影響） | 累計 | `session_manager::get_sessions()` | `SUPPORTED` |
| 期間新增場次數 | `local_tm_cert_sessions` (`starttime`) | 篩選 `[from, to]` | 期間內舉辦之場次數（依業務日期 `starttime`） | `s.starttime` | 無 | `SUPPORTED` |
| 各檢定級別場次數 | `local_tm_cert_sessions` (`certlevel`) | GROUP BY `certlevel` | `basic`、`intermediate`、`advanced` 場次數 | `s.starttime` | `session_manager::level_options()` | `DERIVABLE` |
| 各狀態場次數 | `local_tm_cert_sessions` (`status, starttime, endtime`) | 依時間推導即時狀態 | 已結束 / 進行中 / 即將舉辦（因 DB 僅存 `0/1` 且延遲結案，見 OD-06） | `s.starttime`, `s.endtime`, `$now` | `session_manager::is_ended()` | `NEEDS_DECISION` (OD-06) |

---

## 6. 檢定成果頁籤（規格 #7：A－基礎）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 報名人次 | `local_tm_cert_enrols`, `local_tm_cert_sessions` | `e.sessionid = s.id` | `COUNT(e.id)` WHERE `e.status = 1`（已核准報名） | `s.starttime` | `instructor_stats::load_approved_enrols()` | `SUPPORTED` |
| 應考人次 | `local_tm_cert_enrols`, `local_tm_cert_rollcall`, `local_tm_cert_assess_*` | 同 `instructor_stats` | 排除 `rollcall = 'absent'`；`present`/`late` 或已有總評結果即計入 | `s.starttime` | `instructor_stats::add_attempt()` | `SUPPORTED` |
| 通過人次 | 同上 | `overall === true` | 所有必考評量項目通過之應考人次 | `s.starttime` | `instructor_stats::overall_for()` | `SUPPORTED` |
| 未通過人次 | 同上 | `overall === false` | 無待定項目且至少一項未通過之應考人次 | `s.starttime` | `instructor_stats::overall_for()` | `SUPPORTED` |
| 整體通過率 | 同上 | `passed / denominator` | 僅計已結束場次且有明確結果者（待定不入分母）；註：Moodle 筆試分數為 `(quiz, userid)` 層級非場次層級（OD-07） | `s.starttime` | `instructor_stats::rate_value()` | `NEEDS_DECISION` (OD-07) |

---

## 7. 證書頁籤（規格 #7：A－基礎，排除待核發指標）

| 指標 | 實際資料表／欄位 | 關聯方式 | 計算定義 | 時間依據 | 既有函式 | 支援狀態 |
|---|---|---|---|---|---|---|
| 已核發證書數量 | `{customcert_issues}` JOIN `{customcert}` JOIN `{course}` JOIN `{course_modules}` JOIN `{modules}` | 僅限 `mapping_course_{level}` 對應課程之 `customcert` 模組 | `COUNT(ci.id)`（`m.name = 'customcert' AND cm.deletioninprogress = 0`），**嚴格排除 `STATUS_RECEIVABLE`（待核發）** | `ci.timecreated`（實際核發日期） | `certificate_helper::get_certificates_for_courses()` SQL | `SUPPORTED` |
