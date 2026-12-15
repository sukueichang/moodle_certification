# 完整驗收矩陣（P2+ 使用）

基底：[`../p0-instructor-integration/P0-Test-Matrix.md`](../p0-instructor-integration/P0-Test-Matrix.md) A～K。  
以下為 D1～D14 增量（實作後填 PASS／FAIL）。

| ID | 案例 | 預期 |
|----|------|------|
| S3-1 | AICC 掛時 TM 改姓名 | TM 成功；pending；恢復後 AICC 一致 |
| S3-2 | 待同步時 AICC 改同欄 | 拒絕 |
| S3-3 | TM 連續改同欄 | 補同步後為最後值 |
| S3-4 | Admin CSV 改 Email | 同 S3；唯一性衝突 dead_letter |
| S3-5 | 密碼在 AICC 掛時 | **拒絕**（不進佇列） |
| D8-1 | 撤講師但具學員身分 | 講師權消失；不強制登出整站 |
| D8-2 | 停用 | 整合登入與 session 阻斷 |
| D2-1 | POST index／token 用本機密 | 失敗 |
| D2-2 | auth 改密更新 TM | 兩站用新密；AICC not cached |
| D3-1 | 啟用後舊 AICC 本機密 | 不可登入 |
| D13-1 | Email 撞學生 | conflict；不建帳 |
| SW-1 | 單一開關停用 | 保留關聯；不恢復舊本機密 |
| UI-1 | 登入彈窗文案含 TM Online Training | 每次成功登入一次 |

回歸：學生、LDAP、母站課程／檢定、AICC 場次／教材。  
