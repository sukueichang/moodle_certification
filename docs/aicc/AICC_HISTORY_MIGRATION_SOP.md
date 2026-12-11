# AICC 歷史資料補移轉 SOP

狀態：Owner 已原則接受 SOP。正式匯入仍未授權，暫不執行。本文件不授權執行匯入，也不修改 Site A 或 AICC 正式資料。

2026-12-11 結案註記：郭軒宏（User 1585）已由 Owner 比對新舊站。兩筆檢定場次與三筆未軟刪開課申請一致，不需要為這個案例重新匯入。全站完整性尚未全面比對，因此不把這一案擴成全站補移轉。

0.24.4 結案與這次補移轉分開。Dashboard 統計公式與講師資料隔離不因補移轉而改動。

## 已確認的現況

套件 `mig_20261210_012407_d98642df` 的匯出範圍是 **2026-11-30 至 2026-12-10**。AICC 用同一包匯入兩次，`failed=0`。場次對照只有 4 筆（#18、#24、#25、#26）。另外 14 筆場次是 AICC 站上原有資料，建立日在 2026-08 至 2026-11，不在這包裡。

User 1585（`leaderbert@ksvs.kh.edu.tw`，firstname 郭軒宏，lastname 高雄高工）在 AICC 只有未結束的 #25、#26，沒有名冊與成績。更早的授課紀錄沒有進這包套件。

## 執行前必須遵守

- 不同帳號可能為同一位講師建立另一個使用者。來源帳號以小寫 username 對應，對不到才用未刪除帳號的 email。username 與 email 指到兩個不同的 AICC 帳號時，該帳號整組失敗。不得用姓名合併，也不得手動把場次改掛到另一個 User ID。
- 場次自然鍵是等級、考場代碼、講師 username、開始時間、結束時間。鍵相同才更新同一筆。鍵不同會新增一筆，AICC 已有的場次可能再出現一份。
- 按下確認匯入之前，必須先審查預覽。`failed` 必須是 0。`users.updated`、`sessions.added`、`grade_grades.updated`、`customcert_issues.updated` 不是 0 時，先看過內容再決定是否繼續。
- 帳號更新只改姓名、email、學校、部門、電話與停用狀態，不改密碼與登入方式。
- 場次更新不改 `instructorid`。
- AICC 該列的修改時間比來源新，或這包的匯出時間比已匯入對照更舊，則略過且不覆寫。內容相同也略過。
- 來源成績較新時，`grade_grades.finalgrade` 與證書紀錄會被寫入。

## 1. 量測 Site A 的日期範圍

在 Site A 做唯讀查詢。不要沿用匯出畫面「本月 1 日到今天」的預設值。

```sql
SELECT COUNT(*) AS sessions,
       DATE(FROM_UNIXTIME(MIN(starttime))) AS min_start,
       DATE(FROM_UNIXTIME(MIN(timecreated))) AS min_created,
       DATE(FROM_UNIXTIME(MAX(starttime))) AS max_start
  FROM mdl_local_tm_cert_sessions;
```

匯出起日取 `min_start` 與 `min_created` 較早的那一天，迄日為匯出當天。場次的開始、結束、建立、修改時間，或名冊、點名、成績、申請單在範圍內有異動，才會收進套件。

## 2. 容量與分批

單包上限：

- ZIP 256 MB
- 項目 20,000 個
- 單一解壓檔 128 MB
- 解壓總量 512 MB
- 解壓總量超過壓縮檔 100 倍且大於 50 MB 時拒絕

AICC `dataroot` 剩餘空間必須至少 500 MB，或 ZIP 大小的 3 倍，取較大者。空間不足時匯入會在寫入業務表之前中止。

先試一次全範圍匯出。碰到上限時，依西元年拆成不重疊的區間，由舊到新各做一包。不要用會重疊的預設月份把同一段歷史匯多次。

## 3. 預覽審查

上傳後只看預覽，不按確認就不會寫入。確認當下會再核對 ZIP、鎖定與資料指紋。指紋已變就必須重新預覽。

留下這些數字再決定是否繼續：

- users、sessions、enrols、rollcall、assess_res、grade_grades、customcert_issues
- 各項的 added、updated、skipped、stale_skipped、failed

`sessions.added` 若接近 Site A 的歷史場次數，而 AICC 已有同期間場次，先停下來核對自然鍵，避免雙份場次。預覽出現使用者衝突時，停下來核對帳號，不要改歸屬。

## 4. 匯入後核對

用 `tools/aicc_0243_followup.php` 再跑一次（apache 身分、Moodle 根目錄）。核對場次總數、`mapped_sessions`，以及抽樣講師的名冊與成績筆數。

1585 只有在 Site A 場次的自然鍵對到 `leaderbert@ksvs.kh.edu.tw` 時，才會在「我的開課」看到舊場次。對不到就維持現狀。

這包核對完成之前，不要開始下一包。

## 5. 備份與回復

正式寫入前，受影響的既有列會加密存到 `dataroot/tm_cert_migration/backups`。備份寫失敗則整批中止。每一筆新增或更新記在 `local_tm_cert_mig_trk`。

回復使用匯入畫面既有的還原。還原前會檢查是否有較晚的批次已經改過同一列。有的話，該批不能直接還原。
