# P1 技術驗證報告

| 性質 | 隔離驗證／核心靜態證據／Owner 正式唯讀盤點；**非**產品功能驗收 |
|------|----------------------------------------------------------------|
| Moodle | 本機 QA `D:\aicc-moodle-qa\moodle` **3.10.4**；正式兩站 **3.10.4（2020110904）** |
| PHP | QA／正式：**7.2.24**（正式盤點確認）；盤點勿用系統 PHP 8.x |
| 產品基準 | TM `local_tm_certification` **0.12.12**（`2026120920`）；AICC **0.26.9-AICC**（`2026121502`）— **與 P1 開發基準一致** |

圖例：`PASS`／`FAIL`／`BLOCKED`／`N/A`

---

## 1. 盤點工具與正式環境

| ID | 項目 | 結果 | 說明 |
|----|------|------|------|
| I1 | `site_inventory.php` 在 PHP 7.2＋QA Moodle 執行 | **PASS** | 產出 txt／json；無 hash |
| I2 | 同腳本用系統 PHP 8.3 | **FAIL**（預期） | Moodle 3.10 bootstrap 不相容；SOP 已註明須 PHP 7.2 |
| I3 | 正式站兩站 Stage-1 盤點 | **PASS** | Owner 2026-12-15 回傳；見 `PRODUCTION_INVENTORY_RESULTS.md` |
| I4 | 環境／外掛版號＝P1 基準 | **PASS** | Moodle／PHP／MariaDB／路徑／apache／兩站 plugin 版號一致 |
| I5 | 講師 auth 分布（系統層角色族群） | **PASS** | TM ldap6／manual50／email19；AICC ldap8／manual51／email19；**無 saml2 講師** |
| I6 | 跨站講師對帳／mig_map／衝突（Round-1） | **PASS**（部分） | `hu` 配對 75；差異 0；AICC-only 3；mig 講師 6/7 已實核；**170／AICC-only → Round-2** |
| I7 | mig_map 低覆蓋原因（文件／契約） | **PASS** | 已接受；不再追查 |

---

## 2. Authentication 入口（延續 P0-D2 T1～T10）

| ID | 項目 | 結果 | 證據類型 |
|----|------|------|----------|
| T1 | GET index → alternate | **PASS**（碼證） | index.php alternate 於後段 |
| T2 | POST index 仍可 authenticate | **PASS**（碼證＋行號） | QA：auth ~154，complete ~211，alternate ~312 |
| T3 | 自製登入現況走本機 authenticate | **PASS**（碼證） | AICC 正式 URL 已確認存在 |
| T4 | token.php 走 authenticate | **PASS**（碼證） | 3.10 `login/token.php`；正式 `enablewebservices=1` |
| T5 | manual 快取密碼 | **PASS**（碼證） | `prevent_local_passwords` false |
| T6 | not cached 使 validate 失敗 | **PASS**（碼證） | `validate_internal_user_password` |
| T7 | auth plugin 可接管 login／改密 | **PASS**（設計／核心契約） | 待產品實作後執行期複測 |
| T8 | 執行期 auth_tm 全入口 | **BLOCKED** | 未授權實作外掛 |
| T9 | 母站異常不回退本機 | **BLOCKED** | 同上 |
| T10 | 學生／LDAP 回歸 | **BLOCKED** | 同上；正式已啟 ldap |
| T11 | 多 auth：TM 驗密須委派 user.auth | **PASS**（設計） | `AUTH_DESIGN.md` §5；執行 **BLOCKED** |
| T12 | SAML2 講師帳密路徑 | **BLOCKED** | Stage-2 確認人數後定驗收範圍；Ticket 路徑仍規劃支援 |

---

## 3. 密碼／Username 控制（P1-4）

| ID | 項目 | 結果 |
|----|------|------|
| U1 | TM 自行／忘記改密寫權威庫（manual／email） | **PASS**（碼證） |
| U1b | TM ldap／saml2 不得默認本機 hash | **PASS**（設計＋正式多 auth 事實） |
| U1c | AICC 掛站時母站改密控制（零依賴 AICC、禁佇列） | **BLOCKED** | 約束已寫於 `PASSWORD_USERNAME_CONTROL.md` §6；**未實作／未驗證** → 不可稱符合規格 |
| U2 | AICC 改密須 auth 委派 | **PASS**（設計）；執行 **BLOCKED** |
| U3 | Username 無寫入前 Hook | **PASS**（限制已確認） |
| U4 | Username 事後還原 | **PASS**（緩解可行）／合規 **FAIL 相對規格** | 規格要求禁止變更；還原有殘留 → **未完全符合** |
| U5 | uploaduser 是否繞過 auth | **BLOCKED** | 需隔離實測 CSV |

---

## 4. 精確統計（本階段）

| 狀態 | 數量 | 列舉 |
|------|------|------|
| **PASS** | **17** | I1, I3–I7, T1–T7, T11, U1, U1b, U3（I6＝Round-1；Round-2 另列） |
| **FAIL** | **2** | I2（PHP8 預期）；U4 相對「禁止變更」未完全符合 |
| **BLOCKED** | **7** | T8, T9, T10, T12, U1c, U2, U5 |
| **N/A** | **0** | — |

> U4 主結果＝合規 **FAIL**。I6 Round-1 已完成；uid170／AICC-only 待 Round-2。  
> 列項 7＋12＋7＝26；PASS17＋FAIL2＋BLOCKED7＝26。

---

## 5. 結論

- **開發基準：** 正式兩站版號／堆疊與 P1 一致 → 可作 P2 **規劃**基準。  
- **仍不可：** auth 執行期通過；Username／掛站改密已完全符合規格；把無 mig_map 當新帳。  
- **Owner 下一動：** Round-2 僅母站一段指令（查 170／AICC-only／mig source）。  
- **未授權** P2 產品功能開發。  
