# P6 — 打包交付（講師帳號橋接）

> 日期：2026-12-16。狀態：**P2～P6 完成；NOT READY FOR PRODUCTION DEPLOY — 等待 Owner P7 人工驗收。**
> 範圍限制：**無**正式 Release Tag、**無**合併 `aicc/main`／Site A 主線、**無**正式部署／VM／正式 DB。
> ZIP 檔本身被 `.gitignore`（`*.zip`），**不入庫**；以下 SHA-256 為唯一對照依據。無任何密鑰／密碼入文件。
> 本包已含 **P5 UI** 修正（AICC `0.27.1-AICC`、auth `0.1.1-AICC`）；舊 `0.27.0`／`0.1.0` zip **作廢**。

## 1. 交付物

位置（docs repo 本機，已 gitignore）：`dist/bridge/`

| # | 檔案 | 內含外掛 | 大小 (bytes) | SHA-256 |
|---|------|----------|-------------:|---------|
| 1 | `local_tm_certification_TM_0.13.0_2026121501.zip` | `local_tm_certification`（**TM Online Training 母站**線） | 269612 | `AB168B464820C35ABD3053F8CA2DFDD10861BF820FE7A0C5BA7CCB7F1404323D` |
| 2 | `local_tm_certification_AICC_0.27.1_2026121601.zip` | `local_tm_certification`（**AICC** 線） | 4088962 | `7B908DA33ED64BBC3DDDBF83DDB3C3C9CC219B00E4D2F0DC9762BB8C553DF32E` |
| 3 | `auth_tm_instructor_0.1.1-AICC_2026121602.zip` | `auth_tm_instructor`（**僅 AICC**） | 18893 | `121EBB33CAE359AC72281C12BAB8F43656898C5ADD59E6DEF20B5D7EF120F10C` |

> 上傳 Moodle 前，檔名中的 `_TM_…`／`_AICC_…` 只是辨識用；zip 內頂層資料夾是 `local_tm_certification`／`auth_tm_instructor`，Moodle 以此識別外掛，**勿解壓改名**。
> **兩個 `local_tm_certification` zip 同名外掛，絕不可裝錯站。** TM zip 只裝母站；AICC zip 只裝 AICC 站。

