# P0-Inventory — 兩站版本、程式與資料盤點

| 項目 | 內容 |
|------|------|
| 文件角色 | P0 唯讀盤點（講師帳號整合） |
| 盤點日 | 2026-12-15 |
| 範圍 | 本機 Git／文件／外掛程式；**未**連正式站、VM、正式 DB |
| 相關 | `P0-Auth-Data-Flow.md`、`P0-Architecture.md`、`P0-Owner-Decisions.md` |

---

## 1. 開發基準結論（不得混併）

| 站台 | 建議開發基準 | 外掛 release | `version.php` | Git | 證據狀態 |
|------|--------------|--------------|---------------|-----|----------|
| **AICC（檢定站）** | `aicc/main` / Tag `aicc-v0.26.9` | `0.26.9-AICC` | `2026121502` | 產品碼 Commit `95bba0f`；結案文件合併至 `3d3c00c` | **已驗證**（本機 Tag／FEATURE_LOG／delivery 檔） |
| **母站（Site A）** | Tag `site-a-v0.12.12`／分支 `feature/site-a-migration-export` | `0.12.12` | `2026120920` | Tag 紀錄 Commit `149a453`（自 `0.12.11` `cdf39eb` 升級） | **已驗證為遷移匯出基準**；正式站是否已升到 0.12.12 **尚未由本盤點連站確認** |
| `origin/master` | **不可當母站基準** | `0.1.1` | `2026072901` | `868851e` Initial scaffold | 僅骨架 |
| `feature/certification-0.8.9` | 過時 | `0.12.10` | `2026090100` | 早於 Site A 遷移線 | 勿當現行基準 |

**硬規則（文件與歷史一致）：** 兩站分支不得直接合併；AICC 標籤產品不得上架母站，母站遷移線不得當 AICC UI 線。

環境相容（遷移契約與 C0 文件一致，**程式面已採納**；正式主機是否仍為此組 **待 Owner 核實**）：

- Moodle `3.10.4`／PHP `7.2.24`／MariaDB `10.3.28`／CentOS 8
- 禁止 PHP 7.3+ 語法（typed properties、arrow functions、`str_contains` 等）

遷移契約記載母站 `wwwroot` 範例：`https://moodle.tm-robot.com/mymoodle`（見 `docs/migration/MIGRATION_CONTRACT_V1.md`）。AICC 正式 URL **待 Owner 提供**。

---

## 2. AICC 線現況摘要

