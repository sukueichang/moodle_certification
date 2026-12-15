# 後續開發計畫 P2～P8（僅計畫，未授權實作）

| 階段 | 內容 | 主要相依 |
|------|------|----------|
| **P2** | TM `local_tm_certification`：bridge API、pending 佇列、SSO 簽票、role／suspend 事件、設定／握手、S3 observer | 規格定案；建議已有正式盤點草稿 |
| **P3** | AICC `local_tm_certification`＋`auth_tm_instructor`：登入分流、SSO 兌換、provision、個資解鎖、忘記密碼、同步日誌、task | P2 契約穩定；auth 依賴 local 版號 |
| **P4** | 雙站整合測試：密碼／個資／SSO／異常／Cron／安全 | P2＋P3 測站部署 |
| **P5** | UI／文案／彈窗／多語系（en＋zh_tw）驗收 | P4 功能穩定 |
| **P6** | 版號、dependencies、`tar.exe` ZIP、Tag、INSTALL／ROLLBACK | P5 通過 |
| **P7** | Owner 人工安裝正式站＋驗收矩陣 | P6 交付物 |
| **P8** | Repo 文件齊套；**全新 Agent** 僅依 Repo 交接審查 | P7 通過 |

**順序理由：** 母站先提供權威 API（P2），AICC auth 才能真實驗密（P3）；不可先合併分支。  

**可調整：** 若盤點嚴重衝突，插入「配對清理」再 P3 首次登入。  