打包方式：`tar.exe -a -c -f <zip> -C <worktree> <plugin_dir>`；**未**使用 `Compress-Archive`／`ZipFile`。
驗證：三個 zip 含 `\` 的項目數 **= 0**；頂層唯一資料夾正確；無 `.git`／`.bak`／`node_modules`。

## 2. 版本與 Commit（Git 溯源；非 Tag）

| 元件 | Worktree | Branch | Commit（打包來源） | `version.php` |
|------|----------|--------|--------------------|---------------|
| TM `local_tm_certification` | `worktree-bridge-tm` | `feature/instructor-bridge-tm` | `db573c18b378dc14cba2936be06e2a332097cc06` | version `2026121501`／release `0.13.0`／requires `2020060900`／ALPHA |
| AICC `local_tm_certification` | `worktree-bridge-aicc` | `feature/instructor-bridge-aicc` | `0429057`（含 P5 UI） | version `2026121601`／release `0.27.1-AICC`／requires `2020060900`／ALPHA |
| `auth_tm_instructor` | `worktree-auth-tm-instructor` | `feature/auth-tm-instructor` | `58ae43e`（含 P5 SSO／改密導向） | version `2026121602`／release `0.1.1-AICC`／requires `2020110900`／ALPHA |

全部 push 至 `origin` 對應 feature 分支。**未**建立任何 Tag；各線互不合併。

### 2.1 BOM／語法

- P6 掃過三樹 `*.php` BOM 並清除；全量 `php -l`（PHP 7.2）語法錯誤 **0**。
- 預防：新增/編輯 PHP 以 UTF-8 **無 BOM** 儲存；打包前重跑掃描。

## 3. 依賴與安裝順序

### 3.1 依賴

- `auth_tm_instructor` `$plugin->dependencies['local_tm_certification'] = 2026121600`（auth **0.1.1-AICC** 要求 local ≥ `2026121600`）。
- AICC local **0.27.1-AICC = `2026121601`** → **滿足**。
- 現行正式 AICC `0.26.9-AICC`（`2026121502`）**不滿足** → 先升 local，否則 Moodle 拒絕安裝 auth（預期保護）。
- TM local `0.13.0`（`2026121501`）無對 auth 的依賴；`auth_tm_instructor` **不得**安裝於 TM 母站。
- 兩站版本線獨立，勿以版本號互相比較／互相覆蓋。
- 正式站基準：Moodle 3.10.4／PHP 7.2.24／MariaDB 10.3.28；AICC 與 TM 之間橋接必須走 **HTTPS**（SSO return 僅接受 https）。

### 3.2 安裝順序（Owner P7）

0. 兩站完整備份（DB＋moodledata＋code）；確認現行版本：TM `0.12.12`、AICC `0.26.9-AICC`。排定維護時段。
1. **TM 母站**：以 zip #1 升級 `local_tm_certification` → `0.13.0`；跑升級（新增 `local_tm_cert_idlink`／pending／opid 表）。確認升級頁無 DB 錯誤（遠端 plugin API cURL 錯誤可略，見 BUGFIX 清單）。
2. **AICC 站**：以 zip #2 升級 `local_tm_certification` → `0.27.1-AICC`（新增 idlink／bridge_pend／bridge_opid 表）。**此步完成前不得裝 auth。**
3. **AICC 站**：以 zip #3 安裝／升級 `auth_tm_instructor` → `0.1.1-AICC`；網站管理 → 外掛 → 認證 → 管理認證 → 啟用 **TM instructor account**。
4. 設定橋接（**整合總開關預設 OFF**；密鑰只在後台輸入，不入 Git／聊天／文件）：
   - TM：`peer_wwwroot`（AICC HTTPS 網址）、`shared_secret`、`roles_instruct`（系統層講師角色）。
   - AICC：`bridge_peer_url`、`bridge_secret`（與 TM 相同）、`bridge_instructor_roleid`；AICC `auth` 允許 `manual,tm_instructor`。
   - 角色皆以設定指定，**不寫死 shortname**。
5. 兩站各執行「連線測試」→ 完成雙向握手 → 再開啟整合開關。
6. 回滾：先關整合開關（`tm_instructor` 帳號將無法登入，學員 manual 不受影響；本機無密碼可還原）；外掛降版需還原備份，**勿**手動刪表。

## 4. Owner P7 人工驗收 SOP（正式站）

> 正式站驗收前，建議先對一個**測試講師帳號**操作；開關開啟前保留一個本機管理員（manual）帳號作為後門。

| # | 項目 | 預期 |
|---|------|------|
| A1 | 兩站升級完成、auth 啟用 | 升級頁無致命錯誤；外掛清單版本與 §2 相符；首頁／登入頁無 PHP warning（BOM 回歸檢查） |
| A2 | 開關 OFF 時 AICC 學員／manual 帳號登入 | 正常 |
| A3 | 連線測試＋握手 | 雙向 health 200；握手 `ack`；開關 ON |
| A4 | 已授權講師（TM 系統層講師）登入 AICC | 以 TM 密碼成功；AICC 本機 `password` 欄為 `not cached` |
| A5 | 錯誤密碼 | 失敗，無本機 fallback |
| A6 | AICC 改密 | TM 接受新密碼、拒絕舊密碼；未排隊 |
| A7 | TM 原生改密 | AICC 立即以新密碼登入 |
| A8 | SSO（TM→AICC） | 成功；同一票重放被拒；非 https／非 peer origin return 被拒 |
| A9 | 角色不對稱者（僅課程層級講師；Stage-2 有 3 人：uid 170／237／297 對應之 AICC 帳號） | `not_entitled`／`pending_admin`，不可登入，不得當新講師建立 |
| A10 | TM 停機 | AICC 整合帳號登入 fail-closed、改密被拒不排隊、manual 帳號不受影響、既有 session 保持 |
| A11 | 姓名／Email 同步（AICC 停機時 TM 改名） | `pending_peer`；AICC 恢復後 flush；queue 表無 password／username |
| A12 | username 變更（admin 編輯／API） | 被擋或還原；**CSV 更名見 §5 R1** |
| A13 | 關閉開關 | 整合帳號無法登入；manual 不受影響 |
| A14 | `gradebookroles`（網站管理 → 成績 → 一般設定 → 列入成績的角色） | 與本次無關；若見成績簿空白先確認此項 |
| A15 | 真實 LDAP／SAML2 講師（見 §5 R3） | **P7 前須由 Owner 以 Stage-2 auth 分布界定範圍並驗收**；目前不承諾 |

P7 通過後才可進入 P8（Repo 文件齊套）及（另行授權）正式發版／Tag／合併。**P7 通過前不得依本包對正式站「開啟整合開關」。**

## 5. 殘留風險（NOT FOR PROD — 須 Owner P7 後才可評估）

| ID | 殘留 | 說明／緩解 |
|----|------|------------|
| R1 | **Username CSV 殘留視窗**（C1／F1） | `tool_uploaduser` 以 `$DB->set_field` 直寫、無事件；username 在下一次對帳（TM 排程／AICC 約 5 分鐘 `integrity::scan`）前已被改。**不可宣稱完全符合「禁止變更 username」**；完整符合需 Core 層另案。緩解：對帳頻率、停用／管控 CSV 上傳權限。 |
| R2 | **PHPUnit Windows BLOCKED** | MAX_PATH（>259）導致 teardown `unlink` 失敗：TM 22 案、auth 5 案 0 Failures 但全 Errors；AICC 分支**無 `tests/`**。以 P4 CLI／raw-HTTP 雙站整合 smoke 取代，**不得宣稱 PHPUnit 通過**。待 Linux／CI 補跑並補 AICC tests。 |
| R3 | **LDAP／SAML2 範圍未定**（T3） | 僅驗 manual 與 cas（`auth=cas` 回 422 `auth_unsupported_password`，不支援）。真實 LDAP／SAML2 講師須待 Stage-2 auth 分布，由 Owner 於 P7 判定。不得默認其密碼在 Moodle DB。 |
| R4 | **掛站改密控制 R1～R4 未實作**（C2） | AICC 掛站時母站改密控制模型已寫（`PASSWORD_USERNAME_CONTROL.md` §6～§7），產品規則未實作，不可稱符合。 |
| R5 | AICC CSV 改密／改 `auth` 欄（T1／F3） | 密碼雜湊會被中和且不被 TM 接受；改回本機 auth 會與 link 衝突進 `conflict`，需 admin 處置。 |
| R6 | dead_letter 不自動清除（F2）、錯誤碼優先序（F4） | 低風險，非阻擋。 |
| R7 | 角色不對稱 3 人 | 啟用前須 Owner 確認；系統不會自動放行。 |
| R8 | 隔離站未測／部分路徑 | 多台 web／Redis session、clock skew >±300s、效能／並發；正式站 HTTPS／proxy；**core login 關閉時路徑**、**TM 掛站時 forgot password** 未在隔離站完整重測。P5 瀏覽器 UI／截圖已完成（見 `P5_UI_ACCEPTANCE.md`）。 |
| R9 | 版本標示 | 三包皆為 `MATURITY_ALPHA`；**無 Tag、無 PR 合併、無正式部署紀錄**。 |

## 6. 結論

**NOT READY FOR PRODUCTION DEPLOY until Owner P7 acceptance.**
三個 zip 僅供 Owner 在受控維護窗口依 §3.2／§4 人工安裝與驗收；任何正式部署、Tag、主線合併皆需 Owner 另行授權。

P8 在正式站驗收通過後另行執行。
