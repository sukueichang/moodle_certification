# P6 — 打包交付（講師帳號橋接）最終修正

> 日期：2026-12-16。狀態：**P6 產品已提交至開發分支；Owner 已接受進入 P7 實機驗收。NOT READY FOR PRODUCTION DEPLOY／ENABLE。P7 通過前不得正式啟用。**
> 範圍限制：**無**正式 Release Tag、**無**合併 `aicc/main`／Site A 主線、**無**正式部署／VM／正式 DB。整合開關維持預設 **OFF**，待必要檢查完成後再受控啟用測試。
> ZIP 檔本身被 `.gitignore`（`*.zip`），**不入庫**；以下 SHA-256 為唯一對照依據。無任何密鑰／密碼入文件。
> 本包取代 Round-2：`0.13.1`／`0.27.3-AICC`／舊 `0.1.2-AICC` zip **作廢**。同日稍早的 AICC `0.27.4-AICC`／`2026121605` zip 亦作廢，改以含欄位鎖定表單處理的 `0.27.5-AICC` 為準。
> 三個 zip 已依最終提交重打；zip 內每個檔案 SHA-256 與對應分支 HEAD 的產品檔一致。

## 1. 三個階段（不可混淆）

| 階段 | 目前狀態 |
|------|----------|
| A. 本機開發／測試完成 | 隔離 QA 已完成 D15／D16 收斂／D17 行為／D18 單元／D19 WS 依賴查證與重包。**不**等於可上正式站。GM 仍須在 `GO_LIVE_CHECKLIST.md` 填 A 節；Agent 不代填 PASS。 |
| B. 可進行實機驗收 | **Owner 已授權進入 P7**（人工安裝與實機驗收）。依 `P7_OWNER_MIN_SOP.md` 執行。此授權**不是**正式啟用通過。 |
| C. 可正式啟用 | **BLOCKED**：真實 LDAP **登入／SSO／欄位鎖定**仍為 **待實機驗證**；D17 三人未決；D19 待 Owner 決定是否關閉 AICC Web Service 總開關；正式 HTTPS／cron 等環境檢查未做。 |

## 2. 交付物

位置（docs repo 本機，已 gitignore）：`dist/bridge/`

| # | 檔案 | 內含外掛 | 大小 (bytes) | SHA-256 |
|---|------|----------|-------------:|---------|
| 1 | `local_tm_certification_TM_0.13.2_2026121605.zip` | `local_tm_certification`（**TM Online Training 母站**線） | 288489 | `911064EB67E0E43DB15517523FBEDFC4F2558338A4E61AA05F2403FA08605609` |
| 2 | `local_tm_certification_AICC_0.27.5_2026121606.zip` | `local_tm_certification`（**AICC** 線） | 4102134 | `9F21DE0EDF84E0F92704C511127AABAD5BADE6DBEC6A49FF2D14BFFC33EDE706` |
| 3 | `auth_tm_instructor_0.1.2-AICC_2026121603.zip` | `auth_tm_instructor`（**僅 AICC**） | 20992 | `7CFB5613750F52A182CBDD0B18379EEC8C98045500C2ED22DF6F809950FAF1E8` |

> 上傳 Moodle 前，檔名中的 `_TM_…`／`_AICC_…` 只是辨識用；zip 內頂層資料夾是 `local_tm_certification`／`auth_tm_instructor`，Moodle 以此識別外掛，**勿解壓改名**。
> **兩個 `local_tm_certification` zip 同名外掛，絕不可裝錯站。** TM zip 只裝母站；AICC zip 只裝 AICC 站。

