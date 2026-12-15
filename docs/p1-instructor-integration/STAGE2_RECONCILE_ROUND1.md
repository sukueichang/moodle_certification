# Stage-2 Round-1 對帳結果（正式站・統計摘要）

| 項目 | 內容 |
|------|------|
| 執行日 | 2026-12-15 |
| 口徑 | 系統層 `roles_instruct=24,2` |
| 原始輸出 | **不上 Git**（含 HMAC）；本檔僅統計 |

---

## 1. 口徑與 Auth

| | TM | AICC |
|--|----|------|
| instructor_count | **75** | **78** |
| auth | ldap **6**／manual **50**／email **19** | ldap **8**／manual **51**／email **19** |
| 本地 username／email 衝突（講師） | 0／0 | 0／0 |
| saml2 講師 | **0** | **0** |

---

## 2. 跨站講師配對（HMAC）

| 指標 | 結果 |
|------|------|
| Username（`hu`）一致 | **75** |
| 其中 Email（`he`）差異 | **0** |
| 其中姓名（`hn`）差異 | **0** |
| 其中 auth 差異 | **0** |
| 僅 Email 配對（無 username） | **0** |
| 結構性一對多 fingerprint | **0** |
| 僅母站講師 | **0** |
| 僅 AICC 講師 | **3**（AICC uid **170** ldap、**237** manual、**297** ldap） |

解讀：75 名母站系統講師均可在 AICC 以相同 username／email／姓名指紋對上；AICC 多出的 3 名不在母站「系統講師」集合。

---

## 3. mig_map（講師）

| 指標 | 結果 |
|------|------|
| user_map_rows | 24 |
| instructors_with_map | 7 |
| dup source／target／missing target | 0／0／0 |
| 講師 map 且 source 落在母站系統講師 | **6**（929、1585、1754、5065、5579、5585） |
| 上述 6 筆 hu／he／hn 與母站同 uid 指紋 | **全部一致**（且 AICC `uid`＝`mig_src`） |
| 講師 map 但 source **不在**母站系統講師 | **1**（AICC **170**，`mig_src=170`）→ **Round-2** |
| map 列 target 非講師 | 17（考生／其他；本輪不併入講師 idlink） |

---

## 4. 風險與設計含義

1. **LDAP 講師**（TM 6／AICC 8）：帳密未必在 Moodle DB；整合須依 `user.auth` 委派；Ticket SSO 仍可用。  
2. **AICC-only 3 人**：不得默認「未遷移」；可能母站無系統講師角色、或僅 AICC 授任 → Round-2 查母站是否存在同指紋帳號（含非講師）。  
3. **mig 170**：需在母站查 uid=170 是否存在及指紋是否與 AICC 一致。  
4. **跨站講師↔非講師**：本輪本地衝突為 0；跨站非講師命中待 Round-2（針對 AICC-only 指紋與 mig source 清單）。  

---

## 5. Round-2

已完成：見 `STAGE2_RECONCILE_ROUND2.md`（170／237／297＝母站同帳但非系統講師；mig 講師 7／7 身分核可）。  
