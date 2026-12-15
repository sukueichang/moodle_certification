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
| I6 | 跨站講師對帳／mig_map／衝突 | **PASS** | Round-1＋2：75 系統配對；3 人母站同帳無系統講師；mig 講師 7／7；無他人撞車 |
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

> 工作流 D（2026-12-15）：QA 核心逐行引用＋執行期探針；證據與重現見 `PASSWORD_USERNAME_CONTROL.md`、`evidence/D_*_20261215.txt`、`tools/p1_*_probe.php`。QA 無 LDAP；PHP 7.2.34。

| ID | 項目 | 結果 | 證據（QA 核心檔:行／探針） |
|----|------|------|-----------------------------|
| U1 | TM 自行／忘記改密寫權威庫（manual／email） | **PASS** | `login/change_password.php:114`、`login/lib.php:286`；A1-manual／A1-email 執行期 |
| U1b | TM ldap／saml2 不得默認本機 hash | **PASS**（設計＋正式多 auth 事實） | `auth/ldap/auth.php:1332`、`1636-1638` |
| U1c | TM 改密在 AICC 掛站時：核心路徑零依賴 AICC、無佇列 | **PASS**（**僅核心**：靜態＋執行期；非產品驗收） | `lib/moodlelib.php:4870-4915` 無網路符號（A4）；死代理＋http 計數器下 manual／email 改密成功、對外嘗試 0（A1）；QA 無 `user_password_updated` observer（A5） |
| U1c-P | 產品層：母站 observer 不呼叫 AICC、禁佇列、禁 health 門檻（R1～R4） | **BLOCKED** | 未授權 P2；規則見 `PASSWORD_USERNAME_CONTROL.md` §7.2 |
| U1d | TM ldap 講師改密執行期（peer 掛） | **BLOCKED** | QA 未設 LDAP；靜態：寫目錄、與 AICC 無涉 |
| U2 | AICC 改密須 auth 委派 | **PASS**（設計）；執行 **BLOCKED** | 同 T8 |
| U3 | Username 無寫入前 Hook | **PASS**（限制已確認） | `user/lib.php:145-193` 無 hook（B1）；E1 實測先落庫 |
| U4 | Username 事後還原（observer） | **FAIL（相對規格「禁止變更」）**；緩解 PARTIAL | `user_updated` 於 editadvanced（E5）、WS（`user/externallib.php:651`）、CSV＋他欄（C7）觸發；仍為寫入後 |
| U4b | CSV 單純更名可被 observer 偵測 | **FAIL** | `process.php:619` 直接 `$DB->set_field`、`:846` 無其他變更則不觸發 `user_updated`；C6＝0 事件 → 須排程對帳 |
| U5a | uploaduser 密碼路徑經 `auth->user_update_password`（內建 auth，整合講師） | **FAIL**（**繞過成立**） | `process.php:838`／`:976` 直寫雜湊、`:848` `user_update_user(…,false,false)`；C1：pref 未設、`user_password_updated`＝0；C3：`is_internal()=true` 的自訂 auth 一樣被寫入 |
| U5b | uploaduser 對 `is_internal()=false` 之 auth | **PASS** | `process.php:809-811` → `not cached`（C2）；**前提**：`auth_tm_instructor::is_internal()===false` |
| U5c | uploaduser 以 `auth` 欄／「覆寫＋預設值」把整合講師改回內建 auth＋本機密 | **FAIL**（**繞過成立**） | `process.php:697-701`、`518-531`；C4、C5；可由 `user_updated` observer 事後偵測並還原 |
| U6 | auth 欄位鎖（`field_lock_*`）可鎖 Username | **N/A（不可行）** | `lib/classes/user.php:64-83`（`AUTHSYNCFIELDS` 無 username）、`lib/moodlelib.php:4126`、`user/edit_form.php:174` |
| U7 | 不改 Core 的寫入前閘門（`auth->user_update()`） | **PASS**（機制存在；**覆蓋受限**） | `user/editadvanced.php:214`（先於 `:218`）、`user/edit.php:224`、`user/emailupdate.php:79`；呼叫的是**表單送出的 auth**（`editadvanced.php:179`）；CSV／WS 不經；E2b：ldap 否決 → username 未改 |

整合講師總判（U1c／U4／U5）：

| 項 | 判定 | 一句話 |
|----|------|--------|
| **U1c** | **PASS（核心）／產品 BLOCKED** | 母站原生改密與 AICC 無任何耦合；產品規則需 P2 測 |
| **U4** | **FAIL（相對規格）** | 只有事後還原；CSV 更名無事件，須排程對帳；editadvanced 可由 `user_update()` 部分前置否決 |
| **U5** | **FAIL（繞過成立）**；條件式緩解 | 內建 auth 直寫雜湊、可改 auth 欄；僅 `is_internal()=false`＋auth 變更偵測＋手冊後，殘留＝事後窗口 |

> **不得**據此宣稱 Username／密碼「完全符合規格」：U4／U4b／U5a／U5c 為 FAIL，U1c 僅核心層 PASS。

---

## 4. 精確統計（本階段）

| 狀態 | 數量 | 列舉 |
|------|------|------|
| **PASS** | **20** | I1, I3–I7, T1–T7, T11, U1, U1b, U1c（核心）, U3, U5b, U7 |
| **FAIL** | **5** | I2（PHP8 預期）；U4, U4b, U5a, U5c |
| **BLOCKED** | **7** | T8, T9, T10, T12, U1c-P, U1d, U2 |
| **N/A** | **1** | U6 |

> I＝7、T＝12、U＝14 → 共 33；PASS 20＋FAIL 5＋BLOCKED 7＋N/A 1＝33。  
> I6 Stage-2 已結。U2 執行仍待外掛實作（同 T8）。

---

## 5. 結論

- **開發基準：** 正式兩站版號／堆疊與 P1 一致 → 可作 P2 **規劃**基準。  
- **仍不可：** auth 執行期通過；Username／掛站改密已完全符合規格；把無 mig_map 當新帳。  
- **Stage-2：** 已結（見 `STAGE2_RECONCILE_ROUND2.md`）。
- **工作流 D：** CSV 改密／改 auth 已實測可繞過 `auth->user_update_password`（U5a／U5c）；CSV 更名無事件（U4b）；改密核心零依賴 AICC（U1c 核心）。  
- **未授權** P2 產品功能開發。  