打包方式：`tar.exe -a -c -f <zip> -C <worktree> <plugin_dir>`；**未**使用 `Compress-Archive`／`ZipFile` 建立 zip。
驗證：三個 zip 含 `\` 的項目數 **= 0**；頂層唯一資料夾正確；各含 1 份 `version.php`。

## 3. 版本與來源（Git 溯源；非 Tag）

| 元件 | Worktree | Branch | 已推送基準 | 本包工作樹 | `version.php` |
|------|----------|--------|------------|------------|---------------|
| TM `local_tm_certification` | `worktree-bridge-tm` | `feature/instructor-bridge-tm` | `b4517b2` | 與 HEAD 產品檔一致 | version `2026121605`／release `0.13.2`／requires `2020060900`／ALPHA |
| AICC `local_tm_certification` | `worktree-bridge-aicc` | `feature/instructor-bridge-aicc` | `ea26594` | 與 HEAD 產品檔一致 | version `2026121606`／release `0.27.5-AICC`／requires `2020060900`／ALPHA |
| `auth_tm_instructor` | `worktree-auth-tm-instructor` | `feature/auth-tm-instructor` | `55a87fc` | 與 HEAD 產品檔一致 | version `2026121603`／release `0.1.2-AICC`／requires `2020110900`／ALPHA |

auth 依賴 local ≥ `2026121603`；AICC `0.27.5-AICC`（`2026121606`）滿足。

## 4. 依賴與安裝順序

### 4.1 依賴

- `auth_tm_instructor` `$plugin->dependencies['local_tm_certification'] = 2026121603`。
- 現行正式 AICC `0.26.9-AICC` **不滿足** → 先升 local，否則 Moodle 拒絕安裝 auth。
- `auth_tm_instructor` **不得**安裝於 TM 母站。
- 正式站基準：Moodle 3.10.4／PHP 7.2.24／MariaDB 10.3.28；橋接必須 **HTTPS**。
- 正式 cron **必須每分鐘**（Username CSV 殘留視窗上限）。

### 4.2 安裝順序（P7 Owner 人工安裝；整合開關先維持 OFF）

0. 兩站完整備份；確認現行版本：TM `0.12.12`、AICC `0.26.9-AICC`。
1. **TM**：zip #1 → `0.13.2`。
2. **AICC**：zip #2 → `0.27.5-AICC`。**此步完成前不得裝 auth。**
3. **AICC**：zip #3 → `0.1.2-AICC`；啟用 **TM instructor account**（附加至既有 auth 清單，不覆蓋 `$CFG->auth`）。
4. 設定橋接（整合總開關預設 OFF；密鑰只在後台輸入）：TM `peer_wwwroot`／`shared_secret`／`roles_instruct`；AICC `bridge_peer_url`／`bridge_secret`／`bridge_instructor_roleid`；AICC `auth` 允許既有方法並含 `tm_instructor`。角色以設定指定。
5. 兩站連線測試＋握手後再開啟整合開關。
6. 回滾：先關整合開關；外掛降版須還原備份，**勿**手動刪表。

## 5. D15～D19 本包狀態

| 決策 | 本包狀態 |
|------|----------|
| D15 | 不對稱改密維持。本輪隔離雙站重測：AICC 掛 → TM 自改／Admin／忘記／CLI 成功；TM 掛 → AICC 講師改密／忘記／Admin 改密拒絕；無密碼佇列、無本機備援。見 `P6_FINAL_TEST_RESULTS.md`。 |
| D16 | **已收斂**：LDAP 講師僅登入、SSO、欄位鎖定個資同步。AICC 讀取 TM `locked_fields`，鎖定欄唯讀且不送出變更；TM 仍拒絕寫入鎖定欄。橋接一律拒絕 LDAP 改密／重設，提示聯繫公司 MIS。取消 LDAP 改密相容與相關實機測試。manual／email 完整密碼管理不變。LDAP 真實登入／SSO／欄位＝**待實機驗證**。 |
| D17 | 橋接不自動授予 TM 系統講師角色。170／237／297 上線前由 Owner 決定授予或排除。本機以無系統角色帳號確認 entitled=false、改密拒絕。 |
| D18 | 最小必要範圍：固定 user id 配對；還原前唯一性檢查；衝突不覆蓋他人並記錄。cron 每分鐘是正式前置，不是絕對時限保證。 |
| D19 | Token 自動撤銷**暫停**。本機碼與隔離測試：檢定出席、郵件、登入、橋接、外掛頁**不依賴** Moodle Web Service。建議 Owner 若確認無其他 REST 消費者，關閉 **AICC** Web Service 總開關以結案；Agent **未**改正式設定。 |

## 6. 殘留（故仍 NOT READY）

| ID | 殘留 |
|----|------|
| C1／D18 | Username「禁止變更」仍非寫入前禁止；CSV 只更名無事件，靠同一請求或 1 分鐘對帳。 |
| D16 實機 | 真實 LDAP 登入／SSO／欄位鎖定＝**待實機驗證**（非 PASS、非 N/A）。LDAP 改密／忘記密碼實機已取消。 |
| D17 | 170／237／297 啟用前 Owner 決定。 |
| D19 | 既有 WS token 在總開關仍開時，橋接 OFF 後仍可能有效。待 Owner 決定關閉 AICC WS 總開關或恢復撤 token 開發。 |
| R-PU | 未改 Core 的 Windows PHPUnit 仍受 MAX_PATH 限制。本輪以一次性 u6 QA shim 取證後已還原 Core hash。 |
| P7 | 正式站 HTTPS／proxy、LDAP 登入、真實 cron 間隔未在正式環境驗證。 |
| Git | 產品修正已提交至三條開發分支。無主線合併、無正式 Tag。 |

## 7. 結論

**NOT READY FOR PRODUCTION DEPLOY／ENABLE。** Owner 已接受本包進入 **P7 人工安裝及實機驗收**。此授權不代表正式啟用驗收通過。整合開關維持預設 OFF。D16 真實 LDAP、D17、D19 由 Owner 於正式啟用前處理。P8 在正式站驗收通過後另行執行。
