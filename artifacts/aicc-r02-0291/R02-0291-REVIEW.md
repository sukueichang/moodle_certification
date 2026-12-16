# AICC 0.29.1 獨立審查

審查者未參與對應實作。初審後已修正刪除路徑 cache，並由同一審查者複核。

## 程式碼審查

- 初審：FAIL。`get_block_codes()` request cache 會讓同一請求的鎖定後重查沿用第一次結果。
- 複核：PASS。`get_block_codes()` 每次重新計算；列表 cache 只給講師列表顯示。統計、考場整併、ACL、schema、路由未改。PHP 7.2 通過。講師 Dashboard 卡片樣式回歸風險低。
- 殘留非阻擋項：`warm_block_codes()` 仍逐場呼叫既有 quiz／證書／總評 helper。與即時判定比對 17 場一致。

## 權限及刪除安全審查

- 初審：無 blocker；一項 major，即上述 cache 讓鎖定後重查失效。
- 複核：無 blocker／major／minor。隱藏按鈕不取代後端拒絕。管理者刪除入口維持。選單重整未新增權限。

## 全角色 Panel 審查

- PASS。總覽／個人／學員順序符合規格。顯示條件沿用既有 view／capability。空分類不輸出。合格考場不再於營運重複。Admin 營運與設定保留。
- 殘留非本批缺陷：`open_shell()` 仍把 `none` 對到學員選單。程式審查指出，僅審核、不具管理／講師／學員身分時，選單可能仍顯示合格考場，但 `venue_directory.php` 只允許學員、講師或管理者。本機 QA Approver 實際具管理身分，因此可開啟該頁。純審核帳號本機不存在，該既有差異 NOT VERIFIED。

## UI／UX 截圖審查

- PASS。審查範圍為指定實機截圖：Admin／講師卡片、我的開課新增場次、允許刪除與隱藏刪除的可見列、Admin／講師／學員選單、Admin 與講師手機選單。
- 審查未附入的畫面，由本機補測：講師 Dashboard 手機沒有新增場次；我的開課手機只有可刪場次顯示刪除，禁止刪除場次隱藏。學員手機選單 NOT VERIFIED。
- 未發現超出授權範圍的視覺缺陷。
