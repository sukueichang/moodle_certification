# 剩餘阻擋／Owner 操作項

> 已定案業務（D1～D14）**不再**請 Owner 重選。僅列操作或技術／合規阻擋。

| ID | 項目 | 狀態／需要 |
|----|------|------------|
| O1～O4 | Stage-1 盤點／mig_map 成因 | **完成／已接受** |
| O5 | Stage-2 Round-1 | **完成** → `STAGE2_RECONCILE_ROUND1.md` |
| O6 | Stage-2 Round-2 | **完成** → `STAGE2_RECONCILE_ROUND2.md`（角色不對稱 3 人；無身分衝突） |
| C1 | Username 寫入後還原 ≠ 規格「禁止變更」 | **合規殘留**。AICC CSV 只更名已同一請求還原；其餘 raw 寫入 ≤1 分鐘對帳。不改 Core 無法寫入前禁止。Owner 須接受此替代或另案 Core。 |
| C2 | AICC 掛站時母站改密控制 | **Round-2 已產品化＋執行期 PASS**（R1～R4）。見 `PASSWORD_USERNAME_CONTROL.md` §7、`P6_ROUND2_TEST_RESULTS.md` 項目 5。 |
| T1 | AICC CSV 改密是否繞過 auth | **已緩解**：`is_internal()=false`＋auth 變更偵測＋integrity scan；CSV 密碼欄寫 `not cached`。見 Round-2 項目 7。 |
| T2 | auth 外掛執行期 | **Round-2 已測**（安裝／相依／WS token／登入）。既有 token 在橋接 OFF 後仍有效。D19 自動撤銷暫停；本機查證檢定功能不依賴 Moodle WS，建議 Owner 確認後關閉 AICC WS 總開關。 |
| T3 | LDAP／SAML2 講師帳密驗收範圍 | **D16 已核准並收斂** → `LDAP_SAML2_SCOPE.md`。TM 系統講師 75＝manual 50／email 19／ldap 6／**saml2 0**。manual＋email＝完整橋接；**ldap（6）＝登入＋SSO＋欄位鎖定個資**；橋接不提供 LDAP 改密／重設（提示聯繫公司 MIS）；**saml2＝N/A**。LDAP 登入／SSO／欄位鎖定仍須 P7 真實帳號驗證；170／297（ldap）屬角色不對稱，決策前不納入 |
| L2 | lastcronstart 空白 | 不逕判 Cron 異常 |
| L3 | setup.php chdir | 先 `cd /tmp`；不改正式權限 |

**D15～D19 已核准（2026-12-16）：** T3 範圍＝D16 已核准（LDAP 實機＝待實機驗證）；C1＝D18 有條件接受；橋接 OFF 撤 token＝D19；3 人＝D17（上線前 Owner 決定）。見 `FINAL_APPROVED_SPEC.md`、`GO_LIVE_CHECKLIST.md`。  
**P8（2026-12-16）：** Owner 已決定 170／237／297 排除，並核准結案及維持橋接現有啟用狀態。LDAP 實機驗證與其他未測項保留原始紀錄，標記為 Owner 風險接受，不再阻擋本次收版，也不改寫為測試 PASS。D19：維持目前正式站 Web Service 設定，不恢復 Token 撤銷開發。細節見 `P8_CLOSURE.md`。
