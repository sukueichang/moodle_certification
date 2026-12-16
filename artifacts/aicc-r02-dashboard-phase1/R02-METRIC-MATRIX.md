# R02 統計指標矩陣

| 指標 | 範圍 | 去重 | 時間依據 | 篩選 | 支援 |
|---|---|---|---|---|---|
| 累積檢定場次 | 已結束場次 | 場次 id | 不隨期間篩選 | 累積卡忽略期間 | SUPPORTED |
| 累積檢定人次 | 有效應考 | userid+certlevel | 首次有效應考日 | 累積卡＝全歷史 | SUPPORTED |
| 累積通過人次 | 曾經有效通過 | userid+certlevel | 首次通過日 | 累積卡＝全歷史 | SUPPORTED |
| 通過率 | 首次應考母體中曾經通過 | userid+certlevel | 首次應考是否落在期間 | 全部歷史＝全歷史通過率；其他＝期間通過率 | SUPPORTED |
| 每月應考人次 | 首次有效應考 | userid+certlevel | 首次應考年月 | 隨期間 | SUPPORTED |
| 各等級成果 | 同上，分 certlevel | userid+certlevel | 首次應考／首次通過 | 隨期間 | SUPPORTED |
| 全站場次列表有效報名人數 | 核准報名 | 報名列 | 場次 starttime | 隨期間 | SUPPORTED |
| Admin 學生人數 | userid | — | — | — | DEFERRED |
| Admin 講師／考場活躍 | 期間內至少一場已結束且有有效應考 | — | — | — | DEFERRED |
| 獨立證書統計 | 取消 | — | — | — | DEFERRED（既有證書功能保留） |

通過率註記：「依首次應考者之最終通過結果計算」。分母 0 顯示既有「—」。