| 項目 | 內容 |
|------|------|
| 工作區 HEAD | Detached at `origin/aicc/main` = `3d3c00c` |
| 已驗收產品碼 | `95bba0f`（0.26.9 功能）；Tag 註記後僅補文件 |
| 安裝包 | `dist/aicc/local_tm_certification_0.26.9-AICC.zip`（0 筆 `\`；SHA-256 見 delivery 檔） |
| 檔案規模 | 約 159 檔（相對 Site A 約 62 檔） |
| 自製登入 | `login.php` + `alternateloginurl`（`login_page_manager`）；預設關閉 |
| 自製個人設定 | `account.php` + `account_settings`（姓名／Email／Username **唯讀**） |
| 忘記密碼 UI | `forgot_password.php` → `core_login_process_password_reset`；**禁止**寫入 `$CFG->forgottenpasswordurl` |
| 講師邏輯身分 | `permissions_manager::roles_instruct` + capability `local/tm_certification:instruct`（不寫死 shortname） |
| 既有跨站 API | **無**站對站帳密同步；僅有公開帳號查詢 `api/v1/*`（本站） |

---

## 3. 母站（Site A）線現況摘要

| 項目 | 內容 |
|------|------|
| 產品定位 | 保留 Moodle 原生操作介面；外掛為檢定業務＋遷移**匯出** |
| 自製登入／個人設定 | **無**（Site A tree 無 `login.php`／`account.php`） |
| Events | 僅 `\core\event\user_updated` → candidate field（無 `role_*`／`user_password_updated`／跨站推送） |
| Webservice／`api/v1`／站對站 | **無**（`db/services.php` 不存在） |
| 外掛 AJAX | 僅 `check_candidateid.php`（本機考生編號預檢；非跨站） |
| 遷移匯出 | `classes/migration/exporter.php` → `data/users.json` 含來源 `user.id`、username、auth、**password hash**、姓名、Email 等（離線遷移用，**不是**即時驗密 API） |
| 講師管理 | `admin/instructors.php`、`local_tm_cert_instlvl`、`local_tm_cert_instrcert`、排程 `refresh_instructor_expiry`；角色以 **role id** 設定，不寫死 shortname |
| 相對 AICC | 約少 100 檔（無自製登入／帳號頁／匯入棧／教材中心等）；**兩線目前都沒有**講師跨站即時同步 API |

---

## 4. 歷史遷移與身分關聯（資料面）

### 4.1 已確認可重用的關聯線索

| 機制 | 位置 | 說明 |
|------|------|------|
| 匯出保留來源 User ID | Site A `exporter::collect_users_closure` → `users.json` 欄位 `id` | 母站 User ID 進入遷移包 |
| 匯入對照表 | AICC `local_tm_cert_mig_map`（`entitytype='user'`） | 欄位：`naturalkey`（優先 username）、`sourceid`（母站 userid）、`targetid`（AICC userid） |
| 配對規則 | `importer.php`／`AICC_HISTORY_MIGRATION_SOP.md` | 先 username（localhost），再未刪除帳號 Email；兩者指向不同人 → **衝突失敗** |
| 更新既有帳號 | `importer.php` ~1074 行註解 | **保留 AICC 密碼與 auth**；可更新姓名／Email／單位／電話／停用 |

### 4.2 不可當成長期身分鍵

- Username、Email、姓名：規格與遷移 SOP 均禁止作為長期唯一依據（僅初次配對輔助）。
- 正式整合後應另建**固定 User ID 關聯**（可自 `mig_map` 種子匯入，但關聯表應獨立於遷移批次）。

### 4.3 配對衝突與「學生＝講師同一帳」意涵（已交叉核實）

遷移若 username 或 Email 命中既有 AICC 帳（含學生），會**連結同一 userid**，並以 **add-only** 補上套件中的系統角色／`instlvl`／`instrcert`；**不會**另建第二個帳號。  
username 與 Email 指向不同人 → 整組失敗（與 SOP 一致）。

這對未來「首次登入建帳」是風險，不是可直接沿用的產品行為：Email 撞上考生時若自動連結，可能把講師權限加到學生帳上。P1 provision 必須比遷移更嚴格（見 `P0-Risk-and-Blockers.md` 2.5），不得默認吞併考生帳。

另：遷移匯入**未**呼叫 `course_access_helper::sync_instructor_access()`（該函式見於 `admin/instructors.php`、Dashboard 等路徑）。歷史匯入後講師教材區選課可能不完整；正式整合的首次登入／授角色流程應顯式同步教材區，且仍尊 AICC 效期規則。

### 4.4 正式站尚未核實項目

| 項目 | 原因／工具 |
|------|------------|
| `local_tm_cert_mig_map` 正式列數與覆蓋率 | 禁止連正式 DB；可用既有 `tools/aicc_0243_instructor_diag.php`（唯讀，需 Owner 授權在測站／正式執行） |
| 講師帳號有多少未出現在任一遷移包 | 需匯出／SQL 或 Owner 提供報表 |
| 母站與 AICC 密碼是否已漂移 | 不得比對／輸出 hash；需安全初始化策略 |
| Username／Email 衝突清單 | 需配對預覽報告 |
| AICC 學生（考生編號 username）與母站講師 username／Email 撞號率 | 需正式資料抽樣 |
| 匯入後 `roles_instruct` 與教材區選課是否齊全 | 對照設定與 `sync_instructor_access` 缺口 |
| 母站正式外掛版是否已是 0.12.12 | 文件基準 vs 實機 |

已知抽樣（文件）：AICC User `1585`（`leaderbert@ksvs.kh.edu.tw`）與 Site A 場次已由 Owner 比對；**全站尚未全面對齊**（`AICC_HISTORY_MIGRATION_SOP.md`）。

---

## 5. 講師資格／角色／教材授權（不得被同步誤蓋）

| 機制 | 表／設定 | 整合時注意 |
|------|----------|------------|
| 邏輯講師身分 | `roles_instruct` 等多選 role id | 母站授／撤角色 → AICC 對應**講師權限**，非複製全部系統角色 |
| 講師等級 | `local_tm_cert_instlvl` | AICC 資格限制須保留 |
| 講師證照效期 | `local_tm_cert_instrcert` + task `refresh_instructor_expiry` | 恢復角色時仍受效期約束 |
| 教材 ACL | `after_require_login`／`material_access`（AICC） | 撤銷講師後應拒絕存取，而非型別錯誤（已有 0.24.2 修復經驗） |
| 考生建帳 | `enrolment_manager::provision_or_link_user` | Email 建／連學生；username=考生編號；**勿與講師首次登入建帳混用** |

---

## 6. 首次建立 AICC 講師帳號時的必填／預設（程式現況）

遷移新建使用者（`importer.php`）會寫入：auth、confirmed、username、password hash、姓名、Email、機構、部門、語系、時區等。

學生 `provision_or_link_user` 預設：`auth=manual`、`country=TW`、username=考生編號、初始密碼由 `candidate_manager::default_password_for`。

**講師首次登入建帳**尚不存在；P1 設計時應重用 user API（`user_create_user`），並授予 `roles_instruct` 對應角色／capability，**不要**走考生編號 username 邏輯。

---

## 7. 候選 vs 已提交 vs 已知部署

| 層級 | AICC | 母站 |
|------|------|------|
| 已提交／已 Tag 開發基準 | `aicc-v0.26.9`／`aicc/main` | `site-a-v0.12.12`／`feature/site-a-migration-export` |
| 安裝包候選 | `dist/aicc/...0.26.9-AICC.zip`（Owner 已授權正式站） | 遷移匯出線有記錄；本盤點未見對等 dist 母站整合包 |
| 正式部署版 | 文件稱 0.26.9 已授權上架；**實機版號待 Owner 核實** | 歷史基線曾為 0.12.11；遷移線目標 0.12.12；**實機待核實** |

---

## 8. 盤點限制聲明

本文件僅反映本機 Git 與倉庫文件。凡標「待核實」者，不得在未授權連線或 Owner 提供證據前視為已完成。
