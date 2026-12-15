# P0-Architecture — 最小可行架構與兩站外掛分工

| 項目 | 內容 |
|------|------|
| 目標 | 講師帳密與指定個資雙向即時更新；AICC「講師登入」快速進入 |
| 原則 | 最小改動、重用既有機制、不合併兩站分支、不改 Core／Theme |
| 狀態 | **僅架構評估**；未授權實作 |

---

## 1. 可行性總判（摘要）

| 能力 | 結論 |
|------|------|
| 以 `local_tm_certification` 兩線各自延伸完成主體 | **初步可行，仍需測試** |
| 講師密碼以母站為唯一來源且禁止本機備援 | **初步可行**；建議加薄型 **auth plugin** 堵住所有登入入口 |
| 同瀏覽器驗證母站有效登入（快速登入） | **已驗證可行（設計層）**：導向母站發一次性 ticket，非讀跨網域 cookie |
| 姓／名／Email 雙向同步（自製頁） | **初步可行** |
| 母站原生頁／CSV 在遠端異常時「寫入前阻擋且零不實成功」 | **存在技術限制**（Moodle 3.10 無通用寫入前 Hook） |
| 簡單雙向 API 保證跨庫交易一致 | **不可行**；需狀態機／補償／對帳（見 §6） |

---

## 2. 建議外形：兩個外掛包，同一契約

| 交付物 | 安裝位置 | 說明 |
|--------|----------|------|
| `local_tm_certification`（母站線增量） | 母站 | 自 `site-a-v0.12.12` 分支開發 bridge 服務端＋設定；**不**合併 AICC UI |
| `local_tm_certification`（AICC 線增量） | AICC | 自 `aicc-v0.26.9` 開發登入分流、快速登入、自製頁同步、關聯表 |
| `auth_tm_instructor`（建議） | **兩站或至少 AICC** | 薄型 auth：`user_login`／`user_update_password` 走契約；堵住原生 `/login` 與其他入口對本機舊密的使用 |

> 是否強制新增 auth plugin：見 `P0-Owner-Decisions.md`。若 Owner 拒絕，可採「僅自製登入攔截 + 廢止本機可用 hash」之弱化方案，但殘留原生登入入口風險。

契約以 **HTTPS JSON + HMAC（或雙向 shared secret）+ timestamp + nonce + opid** 實作於兩站 local 外掛內的 `bridge` 模組；**不**使用 Moodle MNet 作為主路徑（過重且與最小改動不符）。

---

## 3. 元件分工

### 3.1 母站（Site A 線）

| 元件 | 職責 |
|------|------|
| Bridge API（服務端為主） | 健康檢查、驗證講師密碼、更新密碼、讀／寫姓名 Email、確認講師角色、帳號狀態、簽發／驗證 SSO ticket |
| 設定頁 | peer URL、shared secret、功能開關、測連線 |
| 關聯表（可唯讀快取對照） | `parent_userid` ↔ `aicc_userid`（母站可只存 parent 側與對照金鑰） |
| 寫入整合 | 密碼：優先經 auth／偏好設定路徑呼叫 bridge；個資：能包則包，不能包則見限制方案 |
| 角色／停用 | 母站講師角色變更來自**原生**角色 UI（AICC 外掛日常不寫講師 `role_assign`／`role_unassign`）。須觀察 `role_assigned`／`role_unassigned` 或登入／API 強檢；對 AICC 推送撤權／停用（允許 eventually，**登入時必須強檢**） |

### 3.2 AICC 線

| 元件 | 職責 |
|------|------|
| 登入分流 | 自製 `login.php`：辨識講師（關聯表或母站查詢）→ 母站驗密 → `complete_user_login`；學生／LDAP 走原路徑 |
| 講師快速登入 | 按鈕 → 導向母站 SSO start → ticket redeem → 首次登入可建帳 |
| 首次登入 provision | 驗母站身分與講師資格 → mig_map／關聯表查找 → 有則連結，無則 `user_create_user` + 授 `roles_instruct`；成功後呼叫 `sync_instructor_access`（遷移匯入未做，整合路徑須補）且**禁止**僅因 Email 撞上考生就吞併學生帳 |
| account／forgot | 改密與（解鎖後）姓名 Email 呼叫共用 sync 服務；學生忘記密碼維持本機 |
| 本機密碼 | 已連結講師：**無有效本機密碼**（不可驗證成功） |
| 彈窗 | 登入成功後 session 顯示一次說明 |
| 同步日誌查詢 | Admin 頁；事件寫 Logstore + 必要時精簡業務表 |

