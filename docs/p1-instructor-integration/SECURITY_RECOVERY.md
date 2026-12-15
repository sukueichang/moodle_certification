# 安全與回復策略（P1-7）

| 主題 | 要點 |
|------|------|
| 傳輸 | 僅 HTTPS；HMAC＋timestamp＋nonce；return URL 白名單 |
| Ticket | 短效、一次性、綁用途與使用者 |
| 枚舉 | 忘記密碼／登入失敗泛用文案 |
| 頻率 | 驗密／SSO／重設速率限制（local） |
| 日誌 | 無密碼／hash／ticket／secret |
| 冪等 | opid；狀態機防重放重跑 |
| 安裝 | dependencies；缺 local 則 auth 不啟用整合 |
| 停用 | 保留 idlink；**不**恢復舊本機有效密碼 |
| 升級失敗 | 半安裝時開關保持關；rollback ZIP／版號 SOP |
| 密碼初始化後回復 | 只能母站重設或 Admin 重設權威密碼；禁止「開回 AICC 舊 hash」 |

詳見 AUTH／SYNC／ARCHITECTURE。  
