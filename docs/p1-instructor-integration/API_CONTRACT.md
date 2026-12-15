# Bridge API 契約（實作鎖定）

| 狀態 | **LOCKED for P2–P6**（2026-12-15 Owner 授權開發） |
|------|--------------------------------------------------|
| 語意 | 不得變更業務語意；欄位名可微調但須雙站同步 |
| 規格 | `FINAL_APPROVED_SPEC.md` D1–D14 |

---

## 傳輸與安全

- HTTPS + JSON UTF-8  
- HMAC-SHA256（`shared_secret`）+ timestamp 窗 + nonce  
- 每筆寫入／SSO：`opid`（UUID）  
- Headers：`X-TM-Timestamp`, `X-TM-Nonce`, `X-TM-Signature`, `X-TM-Opid`  
- **禁止** log／回應：password、hash、ticket 明文、secret  
- 機器錯誤碼：`peer_disabled`, `auth_fail`, `conflict`, `uncertain`, `rate_limited`, `validation`, `auth_unsupported_password`

---

## 端點（`local/tm_certification/bridge/v1/...`）

| 方法 | 路徑 | 方向 | 用途 |
|------|------|------|------|
| GET/POST | `health` | 雙向 | 開關、外掛版號、時間 |
| POST | `password/verify` | AICC→TM | 依 `user.auth` 委派驗密 |
| POST | `password/update` | AICC→TM | 改密；禁止佇列 |
| POST | `profile/get` | 雙向 | firstname/lastname/email + field versions |
| POST | `profile/update` | 雙向 | 寫三欄；即時；失敗可進 S3 pending（僅 TM→AICC 個資） |
| POST | `sso/ticket` | 瀏覽器+TM session | 短效一次性票 |
| POST | `sso/redeem` | AICC server | 兌換建／連帳（單次 jti） |
| POST | `entitlement` | AICC→TM | 系統講師角色／停用／刪除 |
| POST | `link/register` | AICC→TM | 建／連帳後登記 aicc_userid（TM 0.13.0 已實作） |
| POST | `handshake` | 雙向 | 單一開關合意 |

**URL 形狀（TM 0.13.0）：** `local/tm_certification/bridge/v1/index.php?route=<route>`（建議 query；詳見 TM 分支 `docs/BRIDGE_TM_WIRE_PROTOCOL.md`）。
---

## 資料模型（最小）

| 表（名 ≤28） | 用途 |
|--------------|------|
| `local_tm_cert_idlink` | parent_userid ↔ aicc_userid, status, username_at_link, link_source |
| `local_tm_cert_bridge_pend` | S3 pending（個資欄位 only；無密碼） |
| `local_tm_cert_bridge_opid` | opid 冪等結果快取（短 TTL） |

種子：核驗後 mig_map user；Stage-2：78 人身分可對；系統講師以母站 `roles_instruct`＠system 為準；170／237／297 角色不對稱＝啟用前確認，不自動授 AICC 講師權。

---

## 元件邊界

| 元件 | 分支基準 | 得改 | 不得 |
|------|----------|------|------|
| TM `local_tm_certification` | `149a453`／0.12.12 | bridge API、pending、SSO 簽、settings、observer | 合併 aicc；改 Core |
| AICC `local_tm_certification` | `95bba0f`／0.26.9-AICC | 登入分流、redeem、provision、個資 UI、日誌、task | 合併 site-a；本機有效備援密 |
| `auth_tm_instructor` | 隨 AICC 線 | auth API 薄封裝 → local service | 獨立 REST／第二套金鑰 UI |

相依：`auth_tm_instructor` → `local_tm_certification`（AICC）；反向禁止。

---

## 硬性禁止（加速亦不可破）

- 密碼進 S3／延後佇列  
- Username 任意變更（僅寫入後還原＋阻擋策略）  
- AICC 恢復本機有效備援密碼  
- 改 Moodle Core／Theme  
- 未解決必要安全問題即宣稱可正式部署  
