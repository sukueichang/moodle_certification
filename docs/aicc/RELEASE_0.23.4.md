# 0.23.4-AICC 正式發布紀錄

本版本僅適用於 AICC 檢定站，不適用於原始 Moodle 檢定站。

## Owner 實機驗收（2026-12-10）

第四輪：變更密碼與語言 7/7、學員名單 5/5、身分證補登 13/13、既有功能抽查 5/5。**合計 30/30 PASS，0 FAIL。**  
Owner 確認功能通過，不再修改功能程式。

先前同系列：0.23.2 第二輪（Warning、課程導向、手機 Sidebar、忘記密碼申請頁）通過；0.23.3 第三輪缺陷已納入 0.23.4 並於第四輪覆驗。

## 版本

| 項目 | 值 |
|------|-----|
| 外掛 | `0.23.4-AICC` |
| Moodle version id | `2026121007` |
| 已驗收 Commit | `3cfb97ed148a7d2846767b8ec2068694d82e6923` |
| Feature branch | `feature/aicc-material-center-layout-language` |
| 合併目標 | `aicc/main` |
| Release Tag | `aicc-v0.23.4` |
| ZIP | `dist/aicc/local_tm_certification_AICC_v0.23.4_20261210.zip` |
| ZIP 大小 | 3,695,947 bytes |
| SHA-256 | `9ed09b4fa5bd468c71b063a787e00774fa3c2e2bdab0aa102f6c8188a12afa82` |
| ZIP 對 3cfb97e 外掛檔 | 138/138 一致，0 extra |

## 規格對應（原始 #1–#17 及後續核准修正）

| 編號 | 狀態 | 紀錄 |
|------|------|------|
| #1 #5 #15 分級教材單一清單 | 實作＋Owner 抽查 | `SPEC.md`、0.23.4 既有功能抽查 |
| #2 #2-1 核准報名才給檔 | 實作＋靜態 SEC-POLICY | `DECISIONS.md` §1、`0232` |
| #3 #16 講師身分可讀全部等級 | 實作 | `DECISIONS.md` §3 |
| #4 #13 講師庫 mapping、不可重疊 | 實作 | 管理員驗收項；`SPEC.md` |
| #6 #8 #9 課程首頁導向與滿版 | Owner 0.23.2／0.23.4 抽查 PASS | BUG-002 |
| #7 Quiz／Attendance 不導向；倒數 N/A | Owner 標 N/A | 未設時間限制 |
| #10 #11 登入預設繁中與記憶 | Owner 第四輪語言項 PASS | BUG-007／個人設定語言 |
| #12 本機規則測試 | 靜態 PASS | `policy_test.json`、`0232`–`0234` |
| #14 講師庫章節（0.23.3 修訂） | Owner 第三／四輪抽查 | ENH-001／BUG-006 |
| #17 不改 Theme／Core | 維持 | 外掛 CSS |
| 使用者選單／個人設定 | Owner 0.23.3＋0.23.4 PASS | BUG-003／BUG-007 |
| 忘記密碼申請頁 | Owner 0.23.2 PASS | ENH-002；SMTP 延後 |
| BUG-001～BUG-007 | 均已修正並有相應驗收 | `BUGFIX_LOG.md` |
| UI-001 Header 語言切換 | Owner 0.23.4 PASS | |
| ENH-004 所屬單位 | Owner 0.23.4 名單 5/5 | |
| ENH-005 身分證 Modal | Owner 0.23.4 13/13 | |
| INV-001 批次補登調查 | 僅調查，不納入本 Release | `OWNER_ACCEPTANCE.md` |

## 已知限制／延後（不擴大本階段）

- Quiz 倒數計時：N/A（測站未設定時間限制）。
- 忘記密碼實際寄信與 token 重設頁：待 SMTP。
- 身分證批次補登／覆蓋更新：INV-001 僅調查。
- 使用者自行修改聯絡資訊：非本階段範圍。

## 安全證據

| 項目 | 證據 | 結果 |
|------|------|------|
| 未授權 resource／folder／pluginfile | Owner 0.23.4 既有功能抽查；靜態 `0232` | Owner 抽查 PASS |
| mapped `/course/view.php` 導回 AICC | Owner 0.23.2＋0.23.4 抽查 | PASS |
| GET 不寫／不取消 enrolment | 靜態 `SEC-NO-GET-ENROL`（0232／0233） | 靜態 PASS |
| 無名冊 self／manual 不授權 | 靜態 `SEC-POLICY-SELF` | 靜態 PASS；**實機 NOT TESTED** |
| 撤銷講師角色 | 靜態 `SEC-REVOKED-INSTR` | 靜態 PASS；**實機 NOT TESTED** |
| 教材操作前後 `user_enrolments` 不變 | 程式不寫 GET enrol；清單 SQL 見 `OWNER_ACCEPTANCE.md` | **實機 SQL NOT TESTED** |

未把 NOT TESTED 改成 PASS。正式站若需補跑，見同檔「正式站部署」唯讀步驟。

## Site A 隔離

- Site A：`feature/site-a-migration-export` @ `149a453`，Tag `site-a-v0.12.12`，版本 `0.12.12`。
- 本 Release 只合併 `aicc/main`。未合併 `master`／Site A 分支。未改 Moodle Core／Theme 原始碼。

## 正式站部署（Agent 不操作 VM）

驗收站若已是 **0.23.4-AICC／2026121007** 且 ZIP SHA 相同：不必重裝。  
否則由 Owner 上傳上述 ZIP → 網站管理 → 通知升級 → 清快取。失敗時換回 `0.23.3-AICC` 或 `0.22.2-AICC` ZIP 再升級回去。本版無資料表變更。

選用唯讀補測（勿把結果回寫成歷史 PASS，除非 Owner 新跑）：

1. 僅 Moodle 選課、無名冊 `status=1`：該等級教材鎖、原生檔拒絕。
2. 撤銷講師角色：講師庫關閉；若仍有學員核准報名，該等級教材仍可開。
3. 教材操作前後對同一 userid：

```sql
SELECT ue.id, ue.userid, e.enrol, e.courseid, ue.status, ue.timemodified
  FROM mdl_user_enrolments ue
  JOIN mdl_enrol e ON e.id = ue.enrolid
 WHERE ue.userid = :userid
 ORDER BY e.courseid, e.enrol, ue.id;
```

## 分支清理

Feature branch 與 Site A worktree **暫不刪除**。條件：PR 已合併、Tag 已推送、**且** Owner 確認正式站部署成功後，再清本系列 Feature Branch。Site A worktree 永不當本系列閒置目錄刪除。
