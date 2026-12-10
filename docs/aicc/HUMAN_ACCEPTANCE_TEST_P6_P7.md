# Human Acceptance Test — P6＋P7 RC（Owner 最終驗收）

版本目標：`0.18.0-AICC`。測站升級後執行；全部勾選後才授權合併 `aicc/main`／正式 Tag。

## A. 升級與設定保留

- [ ] 從 `0.17.1-AICC`（或前一測站版）升級至 `0.18.0-AICC` 成功
- [ ] 既有 dashboard／roles／notify／coursemap／appearance／account_query 設定值保留
- [ ] 外掛仍標示 AICC；非正式檢定站

## B. 設定中心（U24–U29）

- [ ] Sidebar 可見「設定中心」與 Appearance／Dashboard／Course map／Roles／Notify／About
- [ ] `settings_center.php` 卡片可開 AICC 與 Moodle native
- [ ] U24–U27：AICC 儲存後，Moodle native 同頁顯示相同值；反向亦然
- [ ] U26 高風險角色對應有說明；儲存需 site:config
- [ ] U28 顯示正確 release／version
- [ ] U29：Moodle 左欄／管理樹「檢定管理」仍在；結構未破壞
- [ ] Appearance 在 shell 內可用；返回設定中心連結（site:config）可用

## C. 全站一致性（抽樣）

- [ ] Admin：sessions／review／venues／settings_center
- [ ] 審核：review／roster（權限正確）
- [ ] 講師：apply／practical／rollcall（權限正確）
- [ ] 學員：dashboard／certificates／result
- [ ] Sidebar／Header／DS 一致；無方框圖示（P4）
- [ ] U22 帳號查詢可開啟（P5 Hotfix 未復發）

## D. 元件與 RWD

- [ ] 表單／表格／confirm／stepper 抽樣正常
- [ ] 桌面／平板／手機主要頁面可操作
- [ ] 字體對比可讀；en／zh_tw 字串無缺 key

## E. 業務與安全

- [ ] 報名／成績／證書／帳號查詢主流程未壞
- [ ] 公開查詢隱私 ack／CAPTCHA／rate 行為未退化
- [ ] 未改 Theme／Moodle 核心

## 簽署

| 項目 | 內容 |
|------|------|
| Owner | |
| 日期 | |
| 結果 | □ 通過　□ 有條件通過（註記）　□ 退回 |
