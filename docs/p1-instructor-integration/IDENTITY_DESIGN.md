# 身分關聯、首次建帳與狀態（P1-6）

---

## 1. 關聯

- 正式表 idlink：`parent_userid` ↔ `aicc_userid`，status：`active|revoked|deleted_parent|conflict|pending_admin`。  
- 種子：核驗 `mig_map`（重複 source／target、target 已刪、講師未覆蓋）後匯入；**不**無條件信任。  
- 永久鍵僅 User ID 對；Username／Email 僅輔助。  

**正式站事實（2026-12-15）：** AICC 配置講師 78 人僅 **7** 人有 user mig_map（≈8.97%）；全表 user_map 24 列；母站無 mig_map 表。原因見 `MIG_MAP_COVERAGE_ANALYSIS.md`（遷移包日期窗＋全站補移轉未授權）。  
**禁止**把無 map 的其餘講師一律當「新講師首次建帳」。無 map 者須經 Stage-2 Username／Email 對帳＋人工確認後才可建 idlink。  
配置角色人數 TM 75／AICC 78 **≠** 業務講師名單相同。  

---

## 2. 首次登入（帳密或 SSO）

1. TM 驗證身分＋講師角色。  
2. 查 idlink → 有則確認 auth=`auth_tm_instructor`、權限。  
3. 無 idlink：查 mig_map → 可靠則連結。  
4. 仍無：Username／Email 衝突（D13）→ `conflict`，**不**建帳、**不**併學生。  
5. 無衝突：`user_create_user`（非考生編號邏輯）＋授 `roles_instruct`＋`sync_instructor_access`＋auth 轉換＋password not cached。  

---

## 3. 撤權／恢復／到期（D8）

| 事件 | AICC |
|------|------|
| TM 撤講師角色 | 移除講師角色／能力；**保留** examinee 等；不因撤講師一律 `require_logout` |
| 恢復講師 | 加回講師權；尊 instlvl／instrcert |
| 資格自然到期 | 既有教材規則；≠ 撤權 |
| 停用 | 阻斷整合登入＋結束整合相關 session |
| 刪除 TM 帳 | idlink=`deleted_parent`；拒登入；保留歷史 |
| 同 username 新建 | 新 parent id；不繼承 |

授權快取：短 TTL；母站異常時已登入可用至下次強制 revalidate；**不得**永久沿用過期授權（P1 定：講師寫入／敏感操作須 revalidate entitlement）。  

---

## 4. 衝突人工

Admin 查同步日誌／conflict 清單（最小 UI，非大 Dashboard）後手動連結或拒絕。  
