# P8 結案 — TM Online Training × AICC 講師帳號整合

> 日期：2026-12-16。  
> Owner 正式核准目前版本結案，並核准維持兩站橋接現有啟用狀態。  
> 本文件區分 **實機驗收通過** 與 **Owner 風險接受**。不得把兩者寫成「所有測試均已通過」。  
> 本輪未新增功能、未改產品程式、未追加測試、未操作 VM、未重新部署、未修改正式站設定、未重打正式安裝包。

## 1. 正式版本

| 產品線 | 外掛 | 版本 | version.php | 已驗收產品 commit | 產品分支 | 隔離主線 |
|--------|------|------|-------------|-------------------|----------|----------|
| TM Online Training | `local_tm_certification` | `0.13.2` | `2026121605` | `b4517b2735a691b56da4bddea4593498c872e1d6` | `feature/instructor-bridge-tm` | `site-a/main` |
| AICC | `local_tm_certification` | `0.27.5-AICC` | `2026121606` | `ea2659436dfdf8e0471963e550db81e4082df728` | `feature/instructor-bridge-aicc` | `aicc/main` |
| AICC Authentication Plugin | `auth_tm_instructor` | `0.1.2-AICC` | `2026121603` | `55a87fcbc1215f2eec4307444e981bdf1a841d76` | `feature/auth-tm-instructor` | `auth/main` |

三條產品線互不合併。`master` 不是母站基準。`auth/main` 上的 `local_tm_certification` 副本不是 AICC 正式安裝來源；AICC 本體只從 `aicc/main`／AICC 正式 ZIP 安裝。`auth_tm_instructor` 只裝 AICC，不安裝 TM。

文件主線：`docs/p1-instructor-integration-spec`。規格真理：`FINAL_APPROVED_SPEC.md`。

正式 Tag（annotated）：

| Tag | 指向 |
|-----|------|
| `site-a-v0.13.2` | TM 結案後的 `site-a/main` |
| `aicc-v0.27.5` | AICC 結案後的 `aicc/main` |
| `auth-tm-instructor-v0.1.2` | auth 結案後的 `auth/main` |

Tag 名稱與合併 commit 以本檔後續「Git 結果」節及 FEATURE_LOG 結案條為準。產品程式 SHA 以上表已驗收 commit 為準；結案文件 commit 不改變產品程式。

## 2. 正式安裝包

ZIP 不入 Git。正式包內容未重打、未修改。Windows 核對：zip 內檔案 SHA-256 與對應 worktree 已驗收產品檔 84／187／9 全部一致；反斜線路徑 0。Git blob 若因 `core.autocrlf=true` 為 LF，與 Windows 工作樹／ZIP 的 CRLF 不同，不代表安裝包被改過。

### 2.1 AICC 正式交付目錄