---

## 4. 身分關聯模型

```
local_tm_cert_idlink  （名稱示意，實作時 ≤28 字元）
- id
- parent_userid      （母站 user.id）
- aicc_userid        （AICC user.id）
- username_at_link   （建立時快照；不作唯一鍵）
- status             （active / revoked / deleted_parent / pending）
- link_source        （migration_map / first_login / manual_admin）
- parent_op_seq / field stamps（可選，供衝突）
- timecreated, timemodified
```

**種子：** 自 `local_tm_cert_mig_map` where `entitytype='user'` 匯入 `sourceid→targetid`，再人工處理衝突報告。

**禁止：** 以姓名／Email／Username 作為長期唯一鍵；Email／Username 僅用於初次建議配對。

---

## 5. 關鍵流程（最小）

### 5.1 一般講師登入（AICC）

1. 使用者提交帳密至自製登入。
2. 若功能開關關閉 → 現行本機驗證（行為不變）。
3. 若開啟：解析使用者是否為「應走母站驗證」的講師（關聯表或母站 lookup；**查無也不洩漏**）。
4. 呼叫母站 `verify_password`；成功才 `complete_user_login`。
5. 失敗：同一泛用錯誤；**絕不**再試本機 hash。
6. 若母站確認是講師但 AICC 尚無帳號 → provision 後登入。

### 5.2 講師快速登入

1. AICC「講師登入」→ redirect 母站 `sso_start`（帶 return URL、nonce）。
2. 母站：`isloggedin` 且非 guest，且具講師角色；否則顯示需先登入母站／無資格。
3. 母站簽發短效一次性 ticket（綁 parent_userid、nonce、expiry；存 DB 或 signed payload + jti 黑名單）。
4. Redirect AICC `sso_redeem` → 驗證 ticket → 連結／建帳 → `complete_user_login`。
5. **不用**歷史登入、IP、指紋代替步驟 2。

### 5.3 密碼變更（兩站 UI 共用服務）

1. 身分驗證通過（AICC：舊密改打母站 verify；母站：既有 auth）。
2. Health：兩站开关=on 且 peer health OK；否則拒絕並明確錯誤。
3. 產生 `opid`；母站更新密碼（唯一有效來源）。
4. AICC：確保本機 hash **不可用於登入**（或 auth plugin 忽略本機）；記錄 op 成功。
5. 若步驟 3 成功、4 失敗：密碼仍以母站為準，登入不依賴 4 → **可接受**；記 reconcile。
6. 若步驟 3 結果不明（逾時）：進入 `uncertain`；**兩站禁止再改密**直到對帳；UI 顯示「未確認，請稍後或聯絡管理員」，**禁止顯示成功**。

### 5.4 姓名／Email 雙向更新

1. 預檢 health + 取得欄位租約／版本（`opid` + `expected_version`）。
2. 先寫**發起站**暫存狀態 `pending`，再寫對端；對端成功後兩邊 `committed`。
3. 對端失敗：發起站**回滾**至舊值，回傳失敗（自製頁可做到）。
4. 逾時：標記 `uncertain`，阻擋該欄續改，排入對帳。
5. 衝突（兩邊同時改）：拒絕後寫入者或依 op 時間戳＋版本；**不**用整列 `user.timemodified`。

### 5.5 角色撤銷／停用／刪除

| 事件 | 即時性策略 |
|------|------------|
| 撤講師 | 母站發事件；AICC 移除講師角色／capability；**既有 session**：`after_require_login` 或 dashboard 入口強檢失敗即登出／拒絕 |
| 停用 | 同步 `suspended` 或登入／API 強檢母站狀態 |
| 刪除母站帳 | 關聯 `deleted_parent`；AICC 拒絕登入；保留業務歷史 |
| 同 username 新建 | 新 parent_userid → 新關聯；不繼承 |

