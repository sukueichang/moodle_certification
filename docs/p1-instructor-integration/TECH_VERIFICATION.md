# P1 技術驗證報告

| 性質 | 隔離驗證／核心靜態證據；**非**產品功能驗收 |
|------|--------------------------------------------|
| Moodle | 本機 QA `D:\aicc-moodle-qa\moodle` **3.10.4**；PHP72 `D:\aicc-moodle-qa\runtime\php72\php.exe` |

圖例：`PASS`／`FAIL`／`BLOCKED`／`N/A`

---

## 1. 盤點工具

| ID | 項目 | 結果 | 說明 |
|----|------|------|------|
| I1 | `site_inventory.php` 在 PHP 7.2＋QA Moodle 執行 | **PASS** | 產出 txt／json；無 hash |
| I2 | 同腳本用系統 PHP 8.3 | **FAIL**（預期） | Moodle 3.10 bootstrap 不相容；SOP 已註明須 PHP 7.2 |
| I3 | 正式站兩站盤點 | **BLOCKED** | 待 Owner 依 SOP 執行回傳 |

---

## 2. Authentication 入口（延續 P0-D2 T1～T10）

| ID | 項目 | 結果 | 證據類型 |
|----|------|------|----------|
| T1 | GET index → alternate | **PASS**（碼證） | index.php alternate 於後段 |
| T2 | POST index 仍可 authenticate | **PASS**（碼證＋行號） | QA：auth ~154，complete ~211，alternate ~312 |
| T3 | 自製登入現況走本機 authenticate | **PASS**（碼證） | `login.php` |
| T4 | token.php 走 authenticate | **PASS**（碼證） | 3.10 `login/token.php` |
| T5 | manual 快取密碼 | **PASS**（碼證） | `prevent_local_passwords` false |
| T6 | not cached 使 validate 失敗 | **PASS**（碼證） | `validate_internal_user_password` |
| T7 | auth plugin 可接管 login／改密 | **PASS**（設計／核心契約） | 待產品實作後執行期複測 |
| T8 | 執行期 auth_tm 全入口 | **BLOCKED** | 未授權實作外掛 |
| T9 | 母站異常不回退本機 | **BLOCKED** | 同上 |
| T10 | 學生／LDAP 回歸 | **BLOCKED** | 同上；QA 目前 ldap 未啟用 |

---

## 3. 密碼／Username 控制（P1-4）

| ID | 項目 | 結果 |
|----|------|------|
| U1 | TM 自行／忘記改密寫權威庫 | **PASS**（碼證） |
| U2 | AICC 改密須 auth 委派 | **PASS**（設計）；執行 **BLOCKED** |
| U3 | Username 無寫入前 Hook | **PASS**（限制已確認） |
| U4 | Username 事後還原策略 | **PASS**（可行設計） |
| U5 | uploaduser 是否繞過 auth | **BLOCKED** | 需隔離實測 CSV |

---

## 4. 統計（本階段）

| 狀態 | 約計 |
|------|------|
| PASS | 12 |
| FAIL | 1（PHP8 煙測預期失敗） |
| BLOCKED | 6（正式盤點／未實作外掛／CSV） |
| N/A | — |

---

## 5. 結論

- **可開始規劃 P2 產品開發的技術條件：** 架構與 D2 路徑已閉環。  
- **不可宣稱** auth 全入口執行期已通過。  
- **正式站資料**未回前，配對／衝突數字維持 BLOCKED。  