`C:\Users\waylon.su\Desktop\tm_course_registration\Moodle certification plugin\dist\release\aicc-0.27.5-AICC\`

| 檔案 | 大小 (bytes) | SHA-256 |
|------|-------------:|---------|
| `local_tm_certification_AICC_0.27.5_2026121606.zip` | 4102134 | `9F21DE0EDF84E0F92704C511127AABAD5BADE6DBEC6A49FF2D14BFFC33EDE706` |
| `auth_tm_instructor_0.1.2-AICC_2026121603.zip` | 20992 | `7CFB5613750F52A182CBDD0B18379EEC8C98045500C2ED22DF6F809950FAF1E8` |

### 2.2 TM 正式交付目錄

`C:\Users\waylon.su\Desktop\tm_course_registration\Moodle certification plugin\dist\release\tm-0.13.2\`

| 檔案 | 大小 (bytes) | SHA-256 |
|------|-------------:|---------|
| `local_tm_certification_TM_0.13.2_2026121605.zip` | 288489 | `911064EB67E0E43DB15517523FBEDFC4F2558338A4E61AA05F2403FA08605609` |

原路徑 `dist\bridge\local_tm_certification_TM_0.13.2_2026121605.zip` 一併保留。兩個 `local_tm_certification` ZIP 外掛同名，TM 包只裝母站，AICC 包只裝 AICC。

歷史 AICC 安裝包可由 Git 中對應 `version.php` release 的 commit，在 Windows 以 `tar.exe` 重建。重建 ZIP 的檔案時間戳可能使 SHA-256 與舊包不同；外掛檔內容以該 commit 為準。

P8 清理：在正式包已複製且 SHA-256 不變後，刪除 20 個可依 Git 重建或已由正式目錄取代的舊版／重複 AICC ZIP，合計 72,430,192 bytes。Git 歷史、Tag、原始碼與文件未刪。

無法由 Git 確認重建來源、因此保留不刪的 AICC ZIP：

- `dist\bridge\local_tm_certification_AICC_0.27.4_2026121605.zip`（release `0.27.4-AICC` 未出現在任何已掃描的 `version.php` commit）
- `dist\aicc\local_tm_certification_AICC_Login-Rollback.zip`（release `0.20.0-AICC-rollback` 未出現在任何已掃描的 `version.php` commit）

## 3. 實機驗收通過

以下只記錄 Owner 於 P7 回報或截圖可確認的結果。未逐項回報的細項不列入本節。

| 項目 | 紀錄 |
|------|------|
| 安裝 | Owner 回報 TM 外掛與 AICC 兩個外掛已安裝。AICC local 版本確認 `0.27.5-AICC (2026121606)`。 |
| 啟用前橋接 OFF | 截圖確認 TM 未勾選、AICC 本站未啟用。 |
| 連線測試 | TM 與 AICC 皆成功。先測試，後啟用。 |
| 受控啟用 | AICC 顯示雙方皆已開啟；TM 已儲存啟用。 |
| 4.1 manual／email 帳密登入 | Owner 回報成功。 |
| 4.2 錯誤密碼 | Owner 回報此段測試 OK。 |
| 4.3 SSO | Owner 回報成功：先登入 TM，再於 AICC 按講師登入，立即進入。 |
| 4.4 AICC 改密 | Owner 回報成功。 |
| 4.5 TM 原生改密 | Owner 回報成功。 |
| 4.6 忘記密碼 | Owner 回報成功。 |
| D17 決定 | uid 170／237／297 排除。Owner：admin 管理帳號，非正式講師。 |

HTTPS peer URL 於連線測試截圖中成立。這不是完整 proxy 驗收。

## 4. Owner 風險接受

Owner 2026-12-16 最終決策：D15～D19 剩餘未驗證項目及已知技術限制全部接受，不再作為本次收版阻擋。未實際測試的項目保留原始紀錄，標記為 **Owner 風險接受**，不改寫成測試 PASS。

| 項目 | 原始狀態 | 結案標記 |
|------|----------|----------|
| 4.1 `not cached` | 未單獨回報 | Owner 風險接受 |
| 4.2 無本機備援 | 未單獨回報 | Owner 風險接受 |
| 4.3 Ticket 重放 | 未單獨回報 | Owner 風險接受 |
| 4.4 舊密失效 | 未逐項回報 | Owner 風險接受 |
| 4.5 AICC 以 TM 最新密驗證 | 未逐項回報 | Owner 風險接受 |
| 4.6 公開回應不洩漏帳號 | 未逐項回報 | Owner 風險接受 |
| 4.7 D15 AICC 不可達時 TM 改密 | 待填 | Owner 風險接受 |
| 4.8 D15 TM 不可達時 AICC 改密拒絕 | 待填 | Owner 風險接受 |
| LDAP 5.1～5.6 | 待實機驗證 | 保留待驗證；Owner 風險接受；不得改寫為 PASS 或 N/A |
| saml2 使用者未受影響抽查 | 待填 | Owner 風險接受 |
| D17 排除後帳號／角色／橋接拒絕檢查 | 決定已記錄，實機檢查未回報 | Owner 風險接受 |
| D18 cron 每分鐘、還原秒數、停止可追蹤、失敗不覆蓋 | 待填 | Owner 風險接受。已知限制仍在：Username 為事後還原，不是寫入前禁止；cron 每分鐘不是絕對時限保證。 |
| D19 | Owner 未選案 A／案 B | Owner 決定維持目前正式站 Web Service 設定，不恢復 Token 撤銷開發。相關風險由 Owner 接受。檢查未執行。 |
| 備份、zip SHA 由 Owner 核對、`auth_enabled`、日誌無敏感資料 | 待填 | Owner 風險接受 |
| GM 本機 A 節 | 待填 | 不代填 PASS。本次結案依 Owner 決策，不把 A 節改寫為 GM 簽核通過。 |

Owner 決策第 7 點正式修訂先前 SOP 的強制結案閘門：上述剩餘項不再阻擋本次收版。此修訂不把未測項改成已測通過。

## 5. 啟用狀態

Owner 正式核准維持現有啟用狀態，不需要關閉兩站橋接。Agent 未操作正式站，也未改橋接開關或 Web Service 設定。

後續實際使用問題另開新 Issue。

## 6. 新 Agent 接手

1. 讀 `AGENTS.md`。
2. 讀本檔、`FINAL_APPROVED_SPEC.md`、`LDAP_SAML2_SCOPE.md`、`GO_LIVE_CHECKLIST.md`、`P7_OWNER_MIN_SOP.md`。
3. 安裝包只使用第 2 節正式目錄與 SHA-256。
4. 密碼權威在 TM。AICC 講師驗證經 `auth_tm_instructor` 委派 TM。SSO 為 TM 簽票、AICC 兌換、jti 單次使用。
5. 安裝包有三個，且 TM／AICC 的 `local_tm_certification` 不可裝錯站。
6. mig_map 不能代表全體講師；授權來源是 TM 系統講師角色。
7. 正式版號基準是第 1 節三個版本，不是 `master` 的 0.1.1，也不是結案前的 TM `0.12.12`／AICC `0.26.9-AICC`。
8. LDAP 登入／SSO／欄位鎖定仍保留待實機驗證紀錄。LDAP 改密不在橋接範圍。
9. 三條產品主線：`site-a/main`、`aicc/main`、`auth/main`。文件在 `docs/p1-instructor-integration-spec`。
10. Windows 重建安裝包只用 `tar.exe`。不要提交 ZIP。

## 7. Git 結果

| 項目 | 結果 |
|------|------|
| Docs PR | https://github.com/sukueichang/moodle_certification/pull/9 → `docs/main` merge `d81ad74f7d24f721ae103ac9fb055484392868a5` |
| TM PR | https://github.com/sukueichang/moodle_certification/pull/10 → `site-a/main` merge `5dfd3c6e8f3a88c928c989b27437a14736fc94b4` |
| AICC PR | https://github.com/sukueichang/moodle_certification/pull/11 → `aicc/main` merge `8ea8f783c9b705beef565f86edb25083e00d8588` |
| Auth PR | https://github.com/sukueichang/moodle_certification/pull/12 → `auth/main` merge `c58284ef5fe457a3dec6c02c6210b90a8e3e5df1` |
| Tag `site-a-v0.13.2` | annotated，指向 `5dfd3c6e8f3a88c928c989b27437a14736fc94b4` |
| Tag `aicc-v0.27.5` | annotated，指向 `8ea8f783c9b705beef565f86edb25083e00d8588` |
| Tag `auth-tm-instructor-v0.1.2` | annotated，指向 `c58284ef5fe457a3dec6c02c6210b90a8e3e5df1` |

合併後產品樹已核對：
- `site-a/main` 的 `local_tm_certification` 與 `b4517b2` 無差異，release `0.13.2`。
- `aicc/main` 的 `local_tm_certification` 與 `ea26594` 無差異，release `0.27.5-AICC`。
- `auth/main` 的 `auth_tm_instructor` 與 `55a87fc` 無差異，release `0.1.2-AICC`。
- `aicc/main` 與 `site-a/main` 不含 `auth_tm_instructor`。
- `auth/main` 內的 `local_tm_certification` 仍為 `0.26.9-AICC` 副本，不是 AICC 正式安裝來源。

AICC 合併時 `docs/FEATURE_LOG.md` 有衝突，已保留 `aicc/main` 既有 0.26.9 結案紀錄，並加上本版結案條。產品程式未改。
