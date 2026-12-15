# 0.26.8 — 整場刪除交易／副作用盤點

## 盤點結論

| 操作 | 可否納入 Moodle delegated DB txn 並可靠回滾 |
|---|---|
| `local_tm_cert_enrols` 標 cancelled | 可 |
| 刪 `local_tm_cert_rollcall` | 可 |
| `delete_session`（apps unlink、硬刪 enrols、刪 session） | 可（純外掛表） |
| `sessdellog` insert | 可（與刪場同 txn） |
| `delete_user()` | **不可**（事件、檔案、多表、外掛 hook） |
| 考生編號釋放 / niduniq | 部分可回滾，但常與刪帳綁定；視為不可逆業務副作用 |
| 密碼還原（寫回 user.password） | 理論可回滾，但與刪帳／通知交錯；視為不可逆 |
| Moodle manual unenrol | **不可**（enrol plugin + 事件） |

**因此不得**僅包一層 `$DB->start_delegated_transaction()` 就宣稱整場刪除可回滾。

## 0.26.8 設計（方案 B）

1. **共用刪除資格**：Admin／講師皆強制 `get_block_codes()`（有任一檢定相關紀錄即拒絕）。
2. **Phase A（單一 DB 交易，可回滾）**  
   對指紋內有效報名：`cancel_enrolment(..., false)` + 刪 rollcall → 再檢查無剩餘有效報名／無 block → `write_log` + `delete_session` → commit。  
   **此階段絕不呼叫** `delete_user`／釋放編號／還原密碼／課程退選。
3. **Phase B（commit 之後）**  
   對每位學員呼叫 `assess_user_lifecycle_live` **即時重驗** A～D（不信任 Phase A 前凍結的 will_*），再套用刪帳／釋放編號／還原密碼／退選。  
   Phase A 日誌僅記 `outcome=pending`；完整 `success` 只在 Phase B 全成後寫入。部分失敗記 `partial`。

## 失敗語意

| 時機 | 場次 | 學員不可逆副作用 |
|---|---|---|
| Phase A 失敗／rollback | 仍在 | **無** |
| Phase A 成功、Phase B 全成 | 已刪 | 已套用 |
| Phase A 成功、Phase B 部分失敗 | 已刪 | 可能部分套用；日誌 `partial` |

## 測試鉤子

`session_delete_service::$testhooks` 僅供 CLI／測試注入（`after_db_cancel`、`before_delete_session`、`after_lifecycle_item`）。正式 UI 路徑不設定。
