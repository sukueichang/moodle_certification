# P6 — 打包交付（講師帳號橋接）Round-2

> 日期：2026-12-16。狀態：**P6 Round-2 修正＋重測完成；NOT READY FOR PRODUCTION DEPLOY — 不授權 P7。**
> 範圍限制：**無**正式 Release Tag、**無**合併 `aicc/main`／Site A 主線、**無**正式部署／VM／正式 DB。
> ZIP 檔本身被 `.gitignore`（`*.zip`），**不入庫**；以下 SHA-256 為唯一對照依據。無任何密鑰／密碼入文件。
> 本包取代 Round-1：`0.13.0`／`0.27.1-AICC`／`0.1.1-AICC` **作廢**。

## 1. 交付物

位置（docs repo 本機，已 gitignore）：`dist/bridge/`

| # | 檔案 | 內含外掛 | 大小 (bytes) | SHA-256 |
|---|------|----------|-------------:|---------|
| 1 | `local_tm_certification_TM_0.13.1_2026121603.zip` | `local_tm_certification`（**TM Online Training 母站**線） | 277929 | `99A9037B7BE45D4D731376CF4B730A5710FB08E6EC83D9A04A4FD90C02CF4160` |
| 2 | `local_tm_certification_AICC_0.27.3_2026121604.zip` | `local_tm_certification`（**AICC** 線） | 4097599 | `130B11E0E6A5AF25C75EB088B8F1FF28B98061D941E08A97C356D1FDD0D2E071` |
| 3 | `auth_tm_instructor_0.1.2-AICC_2026121603.zip` | `auth_tm_instructor`（**僅 AICC**） | 20320 | `F6574EA65BD2DC9D1CD37E10CA3BBD17A7D33835FBEDA88BDF1FB3CCA0AF4BE0` |

> 上傳 Moodle 前，檔名中的 `_TM_…`／`_AICC_…` 只是辨識用；zip 內頂層資料夾是 `local_tm_certification`／`auth_tm_instructor`，Moodle 以此識別外掛，**勿解壓改名**。
> **兩個 `local_tm_certification` zip 同名外掛，絕不可裝錯站。** TM zip 只裝母站；AICC zip 只裝 AICC 站。

打包方式：`tar.exe -a -c -f <zip> -C <worktree> <plugin_dir>`；**未**使用 `Compress-Archive`／`ZipFile`。
驗證：三個 zip 含 `\` 的項目數 **= 0**；頂層唯一資料夾正確。

## 2. 版本與 Commit（Git 溯源；非 Tag）

| 元件 | Worktree | Branch | Commit（打包來源） | `version.php` |
|------|----------|--------|--------------------|---------------|
| TM `local_tm_certification` | `worktree-bridge-tm` | `feature/instructor-bridge-tm` | `ce419a873ce800eac8beca46dd110084d841e62e` | version `2026121603`／release `0.13.1`／requires `2020060900`／ALPHA |
| AICC `local_tm_certification` | `worktree-bridge-aicc` | `feature/instructor-bridge-aicc` | `2fecb483e478b6860d55e659a6db8de59404bcea` | version `2026121604`／release `0.27.3-AICC`／requires `2020060900`／ALPHA |
| `auth_tm_instructor` | `worktree-auth-tm-instructor` | `feature/auth-tm-instructor` | `0eb105e0b3c1100d95239ad7ee5e19dbdec14d77` | version `2026121603`／release `0.1.2-AICC`／requires `2020110900`／ALPHA |

TM 產品碼為 `611fded`（0.13.1）；`ce419a8` 僅測試夾具。auth 依賴 local ≥ `2026121603`；AICC `0.27.3`（`2026121604`）滿足。

## 3. 依賴與安裝順序

### 3.1 依賴

- `auth_tm_instructor` `$plugin->dependencies['local_tm_certification'] = 2026121603`。
- 現行正式 AICC `0.26.9-AICC` **不滿足** → 先升 local，否則 Moodle 拒絕安裝 auth。
- `auth_tm_instructor` **不得**安裝於 TM 母站。
- 正式站基準：Moodle 3.10.4／PHP 7.2.24／MariaDB 10.3.28；橋接必須 **HTTPS**。
- 正式 cron **必須每分鐘**（Username CSV 殘留視窗上限）。

### 3.2 安裝順序（僅供未來 P7；目前不授權）

0. 兩站完整備份；確認現行版本：TM `0.12.12`、AICC `0.26.9-AICC`。
1. **TM**：zip #1 → `0.13.1`。
2. **AICC**：zip #2 → `0.27.3-AICC`。**此步完成前不得裝 auth。**
3. **AICC**：zip #3 → `0.1.2-AICC`；啟用 **TM instructor account**。
4. 設定橋接（整合總開關預設 OFF；密鑰只在後台輸入）：TM `peer_wwwroot`／`shared_secret`／`roles_instruct`；AICC `bridge_peer_url`／`bridge_secret`／`bridge_instructor_roleid`；AICC `auth` 允許 `manual,tm_instructor`。角色以設定指定。
5. 兩站連線測試＋握手後再開啟整合開關。
6. 回滾：先關整合開關；外掛降版須還原備份，**勿**手動刪表。

## 4. 第一輪殘留處理（Round-2）

| 項 | 結果 |
|----|------|
| 掛站改密 R1～R4 | **產品化**（TM `password_control`；執行期 AICC 掛站時 TM 自改／忘記／Admin／CLI 改密成功、對 AICC 0 次連線、佇列無密碼）。見 `P6_ROUND2_TEST_RESULTS.md` 項目 5。 |
| Username CSV 殘留 | **緩解、非字面符合**：AICC CSV 只更名同一請求還原；其餘 raw 寫入 ≤1 分鐘（cron `*/1`）。實測 TM CSV 55.5 s、TM raw 17.2 s、AICC raw 46.6 s。不改 Core 無法再縮到 0。 |
| LDAP／SAML2 | **範圍已界定、待 Owner 核准**：TM 75＝manual 50／email 19／ldap 6／saml2 0。見 `LDAP_SAML2_SCOPE.md`。LDAP 執行期 QA 無目錄 → N/A，留 P7。 |
| 執行期矩陣 | Round-2 初測 FAIL 1（F-P6D-1）。修正後重測 2.6／4.1b **PASS**。 |
| PHPUnit | TM 夾具修正後 32 PASS／0 FAIL／1 skip。未改 Windows Core 仍因 MAX_PATH **BLOCKED**；實測以一次性 QA shim 取得後已還原。 |

## 5. 殘留（故仍 NOT READY）

| ID | 殘留 |
|----|------|
| C1 | Username「禁止變更」仍非寫入前禁止；CSV 只更名無事件，靠 1 分鐘對帳。 |
| T3 | LDAP 範圍建議待 Owner 核准；P7 需真實 LDAP 測試帳號。 |
| R7 | 角色不對稱 3 人（170／237／297）啟用前確認。 |
| R-3.6 | 橋接 OFF 後**既有** WS token 仍有效；關閉時是否自動撤銷待 Owner 決策。 |
| R-PU | 未改 Core 的 Windows PHPUnit 仍受 MAX_PATH 限制。 |
| P7 | 正式站 HTTPS／proxy、LDAP 登入、真實 cron 間隔未在正式環境驗證。 |

## 6. 結論

**NOT READY FOR PRODUCTION DEPLOY。** 三個 zip 僅供 Owner 審閱 Round-2；P7 須另行授權。P8 在正式站驗收通過後另行執行。
