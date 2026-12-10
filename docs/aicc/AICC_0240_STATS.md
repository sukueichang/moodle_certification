# AICC 0.24.0 講師統計口徑

方法：`local_tm_certification\instructor_stats::summary(int $userid): array`

只讀。不寫回統計、不加表、不加欄。沒有「取消場次」狀態；`STATUS_ENDED = 0` 是已完成，不是取消。`STATUS_OPEN = 1` 整場排除，含 `endtime` 已過但狀態仍是進行中的場次（本方法不呼叫 `sync_auto_end`）。

月份用場次 `starttime` 的年、月（Moodle 啟動後的網站時區）。不同年的同一個月份分開。`rate` 是 `passed / denominator` 的原始比值；分母 0 時為 `null`（畫面顯示「—」）。四捨五入由呼叫端負責。

| 指標 | 資料表 | 狀態值 | 日期欄位 | 不計入 |
|---|---|---|---|---|
| 累積完成場次 `sessions` | `local_tm_cert_sessions` | `status = 0`（`STATUS_ENDED`）；`instructorid` 為該講師 | `starttime`（只用於月份，場次本身不依日期剔除） | 進行中 `status = 1`；`instructorid = 0`；其他講師 |
| 累積檢定人次 `attempts` | `local_tm_cert_enrols`（上述場次）加上 `local_tm_cert_rollcall` | `status = 1`（`ENROL_APPROVED`），且同一名冊有一筆點名 `present` 或 `late` | 所屬場次的 `starttime` | 待審 `0`、已移除 `2`、點名 `absent`、沒有點名列、只有名冊。同一名冊只計一次，不計 `quiz_attempts` 列數。重考是另一筆核准名冊 |
| 累積通過人次 `passed` | 已計入人次的名冊 | `evaluate_overall` 的 `overall === true`。不看證書是否核發 | 所屬場次的 `starttime` | `overall === false`、`overall === null`、未計入人次者 |
| 通過率分母 `denominator` | 已計入人次的名冊 | `overall` 已是 `true` 或 `false` | 所屬場次的 `starttime` | 未評完（`null`）、未計入人次者。分母為 0 時比率是 `null`，畫面顯示「—」 |
| 檢定通過率 `rate` | 同上 | `passed / denominator` | 所屬場次的 `starttime` | 分母 0 → `null` |
| 每月趨勢 `monthly` | 同上 | 與上面相同 | 場次 `starttime` 的年＋月（1–12） | 不把不同年合併；不提供年度篩選 |
| 各等級 `levels` | `local_tm_cert_sessions.certlevel` | 與上面相同 | 無（不依日期切等級） | 不新增等級。鍵是既有 `certlevel` |

分項規則與 `evaluate_overall()` 相同：啟用中的分項全部須通過；任一項尚未評完則 `overall = null`（即使另一項已失敗）。Quiz attempt 只用來判斷筆試分項，不計入人次。

| 分項 | 批次來源 | 通過 | 尚未評完 | 未通過 |
|---|---|---|---|---|
| `quiz` | `grade_items`（`itemtype=mod`、`itemmodule=quiz`、`itemnumber=0`）的 `grade_grades.finalgrade`；該欄為空時用已完成 `quiz_attempts`（`state=finished`，最高 `sumgrades`，同分取較大 `id`），換算 `sumgrades / quiz.sumgrades * quiz.grade` | 分數 ≥ 分項 `passscore` | `quizcmid` 空或課程模組不存在 | 有對應測驗但沒有成績也沒有可用的已完成作答 |
| `manual` | `local_tm_cert_assess_res.passed`（不重算門檻） | `passed = 1` 且已有分數 | 沒有分數。`code = practical` 時改看名冊 `practicalscore`／`practicalpass` | `passed = 0` |
| `attendance` | `attendance_log`／`attendance_statuses`，〔參〕規則同 `attendance_helper::present_status_ids()` | 指定場次槽僅一筆點名且為〔參〕，或活動內任一〔參〕 | 課程模組無效、沒有〔參〕狀態、或完全沒有點名 | 有點名但沒有〔參〕 |

等級完全沒有 `local_tm_cert_assess_comp` 列時，用與 `seed_level_from_legacy_config()` 相同的設定在記憶體組分項，不寫入資料庫。已有列（含全部停用）則不補種。

`instructorid` 有值的遷移場次照樣計入。

## 限制

- **沒有取消場次。** 不把已結束當成取消，也不另建狀態。
- **人次只認已確認出席。** `local_tm_cert_rollcall` 對同一場次與名冊只有一列，`mark()` 會覆寫狀態。狀態值是既有的 `present`、`late`、`absent`；來源是 `self` 或 `staff`。`present` 與 `late` 計入人次（遲到仍是到場）。`absent`、沒有點名列、待審與已移除名冊都不計。未評完的出席者計入人次，不計入通過人次與通過率分母。不把成績反推成出席，也不補點名列。點名表不存在時，沒有人被當成已出席。

## 本機 QA 重算（moodle0240，合成資料，不是正式站統計）

講師 3。修正前公式把缺考列進人次；修正後 `instructor_stats::summary()` 與獨立的 `evaluate_overall()` 計數一致。

| | 場次 | 人次 | 通過 | 分母 | 通過率 | 2026-01 人次 |
|---|---|---|---|---|---|---|
| 修正前 | 3 | 6 | 3 | 4 | 0.75 | 4 |
| 修正後 | 3 | 5 | 3 | 4 | 0.75 | 3 |

2026-01 少掉的 1 人是點名 `absent`。同月另有 1 人已核准、尚未評完，仍算人次、不算分母。講師 4 仍是 1 場、1 人次、通過率 1。`instructorid = 0` 為 0。
- **`gradebook_needsupdate`：** 不呼叫 `grade_get_grades()`，因此不會重新計分。筆試用已儲存的 `finalgrade`。若成績項目 `needsupdate` 且該欄是過期的非空值，統計可能與當場呼叫 `evaluate_overall()`（它會先重算）不同。`finalgrade` 為空時仍走同一套已完成作答公式。
- **`quiz_attempt_table_missing`：** `quiz` 或 `quiz_attempts` 表不存在、而且成績冊也沒有分數時，該筆試分項視為尚未評完，不把「沒有成績」編成未通過。一般 Moodle 有這兩張表，已完成作答的換算會照常進行。
- **`attendance_tables_missing`：** `attendance`、`attendance_sessions`、`attendance_log`、`attendance_statuses` 缺任一張時，出席分項視為尚未評完，不編成通過或未通過。
