# R04 母子站帳號 API 盤點

基準：AICC `feature/aicc-instructor-lifecycle`、本機 QA AICC 與 `D:\aicc-moodle-qa\p4\tm` 母站外掛。未改母站正式版本。

## 現況能力

AICC 呼叫母站的既有路由：

| 路由 | 用途 | 能否支援 R04 |
|------|------|----------------|
| `health` / `handshake` | 連線與開關 | 只能判斷母站是否可連線 |
| `password/verify` | 已知帳號驗密 | 需要密碼；失敗不區分帳號不存在。不可當名冊比對 |
| `password/update` | 改密 | 不能查帳或建帳 |
| `profile/get` / `profile/update` | 已知 `parent_userid` 的姓名與 email | 不能用報名 email 反查 |
| `entitlement` | 已知 `parent_userid` 或 `username` | 母站 `find_user` 不接受 email。名冊匯入以 email 為鍵 |
| `link/register` | 已具母站講師資格者登記 AICC userid | 不能建立母站帳號 |
| `sso/ticket` / `sso/redeem` | 使用者已登入母站後建／連 AICC | 名冊預覽沒有母站 session，也沒有 ticket |

AICC 端既有 `link_manager::resolve()` 與 `service::provision()` 都要先有已驗證的 `parent_userid`。SSO 或驗密成功後才能建／連 AICC 帳號。

講師認證名冊目前只查 AICC email，無帳號則在 AICC 建帳。這不是母子站四格比對。

## 對 Owner 四格的缺口

| AICC | 母站 | 需要的能力 | 現況 |
|------|------|------------|------|
| 存在 | 存在 | 依 email 確認兩邊帳號並核對同步關係 | 無 email 查詢。只能在已有 `idlink` 時用 `parent_userid` 查 entitlement |
| 不存在 | 存在 | 依母站帳號建立 AICC，並沿用母站帳密權威 | 沒有母站 profile，就沒有可信的 `parent_userid`。不能從 email 建立整合帳號 |
| 存在 | 不存在 | 保留 AICC，安全建立母站對應帳號 | 母站沒有建帳路由 |
| 不存在 | 不存在 | 兩邊建帳，使用既有預設密碼 | 可在 AICC 建帳。不能在母站建帳 |

衝突偵測也做不到：沒有母站 email／username／姓名可比對。

## 必要母站變更（尚未授權，未實作）

若要完成 R04，母站 `local_tm_certification` bridge 至少需要：

1. `account/lookup`：HMAC 機器呼叫，以 email 查帳。回傳存在與否、`parent_userid`、username、姓名、email、停用狀態、既有 `aicc_userid`。不回傳密碼或 hash。查無帳號不可與驗證失敗混用同一模糊錯誤，否則預覽無法區分「不存在」與「衝突」。
2. `account/create`：僅在母站不存在時建立對應帳號。username／email 衝突時回 `conflict`，不覆蓋既有帳號、密碼、角色或 SSO 身分。母站維持密碼權威。
3. 可選：`account/profile` 以 lookup 結果提供建 AICC 所需的非機密欄位。

影響範圍：

- 只動母站外掛 bridge 與對應 AICC client。不改 Moodle Core。
- 需雙站同步契約、opid、衝突碼與正式環境密鑰設定。
- 正式站啟用前要 Owner 驗收。本輪不得自行修改母站正式版本。

## 本輪 AICC 處理

現有 API 不足，且補齊需要母站外掛修改與跨產品線開發。依 Owner 指示，先回報必要變更與影響範圍。

因此本輪：

- 不假裝預覽已完成母站比對
- 不在確認匯入時建立母站帳號
- 不因本機 QA 未接正式母站，就把現行 AICC 講師認證名冊整批停用
- 不修改母站外掛、auth 線或正式環境設定

母站 API 補齊並經 Owner 授權後，才能做預覽比對、連線失敗禁匯、確認前重查。
