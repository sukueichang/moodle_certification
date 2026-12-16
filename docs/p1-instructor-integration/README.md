# TM Online Training × AICC 講師帳號整合 — P1 文件索引

**業務規格唯一真理：** [`FINAL_APPROVED_SPEC.md`](FINAL_APPROVED_SPEC.md)

| 文件 | 內容 |
|------|------|
| [FINAL_APPROVED_SPEC.md](FINAL_APPROVED_SPEC.md) | D1～D19＋完整業務規格（D15～D19：改密不對稱／LDAP 分層／170·237·297／Username 例外／OFF 撤 token） |
| [P7_OWNER_MIN_SOP.md](P7_OWNER_MIN_SOP.md) | Owner 最小實機驗收 SOP（LDAP 仍待實機驗證；未測項標 Owner 風險接受） |
| [GO_LIVE_CHECKLIST.md](GO_LIVE_CHECKLIST.md) | 啟用檢核表。P8 已由 Owner 核准結案並維持現有啟用狀態；未測項不改寫為 PASS |
| [P8_CLOSURE.md](P8_CLOSURE.md) | P8 結案：版本、安裝包、實機驗收通過與 Owner 風險接受、接手說明 |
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
| [P6_DELIVERY.md](P6_DELIVERY.md) | P6 打包交付紀錄。正式結案與目前交付目錄以 `P8_CLOSURE.md` 為準 |
| [P6_FINAL_TEST_RESULTS.md](P6_FINAL_TEST_RESULTS.md) | P6 最終修正本機測試（D15 重測、D16 收斂、D17／D18 單元、D19 WS 依賴查證） |
| [P6_ROUND2_TEST_RESULTS.md](P6_ROUND2_TEST_RESULTS.md) | P6 Round-2 執行期測試（初測 110／1／1；F-P6D-1 重測後 111／0／1） |

**工具：** `tools/instructor_bridge_inventory/` — `site_inventory.php`（Stage-1）；`stage2_site_probe.php`／`generate_stage2_paste.php`（Stage-2；產製可貼上指令，金鑰不進 Git）

**P0 結案：** [`../p0-instructor-integration/P0-CLOSURE.md`](../p0-instructor-integration/P0-CLOSURE.md)

**正式環境基準（已核實）：** TM `0.12.12`／AICC `0.26.9-AICC`；Moodle 3.10.4／PHP 7.2.24／MariaDB 10.3.28。  
P8 已由 Owner 於 2026-12-16 核准結案，並核准維持兩站橋接現有啟用狀態。結案區分實機驗收通過與 Owner 風險接受，不宣稱所有測試均已通過。LDAP 登入／SSO／欄位鎖定仍保留待實機驗證紀錄。

**三外掛／主線：** TM `site-a/main`（`0.13.2`）；AICC `aicc/main`（`0.27.5-AICC`）；`auth_tm_instructor`（僅 AICC）`auth/main`（`0.1.2-AICC`）；文件＝`docs/p1-instructor-integration-spec`。三條產品線互不合併。正式 ZIP 見 `P8_CLOSURE.md`。Windows 重建僅用 `tar.exe`。

