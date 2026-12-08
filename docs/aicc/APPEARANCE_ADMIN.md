# AICC 外觀與設計系統後台（Phase 2）

| 欄位 | 內容 |
|------|------|
| 路徑 | `/local/tm_certification/admin/appearance.php` |
| 權限 | `local/tm_certification:manage` 或 `moodle/site:config` |
| 儲存 | plugin config `appearance_settings`（JSON）＋`appearance_settings_prev`（復原快照） |

## Admin 可調項目

- 字體族：中文／英文／大型數字／等寬
- 字級、字重（body／bold）
- 主色、輔色、框架、工作區、正文、次要文字色
- Sidebar 寬度、預設收合
- 內容最大寬度（0＝自適應）
- 圓角、陰影、資訊密度
- 動畫開關與轉場 ms
- Logo／品牌文案：品牌標、副標、眉題（Logo data URL 預留欄位，本輪以文案為主）

## 操作

| 動作 | 行為 |
|------|------|
| 即時預覽 | 表單 input/change → 預覽區 CSS 變數（不寫庫） |
| 確認套用 | 驗證→寫入 JSON→備份舊值到 prev |
| 恢復原廠 | defaults()；舊值進 prev |
| 復原上一次 | prev ↔ current 交換式還原 |
| 非法值 | sanitize 回退安全預設；拒絕任意 CSS／腳本注入 |

## 非本頁範圍

角色權限、課程對應、通知、公開查詢安全機制 — 仍在既有 settings／account_query。

## 驗證方式

以 Dashboard 三種角色視圖（manage／instruct／examinee）開啟首頁嵌入或完整儀表板，確認 tokens 套用。