---

## 6. 跨庫一致性（不可「只靠雙向 API」）

兩個獨立 MariaDB **沒有**分散式交易。最小可控模型：

| 機制 | 用途 |
|------|------|
| `opid`（UUID） | 全程日誌與冪等 |
| 冪等鍵 | 同一 opid 重送不重複套用 |
| 狀態 | `accepted` → `pending_peer` → `committed`／`rolled_back`／`uncertain` |
| Health | 必要但不充分；僅作快速失敗 |
| 密碼特殊序 | 母站先成功為準（來源站） |
| 個資補償 | 對端失敗則回滾發起站 |
| 對帳工作 | Admin 可觸發或 cron 列出 `uncertain`；**正式自動修好須謹慎** |
| 防重放 | timestamp 窗 + nonce 存儲 |

**明確不宣稱：** 事前 ping 成功 ⇒ 更新必一致。

---

## 7. 是否需要額外 Authentication Plugin（D2 專項後）

詳見 `P0-D2-Auth-Plugin-Verification.md`。

| 方案 | 作法 | 安全 | 備註 |
|------|------|------|------|
| **A. 薄型 auth plugin** | `user.auth = auth_tm_*`；`user_login`／`user_update_password` 走母站；`prevent_local_passwords` | 達標 | Admin 語意最佳；多一個套件 |
| **B1. 不新增外掛** | 整合講師 `auth_nologin`；自製登入母站驗密後 `complete_user_login`；改密只打母站；observer 防改回 manual | 達標 | 少套件；nologin 語意差 |
| **B0. 否決** | 僅 `alternateloginurl`＋廢 hash＋維持 `manual`＋`authenticate_user_login` | **不足** | `/login/index.php` POST 先於 redirect；token／重設會重建本機密 |
| C. 鏡像 hash 雙寫 | 兩站同密 | 違規 | 禁止 |

**優先：** Owner 要少外掛 → **B1**；要乾淨改密／Admin UX → **A**。

---

## 8. 母站原生頁與批次的限制（架構層回應）

| 路徑 | 最小替代（待 Owner 選） |
|------|-------------------------|
| 母站原生改姓名／Email | **S1** 寫入後同步＋失敗則補償回滾，並盡力改成功訊息（無法 100% 保證所有核心訊息路徑）；**S2** 已連結講師導向外掛小頁改共用欄位；**S3** 接受「僅 AICC／外掛頁保證嚴格閘道，原生頁降級」 |
| Admin CSV | 切換前公告禁用對講師列改共用欄；或匯入後對帳報告；無法在不改 Core 下做完美寫入前阻擋 |
| Username | 政策＋Admin 培訓；技術上嘗試在外掛頁鎖定；原生進階編輯需 S2 或接受殘留 |

密碼路徑因 auth API 可較完整覆蓋，優先保證密碼。

---

## 9. 設定與開關

```
peer_wwwroot
shared_secret（或雙密輪替欄位，仍保持簡單）
feature_enabled（預設 0）
require_peer_enabled（握手：兩站皆 enabled 才提供寫入類 API）
```

啟用前檢查：測連線、關聯種子報告、無大量 `uncertain`。  
關閉：停止跨站呼叫；**不**解除綁定、**不**恢復舊本機密。

---

## 10. 日誌

- 觸發自訂 `\local_tm_certification\event\...`（跨站 verify／update／sso／provision）。
- 寫入 Moodle Logstore（標準查詢）；AICC 另做精簡篩選頁（重用 session delete log 的 `opid` 合併 UX 概念）。
- **禁止**記錄明文密、hash、token、API 金鑰。

---

## 11. 明確不做

- 合併 `aicc/main` 與 Site A 分支
- 改 Moodle Core／Theme
- 完整 IdP／OAuth 產品化
- 跨站一般改密強制登出
- 學生／LDAP 納入密碼同步
- 講師認證班資格引擎（未來另案）
