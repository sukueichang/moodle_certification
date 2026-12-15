# 正式站唯讀盤點結果（Owner 執行／P1 納入）

| 項目 | 內容 |
|------|------|
| 來源 | Owner 正式環境唯讀盤點回傳 |
| 納入日 | 2026-12-15 |
| 狀態 | **已核實開發基準一致**；跨站個資配對仍待 Stage-2 |

---

## 1. 環境與外掛（與 P1 基準一致）

| | TM Online Training | AICC |
|--|-------------------|------|
| Moodle | 3.10.4（`2020110904`） | 同左 |
| PHP | 7.2.24 | 同左 |
| MariaDB | 10.3.28 | 同左 |
| 路徑 | `/usr/moodle/mymoodle` | 同左 |
| 執行身分 | `apache` | 同左 |
| URL | `https://moodle.tm-robot.com/mymoodle` | `https://aicc.tm-robot.com/mymoodle` |
| 外掛 | `0.12.12`／`2026120920` | `0.26.9-AICC`／`2026121502` |
| 自製登入 | （原生） | `…/local/tm_certification/login.php` |

**結論：** 產品版號與 Tag 開發基準一致，可作為 P2 規劃基準（仍未授權實作）。

---

## 2. Authentication 與站台旗標

兩站：`auth_enabled=email,ldap`；`registerauth=email`；`authloginviaemail=0`；`allowaccountssameemail=0`；`verifychangedemail=1`；`passwordpolicy=1`；`enablewebservices=1`；`enablemobilewebservice=0`；`cookiesecure=1`。

| 站 | 帳號 auth 分布（全站） |
|----|------------------------|
| TM | email 1632／ldap 524／manual 4230／**saml2 189** |
| AICC | email 36／ldap 10／manual 864 |

**重要（不得默認）：** 母站存在 **manual／email／ldap／saml2** 多種驗證。講師密碼**不一定**存在於 Moodle `user.password`。  
整合驗密必須在 **TM 端走該使用者自己的 auth plugin**（`user_login`），不可只比對本機 hash。  
**SAML2** 講師可能無密碼登入能力 → 一般帳密登入可能不适用；**講師快速登入（Session Ticket）** 仍可服務。Stage-2 必須統計講師族群的 auth 分布。

---

## 3. 講師角色配置

兩站：`roles_instruct=24,2`（role 2=`coursecreator`，role 24=`ai-…`）；`roles_examinee=18`。

| 站 | 具配置系統講師角色人數 |
|----|------------------------|
| TM | 75 |
| AICC | 78 |

**不得**因 75≈78 認定名單一致。差異可能來自：僅一站有角色、coursecreator 擴大範圍、業務講師另有 `instlvl`／場次歸屬等。Stage-2 須分開「配置角色」與「業務資格／場次講師」。

---

## 4. mig_map

| 項目 | 值 |
|------|-----|
| TM `local_tm_cert_mig_map` | **無此表**（匯出端正常） |
| AICC user_map_rows | 24 |
| duplicate source／target | 0／0 |
| missing targets | 0 |
| instructors_with_map | **7**／78 ≈ **8.97%** |

原因調查見 `MIG_MAP_COVERAGE_ANALYSIS.md`。  
**不得**將無 map 的 71 人直接當「新講師」或「未從母站來」。

---

## 5. 衝突與日誌／Cron

- TM duplicate email groups=**15**；username=0。AICC email／username 重複群組=0。  
- 是否涉及講師：Stage-2 確認。  
- Cron：`refresh_instructor_expiry` 兩站有 lastrun／nextrun；`lastcronstart` 空白**不**逕判異常。  
- Logstore 事件總數大，**不能**當欄位級最後變更證據。  
- `setup.php` chdir Permission denied：已知；後續指令先 `cd` 到 apache 可寫目錄（如 `/tmp`），**不**改正式目錄權限。  

---

## 6. 後續

| 文件 | 用途 |
|------|------|
| `MIG_MAP_COVERAGE_ANALYSIS.md` | 低覆蓋率原因（遷移窗／未授權全站補移轉） |
| `STAGE2_INVENTORY_COMMANDS.md` | 第二階段可貼上唯讀指令（先 `cd /tmp`；個資不上 Git） |
| `AUTH_DESIGN.md` §5 | 多 auth／LDAP／SAML2 |
| `PASSWORD_USERNAME_CONTROL.md` §6 | 母站密碼寫入不得默認本機 hash |
| `TECH_VERIFICATION.md` | 精確 PASS／FAIL／BLOCKED |

**仍未授權** P2 功能開發；**不得**直接操作 VM／正式 DB／改正式設定。  
