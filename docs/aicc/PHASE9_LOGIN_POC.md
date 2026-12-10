# Phase 9 — Login PoC（Moodle 3.10.4／PHP 7.2.24）

## 結論

| 項目 | 結果 |
|------|------|
| 外掛內自訂登入頁 |可行：`/local/tm_certification/login.php` |
| 不改核心／Theme 檔 |可行：僅 `set_config('alternateloginurl', …)` |
| 密碼驗證 |可行：呼叫核心 `authenticate_user_login($user,$pass,false,$errorcode,$logintoken)`，不自寫驗證 |
| Login Token（CSRF） | Moodle ≥3.7：`\core\session\manager::get_login_token()`；表單必須送回同一 token |
| 失敗鎖定／auth 外掛鏈 | 由 `authenticate_user_login` 保留 |
| 導向迴圈防護 | 啟用前備份舊 `alternateloginurl`；關閉／CLI 還原；`wantsurl` 若指向自訂登入則清空（對齊核心行為） |
| 預設行為 | **不啟用**；測站／正式皆不自動接管 |
| PHP 7.2 | 避免 typed properties／arrow functions／trailing commas in call（本實作遵守） |

## 建議表單流

1. Guest 開 `login.php`（或經 `alternateloginurl` 導入）。  
2. 顯示自訂 UI；`logintoken` 隱藏欄。  
3. POST 回 **本頁** → `authenticate_user_login` → 成功 `complete_user_login` → redirect `$SESSION->wantsurl` 或 `/`。  
4. 失敗：顯示核心 errorcode 對應訊息，**換新 logintoken**。  
5. 帳號查詢／CAPTCHA／忘記密碼：既有 `api/v1/*`（契約 v1.0.0），不重做後端。

## 明確不做

- 修改 `login/index.php` 或 Theme `login.php` 檔案  
- 自建密碼雜湊／寄信引擎  
- 預設寫入正式站 `alternateloginurl`
