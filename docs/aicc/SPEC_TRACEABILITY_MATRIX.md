# AICC P1 規格追蹤矩陣

狀態：`TODO` → `IN_PROGRESS` → `IMPLEMENTED` → `VERIFIED`／`BLOCKED`／`DECISION_NEEDED`

| Spec | 主題 | 決策 | Phase | 狀態 | 實作錨點 | 備註 |
|------|------|------|-------|------|----------|------|
| #3 | 身分證儲存 | A 原生自訂欄位 | C1 | IMPLEMENTED | `tmnationalid` + `national_id_manager` | 待測站 VERIFIED |
| #4 | 必填規則 | C 全選填 | C1 | IMPLEMENTED | 空白允許 | 待測站 VERIFIED |
| #5 | 驗證／唯一 | C | C1 | IMPLEMENTED | 格式＋檢查碼＋uniq 表 | CLI 校驗通過 |
| #6 | 管理權限 | B | C1 | IMPLEMENTED | Admin 全；講師限場次名冊 | 待測站 VERIFIED |
| #7 | 可見性 | B | C1 | IMPLEMENTED | Admin 全文；講師／本人遮蔽；其餘隱藏 | 欄位鎖定隱藏 |
| #8 | 異動紀錄 | C | C1 | IMPLEMENTED | `local_tm_cert_nidaudit` | 僅遮蔽值 |
| #24 | 補登工具 | C | C2 | IN_PROGRESS | Admin Excel／CSV | 講師範本已加選填欄 |
| #25 | 比對方式 | B | C2 | IN_PROGRESS | Email 優先／姓名完全相同 | 多筆人工；不自動建帳 |
| #26 | 異常處理 | C | C2 | IN_PROGRESS | 部分成功＋匯出 | 確認前重驗 |
| #27 | 缺漏統計 | C | C2 | IN_PROGRESS | 角色複選；去重 | 與公開查詢角色獨立 |
| #1/#2 | 帳號查詢 | Owner | C3 | IMPLEMENTED | 公開 API | **預設關閉**；待適法審查 |
| #9 | 可查詢角色 | C | C3/C4 | IMPLEMENTED | Admin 複選 | 未設＝不公開 |
| #10 | 證書資訊 | B | C3 | IMPLEMENTED | 僅 issued | 無編號／下載 |
| #21 | 帳號狀態 | B | C3 | IMPLEMENTED | active+suspended | 排除未確認／已刪；停用禁復原 |
| #11 | 忘記密碼限制 | A | C3 | IMPLEMENTED | 原生機制 | 不加外掛頻率限制 |
| #19 | 寄送後流程 | A | C3 | IMPLEMENTED | 受理狀態 API | 不自建第二套 |
| #12 | CAPTCHA 開關 | D | C4 | IMPLEMENTED | Admin 可關 | 關不影響頻率 |
| #13 | 頻率限制 | B | C4 | IMPLEMENTED | IP／分／時 | 不可關；getremoteaddr |
| #14 | 查詢紀錄 | B | C4 | IMPLEMENTED | 遮蔽查詢內容 | 僅 Admin |
| #15 | 保存期限 | D | C4 | IN_PROGRESS | 全站日誌政策 | 待測站驗證清理排程 |
| #16 | 功能開關 | C | C4 | IMPLEMENTED | 總／Email／NID | 公開個資預設關 |
| #17 | 後台位置 | A | C4 | IMPLEMENTED | 帳號查詢管理 | 延續 admin_menu |
| #18 | CAPTCHA 實作 | A | C4 | IMPLEMENTED | 站內圖形 | 無第三方 |
| API | Interface Contract | — | C5 | IMPLEMENTED | `docs/aicc/API_INTERFACE_CONTRACT.md` | 待 Grok → Approved |
| 隔離 | §13 AICC | — | C0 | IMPLEMENTED | `aicc/main`＋`dist/aicc` | 優先於一般發布 SOP |

## 安全待決策（公開個資查詢）

| ID | 議題 | 現況 |
|----|------|------|
| SEC-1 | 未登入以完整身分證／部分 Email 查完整姓名＋Email＋證書 | **預設關閉**；不得以 CAPTCHA／IP 限制取代身分驗證 |
| SEC-2 | 適法性／必要性／資料保護審查 | Owner／法遵；通過前不得啟用 |
| SEC-3 | 誤部署防護（ZIP 檔名 ≠ 技術鎖） | 評估站台識別／設定指紋 |

## Phase 對照

- **C0** 盤點／矩陣／隔離 — done
- **C1–C5** 實作完成（待測站 VERIFIED）
- **C6** 完整工程／安全驗收 — 待 AICC 測試站安裝
- **C7** 草稿 ZIP 已產出於 `dist/aicc/`
- **C8** 與 Grok 前後端整合 — 待 Contract Approved
