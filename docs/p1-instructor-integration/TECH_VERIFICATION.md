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
| I5 | 講師 auth 分布（角色族群） | **BLOCKED** | Stage-2 指令待 Owner 執行（全站 auth≠講師 auth） |
| I6 | 跨站講師對帳／衝突 | **BLOCKED** | `STAGE2_INVENTORY_COMMANDS.md` |
| I7 | mig_map 低覆蓋原因（文件／契約） | **PASS** | `MIG_MAP_COVERAGE_ANALYSIS.md`；不得將 71 人當新講師 |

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
| U2 | AICC 改密須 auth 委派 | **PASS**（設計）；執行 **BLOCKED** |
| U3 | Username 無寫入前 Hook | **PASS**（限制已確認） |
| U4 | Username 事後還原策略 | **PASS**（可行設計） |
| U5 | uploaduser 是否繞過 auth | **BLOCKED** | 需隔離實測 CSV |

---

## 4. 精確統計（本階段）

| 狀態 | 數量 | 列舉 |
|------|------|------|
| **PASS** | **16** | I1, I3, I4, I7, T1–T7, T11, U1, U1b, U3, U4 |
| **FAIL** | **1** | I2（PHP8 煙測，預期） |
| **BLOCKED** | **8** | I5, I6, T8, T9, T10, T12, U2, U5 |
| **N/A** | **0** | — |

> 計數規則：表格「結果」欄為準；U2 主結果為執行 BLOCKED。

**複核公式：** 16＋1＋8＝25 列（§1～§3 全部列項）。

---

## 5. 結論

- **開發基準：** 正式兩站版號／堆疊與 P1 設計一致 → 可作 P2 **規劃**基準。  
- **仍不可：** 宣稱 auth 執行期全入口通過；宣稱兩站講師名單已對齊；把無 mig_map 講師當新帳。  
- **Owner 下一動：** 執行 `STAGE2_INVENTORY_COMMANDS.md`，回傳純統計（個資 CSV 不上 Git）。  
- **未授權** P2 產品功能開發。  
