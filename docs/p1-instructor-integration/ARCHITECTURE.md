# P1 架構設計 — 三元件最小可行架構

| 狀態 | P1 設計（未授權產品實作） |
|------|--------------------------|
| 規格真理 | [`FINAL_APPROVED_SPEC.md`](FINAL_APPROVED_SPEC.md) |
| 基準 | TM `0.12.12`／AICC `0.26.9-AICC`／Moodle 3.10.4 |

---

## 1. 三元件

```
┌─────────────────────────────┐     HTTPS + HMAC + opid      ┌─────────────────────────────┐
│ TM Online Training          │◄────────────────────────────►│ AICC                         │
│ local_tm_certification      │                              │ local_tm_certification       │
│ (bridge API + S3 queue +     │                              │ (login分流/SSO/改密UI/       │
│  role hooks + settings)     │                              │  sync client + settings)     │
└─────────────────────────────┘                              └──────────────┬──────────────┘
                                                                            │ depends on
                                                                            ▼
                                                              ┌─────────────────────────────┐
                                                              │ auth_tm_instructor (AICC)   │
                                                              │ user_login / update_password│
                                                              │ prevent_local_passwords     │
                                                              └─────────────────────────────┘
```

| 元件 | 安裝位置 | 責任 |
|------|----------|------|
| `local_tm_certification`（Site A 線） | TM Online Training | 密碼權威驗證／更新、個資讀寫 API、SSO ticket 簽發、角色／停用狀態查詢、S3 待同步佇列（當 AICC 不可達）、設定與握手、事件日誌 |
| `local_tm_certification`（AICC 線） | AICC | 自製登入分流、快速登入兌換、首次建／連帳、講師個資 UI（D6）、忘記密碼講師路徑、待同步消費（少）、同步日誌 UI、設定與單一開關 UX |
| `auth_tm_instructor` | **僅 AICC**（預設） | 實作 Moodle auth API：`user_login`→呼叫 local bridge 向母站驗密；`user_update_password`→母站更新；`prevent_local_passwords()===true`；`can_reset_password`／`can_change_password` 依設計開啟並委派 local |

---

## 2. 為何 auth 預設只裝 AICC（證據）

| 入口 | 發生站 | 誰必須接管 |
|------|--------|------------|
| AICC 自製登入／`authenticate_user_login` | AICC | auth plugin（擋本機 hash／index POST／token.php） |
| AICC 忘記密碼 set／Admin 重設 | AICC | auth `user_update_password` → 母站 |
| TM 原生登入／改密 | TM | **本機 manual／既有 auth 即可**（母站即密碼權威） |
| 快速登入 ticket | TM 簽／AICC 兌 | local bridge，非 auth |

母站若也安裝同 auth：無額外安全必要，只增加雙站 auth 設定與升級面。**除非** P1-4 證明母站必須用 auth hook 才能擋 Username／密碼 CSV——目前設計以 local 設定＋observer／政策為主；若不足另提決策（見 `PASSWORD_USERNAME_CONTROL.md`）。

**相依方向（禁止循環）：**

- `auth_tm_instructor` → requires `local_tm_certification`（AICC 版號 ≥ 整合版）  
- `local_tm_certification` **不得** require `auth_tm_instructor`（可選用：整合啟用時檢查 auth 已啟用）  
- TM 的 local **不**依賴 auth 外掛  

安裝順序（AICC）：先升級／安裝 `local_tm_certification` → 再安裝並啟用 `auth_tm_instructor` → 設定 peer／金鑰 → 配對檢查 → 開單一開關。

---

## 3. Repo 目錄與打包

```
moodle_certification/
  local_tm_certification/     # 兩線分支各自維護同一路徑
  auth_tm_instructor/         # 新目錄；主要隨 aicc 線開發，文件標明僅 AICC 安裝
  docs/p1-instructor-integration/
  tools/instructor_bridge_inventory/
```

Windows ZIP：`tar.exe`；**兩個**（或三個若母站 local 與 AICC local 分開包）安裝包：

1. `local_tm_certification`（TM 線）  
2. `local_tm_certification`（AICC 線）  
3. `auth_tm_instructor`（AICC）  

---

## 4. 單一 Admin 開關

- Admin 只操作「整合啟用」一次決策（建議以 **AICC 為主開關 UI**，啟用前呼叫母站握手 API 寫入對稱狀態）。  
- 兩站內部：`bridge_enabled` + `peer_enabled_ack`；寫入類 API 要求雙邊合意。  
- 停用：保留 idlink；不恢復 AICC 本機有效密；auth 可維持但 `user_login` 在開關關閉時拒絕整合路徑並顯示明確錯誤（學生不受影響）。  

---

## 5. 身分關聯表（示意）

`local_tm_cert_idlink`（名 ≤28）：`parent_userid`, `aicc_userid`, `status`, `link_source`, 欄位版本戳記…  
種子：核驗後之 `mig_map` user 列。  

---

## 6. 可重用 vs 新增

| 重用 | 新增 |
|------|------|
| AICC `login.php`／`account.php`／forgot UI 殼 | bridge API、idlink、pending queue、SSO ticket |
| `permissions_manager`／roles_instruct | auth_tm_instructor |
| `mig_map` 種子 | 首次登入 provision（非考生路徑） |
| Logstore＋opid UX 模式 | 同步事件、AICC 同步日誌頁、5 分鐘 task |
| settings 頁模式 | peer／金鑰／測連線／開關 |

---

## 7. 資料流（摘要）

- **密碼**：永遠母站 DB 為準；AICC auth 不快取可用 hash（`AUTH_PASSWORD_NOT_CACHED`）。  
- **個資**：即時雙向；AICC 掛 → TM 寫 pending → cron 補；母站掛 → AICC 拒寫共用欄。  
- **快速登入**：AICC 按鈕 → TM `sso_start` → ticket → AICC `sso_redeem` → complete_user_login。  
