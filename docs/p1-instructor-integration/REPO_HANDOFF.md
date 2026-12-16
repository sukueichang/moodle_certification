# Repository 維護與 Agent 交接計畫

---

## 1. 目錄約定

| 路徑 | 內容 |
|------|------|
| `docs/p1-instructor-integration/` | **規格／設計真理區**（本目錄） |
| `docs/p0-instructor-integration/` | P0 證據＋`P0-CLOSURE.md` |
| `tools/instructor_bridge_inventory/` | 唯讀盤點 |
| `local_tm_certification/` | 產品（兩線分支） |
| `auth_tm_instructor/` | 未來 auth（AICC） |
| `AGENTS.md` | 接手入口（須連到本目錄） |

---

## 2. 新 Agent 必讀順序

1. `AGENTS.md`  
2. `FINAL_APPROVED_SPEC.md`  
3. `PRODUCTION_INVENTORY_RESULTS.md` → `MIG_MAP_COVERAGE_ANALYSIS.md`  
4. `ARCHITECTURE.md` → `AUTH_DESIGN.md` → `SYNC_DESIGN.md` → `IDENTITY_DESIGN.md`  
5. `PASSWORD_USERNAME_CONTROL.md`／`API_CONTRACT_DRAFT.md`  
6. `TECH_VERIFICATION.md`／`STAGE2_INVENTORY_COMMANDS.md`／`DEV_PLAN_P2_P8.md`  
7. `P0-D2-Auth-Plugin-Verification.md`（入口證據）  

**合格標準（P8）：** 全新 Agent 不讀本聊天即可回答：密碼權威在哪、為何要 auth、S3 何時用、SSO 如何做、安裝包有幾個、為何 mig_map 不能代表全體講師、正式版號基準為何。

---

## 3. 版本追溯

每個發布記錄：外掛 `version.php`、Git Tag、Commit、ZIP SHA-256、dependencies。  
Windows 僅 `tar.exe`。  

---

## 4. 禁止進 Git

正式密鑰、密碼、hash、token、未去識別個資、盤點個資明細、Stage-2 HMAC 暫存密鑰與完整終端機原始輸出。  
統計報告可進 `docs/`；對帳 SOP 見 `STAGE2_INVENTORY_COMMANDS.md` §3。  

## 5. Stage-2 維護要點

- 講師口徑：`context_system`＋`roles_instruct`（與 75／78 一致）。  
- 輸出僅 stdout；`cd /tmp`；`sudo -u apache -E`。  
- 跨站比對用 HMAC，不用原始姓名／Email；mig_map 須用 `sourceid`↔母站 `uid` 核對 hu／he／hn。  
- Username／掛站改密合規狀態以 `PASSWORD_USERNAME_CONTROL.md` §7～§8 為準（R1～R4 已產品化；Username 字面規格仍未完全符合）。  

## 6. P6 最終修正交付（2026-12-16）

- 打包物、SHA-256、各線版本、安裝順序、殘留：`P6_DELIVERY.md`。本機測試：`P6_FINAL_TEST_RESULTS.md`。Round-2 歷史：`P6_ROUND2_TEST_RESULTS.md`。
- 三個工作線（**不得互相合併**）：TM `feature/instructor-bridge-tm`（0.13.2）、AICC `feature/instructor-bridge-aicc`（0.27.5-AICC）、auth `feature/auth-tm-instructor`（0.1.2-AICC）。
- ZIP 僅 `tar.exe`；`dist/bridge/*.zip` 被 gitignore，以 `P6_DELIVERY.md` 之 SHA-256 為準。
- P8 結案見 `P8_CLOSURE.md`。Owner 已核准結案並維持橋接現有啟用狀態。正式版本 TM `0.13.2`、AICC `0.27.5-AICC`、auth `0.1.2-AICC`。未測項保留 Owner 風險接受，不改寫為測試 PASS。

## 7. D15～D19（Owner 已核准，2026-12-16）

- 唯一規格：`FINAL_APPROVED_SPEC.md` §2（D1～D19）。**D15 已取代**舊「兩站皆健康才可改密」：AICC 掛→TM 仍可改密；TM 掛→AICC 講師不得改密；AICC 恢復後以 TM 最新密驗證；不存／不排隊明文或 hash；無 AICC 本機備援密碼；AICC 故障不影響 TM 原生密碼管理。
- D16 LDAP／SAML2 分層：`LDAP_SAML2_SCOPE.md`（LDAP 僅登入／SSO／欄位鎖定個資；橋接不提供 LDAP 改密或重設，提示聯繫公司 MIS；saml2 不在本版範圍；LDAP 登入／SSO／欄位實機＝待實機驗證）。D17：170／237／297 上線前 Owner 決定。D18：Username 事後還原例外（cron 每分鐘為前置）。D19：原核准為 ON→OFF 僅撤銷橋接講師 WS token；開發暫停，待 Owner 決定是否改以關閉 AICC Web Service 總開關結案。
- 交接文件：`P8_CLOSURE.md`（結案）、`P7_OWNER_MIN_SOP.md`、`GO_LIVE_CHECKLIST.md`。LDAP 登入／SSO／欄位仍保留待實機驗證。未測項標 Owner 風險接受，不改寫為 PASS。
- 新 Agent 必讀補充：`AGENTS.md` → `P8_CLOSURE.md` → `FINAL_APPROVED_SPEC.md` → `LDAP_SAML2_SCOPE.md` → `GO_LIVE_CHECKLIST.md`。

## 8. 三外掛、分支與 ZIP 重打

| 外掛 | 目標站 | Branch（不得互相合併） |
|------|--------|------------------------|
| `local_tm_certification` | TM Online Training | `site-a/main`（開發分支 `feature/instructor-bridge-tm`） |
| `local_tm_certification` | AICC | `aicc/main`（開發分支 `feature/instructor-bridge-aicc`） |
| `auth_tm_instructor` | 僅 AICC | `auth/main`（開發分支 `feature/auth-tm-instructor`） |

文件分支：`docs/p1-instructor-integration-spec`（僅文件；**不提交 zip**）。正式版號／commit／SHA-256 以 `P8_CLOSURE.md` 為準。`auth/main` 內的 AICC local 副本不是正式安裝來源。  
重打 zip（Windows）：僅用 `tar.exe -a -c -f <zip> -C <worktree> <plugin_dir>`；禁用 `Compress-Archive`／`ZipFile`；上傳前確認 0 筆含 `\`。
