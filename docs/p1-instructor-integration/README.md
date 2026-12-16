# TM Online Training × AICC 講師帳號整合 — P1 文件索引

**業務規格唯一真理：** [`FINAL_APPROVED_SPEC.md`](FINAL_APPROVED_SPEC.md)

| 文件 | 內容 |
|------|------|
| [FINAL_APPROVED_SPEC.md](FINAL_APPROVED_SPEC.md) | D1～D19＋完整業務規格（D15～D19：改密不對稱／LDAP 分層／170·237·297／Username 例外／OFF 撤 token） |
| [P7_OWNER_MIN_SOP.md](P7_OWNER_MIN_SOP.md) | Owner 最小實機驗收 SOP（LDAP＝待實機驗證；**P7 已授權人工安裝／驗收，非正式啟用**） |
| [GO_LIVE_CHECKLIST.md](GO_LIVE_CHECKLIST.md) | 正式啟用檢核表（**NOT READY FOR PRODUCTION ENABLE**） |
| [INVENTORY_SOP.md](INVENTORY_SOP.md) | Owner 唯讀盤點操作 |
| [ARCHITECTURE.md](ARCHITECTURE.md) | 三元件架構與相依 |
| [AUTH_DESIGN.md](AUTH_DESIGN.md) | `auth_tm_instructor` |
| [API_CONTRACT.md](API_CONTRACT.md) | Bridge API **LOCKED** |
| [API_CONTRACT_DRAFT.md](API_CONTRACT_DRAFT.md) | 歷史草案（以 LOCKED 為準） |
| [SYNC_DESIGN.md](SYNC_DESIGN.md) | S3／Cron／補同步 |
| [IDENTITY_DESIGN.md](IDENTITY_DESIGN.md) | 關聯／建帳／撤權 |
| [PASSWORD_USERNAME_CONTROL.md](PASSWORD_USERNAME_CONTROL.md) | P1-4 寫入控制 |
| [TECH_VERIFICATION.md](TECH_VERIFICATION.md) | PASS／FAIL／BLOCKED |
| [ACCEPTANCE_MATRIX.md](ACCEPTANCE_MATRIX.md) | 驗收增量 |
| [DEV_PLAN_P2_P8.md](DEV_PLAN_P2_P8.md) | 後續階段計畫 |
| [REPO_HANDOFF.md](REPO_HANDOFF.md) | Repo／Agent 交接 |
| [SECURITY_RECOVERY.md](SECURITY_RECOVERY.md) | 安全與回復 |
| [REMAINING_BLOCKERS.md](REMAINING_BLOCKERS.md) | Owner 操作與技術阻擋 |
| [PRODUCTION_INVENTORY_RESULTS.md](PRODUCTION_INVENTORY_RESULTS.md) | Owner 正式兩站盤點結果（已核實） |
| [MIG_MAP_COVERAGE_ANALYSIS.md](MIG_MAP_COVERAGE_ANALYSIS.md) | mig_map 講師覆蓋率偏低原因 |
| [STAGE2_INVENTORY_COMMANDS.md](STAGE2_INVENTORY_COMMANDS.md) | Stage-2：每站一段指令＋HMAC 對帳 SOP |
| [STAGE2_RECONCILE_ROUND1.md](STAGE2_RECONCILE_ROUND1.md) | Round-1 對帳統計 |
| [STAGE2_RECONCILE_ROUND2.md](STAGE2_RECONCILE_ROUND2.md) | Round-2：AICC-only／mig 170 結案 |
| [LDAP_SAML2_SCOPE.md](LDAP_SAML2_SCOPE.md) | LDAP／SAML2 範圍（D16 已核准並於 2026-12-16 收斂）：LDAP 僅登入／SSO／欄位鎖定個資；橋接不提供 LDAP 改密／重設；saml2 不在本版範圍；LDAP 實機＝待實機驗證 |
| [P4_INTEGRATION_TEST_RESULTS.md](P4_INTEGRATION_TEST_RESULTS.md) | P4 隔離雙站 QA 結果 |
| [P6_DELIVERY.md](P6_DELIVERY.md) | P6 最終修正打包交付：zip SHA-256／版本／安裝順序／殘留（**NOT READY FOR PROD**） |
| [P6_FINAL_TEST_RESULTS.md](P6_FINAL_TEST_RESULTS.md) | P6 最終修正本機測試（D15 重測、D16 收斂、D17／D18 單元、D19 WS 依賴查證） |
| [P6_ROUND2_TEST_RESULTS.md](P6_ROUND2_TEST_RESULTS.md) | P6 Round-2 執行期測試（初測 110／1／1；F-P6D-1 重測後 111／0／1） |

**工具：** `tools/instructor_bridge_inventory/` — `site_inventory.php`（Stage-1）；`stage2_site_probe.php`／`generate_stage2_paste.php`（Stage-2；產製可貼上指令，金鑰不進 Git）

**P0 結案：** [`../p0-instructor-integration/P0-CLOSURE.md`](../p0-instructor-integration/P0-CLOSURE.md)

**正式環境基準（已核實）：** TM `0.12.12`／AICC `0.26.9-AICC`；Moodle 3.10.4／PHP 7.2.24／MariaDB 10.3.28。  
P2～P6 已在 feature 分支開發。Owner 已授權 **P7 人工安裝及實機驗收**；**未**授權正式部署或正式啟用。目前 **NOT READY FOR PRODUCTION DEPLOY／ENABLE**（正式啟用須真實 LDAP 驗證等，見 `GO_LIVE_CHECKLIST.md`）。

**三外掛／分支：** TM `local_tm_certification`＝`feature/instructor-bridge-tm`；AICC `local_tm_certification`＝`feature/instructor-bridge-aicc`；`auth_tm_instructor`（僅 AICC）＝`feature/auth-tm-instructor`；文件＝`docs/p1-instructor-integration-spec`。互不合併。ZIP 於 Windows 僅用 `tar.exe` 重打（見 `REPO_HANDOFF.md` §8）。

