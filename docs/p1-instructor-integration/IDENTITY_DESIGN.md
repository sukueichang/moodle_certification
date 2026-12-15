# 身分關聯、首次建帳與狀態（P1-6）

---

## 1. 關聯

- 正式表 idlink：`parent_userid` ↔ `aicc_userid`，status：`active|revoked|deleted_parent|conflict|pending_admin`。  
- 種子：核驗 `mig_map`（重複 source／target、target 已刪、講師未覆蓋）後匯入；**不**無條件信任。  
- 永久鍵僅 User ID 對；Username／Email 僅輔助。  

**正式站事實（2026-12-15 Stage-2）：**  
- 系統講師 TM 75／AICC 78；HMAC 顯示 **78 人皆可對到母站同帳**（75 雙方皆系統講師；AICC 170／237／297 在母站存在但**非**系統講師）。  
- mig 講師對照 7／7 身分可核；全表 user_map 24；覆蓋率低原因見 `MIG_MAP_COVERAGE_ANALYSIS.md`（不再追查）。  
- **禁止**把無 map 者當新講師建帳；種子優先可靠 mig＋已核對指紋。  
- 授權仍以**母站系統講師角色**為準：角色不對稱三人需授權或排除，不可僅因 AICC 有角色就開整合權。  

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
