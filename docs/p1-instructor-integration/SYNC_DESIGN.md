# 個資同步與異常復原設計（D1／D9～D14）

---

## 1. 同步範圍與權威

| 欄位 | 即時雙向 | S3 待同步（AICC 不可達時 TM 仍可寫） | 備註 |
|------|----------|--------------------------------------|------|
| firstname, lastname, email | 是 | **僅 TM→AICC 方向**可進佇列 | Email 需驗證通過才 committed |
| password | 否（嚴格） | **禁止**佇列 | 見密碼規格 |
| username | 否 | **禁止** | 禁止變更＋還原 |

最後一次**成功 committed** 的有效變更為準（含補同步）。不用整筆 `timemodified`。

---

## 2. 狀態機（每欄或每 op）

`accepted` → `pending_peer` → `committed`｜`rolled_back`｜`uncertain`｜`dead_letter`

- 每筆：`opid`, `field`, `value_hash`（非明文敏感策略：email 可存值因屬同步資料；**禁止**存密碼）, `source_site`, `actor`, `expected_version`, `attempts`, `next_retry`  
- 佇列表獨立於 Logstore（D 規格）。  

---

## 3. 正常路徑

1. Health＋雙邊開關。  
2. 取得欄位版本／租約。  
3. 寫對端；成功則兩邊 committed＋事件（opid）。  
4. AICC 寫入前：若該欄有 TM→AICC **未完成** pending → **拒絕**（D10）。  

---

## 4. AICC 不可達（D1）

1. TM 原生／CSV／自製寫入姓名 Email **允許成功**。  
2. 同請求內寫 pending（失敗則標 uncertain／告警——「資料已寫入但佇列未立」監控）。  
3. Cron **每 5 分鐘**（`task_scheduled`，lock 防重疊）只掃 pending。  
4. 退避：暫時性錯誤指數退避；衝突／Email 唯一性失敗 → dead_letter＋日誌，不盲蓋（D11）。  
5. 同欄多次修改：佇列合併為最新值（last-write-wins）（D10）。  
6. 過期 worker 不得覆蓋較新 `expected_version`。  

---

## 5. 母站不可達

- AICC **禁止**改共用個資與密碼。  
- 已登入講師可用既有功能；新登入／SSO 暫停。  

---

## 6. 迴圈與遺漏

- 同步寫入帶 `X-TM-Bridge-Op`／內部旗標，observer 忽略自生寫入。  
- 低成本遺漏偵測：定期抽樣比對 idlink 使用者三欄 hash（非全表掃描高峰）；不一致→補 pending 或 dead_letter。  

---

## 7. 初次整合個資（D12）

有欄位級證據→用最後有效；否則 **TM 現值**。Email 守唯一性／驗證。  
