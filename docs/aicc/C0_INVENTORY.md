# C0 盤點 — AICC P1 帳號／身分證

目標環境：Moodle **3.10.4**／PHP **7.2.24**／MariaDB **10.3.28**。禁止 PHP 7.4+ 語法與不支援的 Moodle API。

## 1. Repository 現況

| 項目 | 現況 |
|------|------|
| Remote | `https://github.com/sukueichang/moodle_certification.git` |
| AICC 工作分支 | `feature/aicc-p1-account-management` |
| 外掛路徑 | `local_tm_certification/` |
| 相容 `requires` | `2020060900`（Moodle 3.9+） |
| 既有測試 | `tools/enrol_sync_plan_test.php`（決策單元）；無完整 PHPUnit／Behat 套件 |
| 既有 profile field 外掛 | `user/profile/field/tmcandidate`（考生編號 shortname **`tm_candidate_id`**；可選部署） |
| AICC 身分證欄位 | 另建原生 text 自訂欄 **`tmnationalid`**（與考生編號完全分離；不占 `idnumber`） |
| C0 深盤 | 見 [Inventory explore](c20e8a5d-2d4e-40d5-a9ff-5b1c39a8bf23) 回報（證書／講師範圍／批次／12 表） |

## 2. 既有業務能力（須保留）

- 場次／場地／開課申請與審核  
- 名冊、單筆／CSV 批次建立考生、前置檢查  
- 現場點名／QR 簽到  
- 評量藍圖、術科分數、出缺席連動  
- 證書批次下載（`mod_customcert`）  
- 講師等級授權與效期  
- 舊帳姓名／編號遷移工具  
- Dashboard 身分視圖  

## 3. 資料結構（plugin tables）

| 表名 | 用途 |
|------|------|
| `local_tm_cert_sessions` | 檢定場次 |
| `local_tm_cert_enrols` | 場次名冊 |
| `local_tm_cert_rollcall` | 現場點名 |
| `local_tm_cert_venues` | 場地 |
| `local_tm_cert_instlvl` | 講師等級授權 |
| `local_tm_cert_instrcert` | 講師證書效期 |
| `local_tm_cert_apps` | 開課申請 |
| `local_tm_cert_app_learners` | 申請草稿名冊 |
| `local_tm_cert_candidates` | 終身考生編號（**非**身分證） |
| `local_tm_cert_pwbackup` | 名冊前密碼備份 |
| `local_tm_cert_assess_comp` | 評量項目 |
| `local_tm_cert_assess_res` | 評量分數 |
| `local_tm_cert_niduniq` | AICC 身分證唯一對照（P1 新增） |
| `local_tm_cert_nidaudit` | AICC 身分證異動稽核／僅遮蔽值（P1 新增） |
| `local_tm_cert_acctqlog` | AICC 公開查詢紀錄／僅遮蔽值（P1 新增） |

既有 12 表＋上列 3 表。XMLDB 表名長度須 **≤ 28**。

**不得占用：** `local_tm_cert_candidates.candidateid`、profile `tm_candidate_id`、`user.idnumber`、`user.username`。

## 4. 權限模型

- 邏輯身分：`manage`／`approve`／`instruct`／`examinee`（`permissions_manager`）。  
- 角色來自 **設定的 role id**，不寫死 shortname。  
- 講師加考生範圍（`admin/enrol.php`）：`user_can_instruct` **且**（`session.instructorid === USER.id` 或尚未指定講師）。  
- Admin／approve 可跨場次。  
- 身分證寫入權限必須對齊此範圍，**不得擴大**。

## 5. 證書來源（規格 #10）

- 來源：`mod_customcert` → `customcert_issues`（已核發）＋「可領取」候選（`receivable`）。  
- 檢定證書**無**外掛層到期日；「目前有效」＝對應等級課程已有 **issued** 列（非 completion、非 receivable）。  
- 講師效期（`instrcert`／`instlvl`）是另一套模型，**不**進公開帳號查詢證書清單。  
- 公開結果只給：證書名稱（課程 fullname）、取得日（`timecreated`）。  
- **不**回傳證書編號／下載 URL。

## 6. 批次匯入現況（規格 #24 延伸）

- 範本欄：姓、名、Email、機構（`batch_helper::template_csv`）。  
- 匯入必填 Email；比對／建立走 `candidate_manager` 情境。  
- P1：範本加**選填**身分證欄；寫入須走同一驗證／唯一性／權限路徑。

## 7. 後台選單模式

- `admin_menu::items()` 單一登錄表 → Site admin + 左側捷徑。  
- 新增「帳號查詢管理」採相同 `external`／`setting` 模式。

## 8. 寫入管道盤點（身分證須全覆蓋）

| 管道 | 風險 | 對策方向 |
|------|------|----------|
| 外掛 API／後台表單／補登工具／批次名冊 | 主路徑 | `national_id_manager` 單一寫入點 |
| Moodle 使用者編輯／自訂欄位表單 | 可繞過 | 欄位鎖定＋`user_updated`／profile 事件重驗；違規還原或拒絕 |
| 上傳使用者 CSV／Web service | 可繞過 | 觀察者＋唯一索引；文件標註管理員須經外掛工具 |
| 直接 SQL | 營運禁止 | 無法在外掛層完全阻擋；驗收不含 |

## 9. 補強架構決策（不改 Moodle 核心）

原生 `user_info_field`（text）**無法**保證 DB 唯一性與細緻可見性。採：

1. **儲存：** Moodle 自訂個人資料欄位（shortname `tmnationalid`）。  
2. **唯一性：** 外掛表 `local_tm_cert_niduniq`（`nationalid` UNIQUE + `userid` UNIQUE）＋交易。  
3. **稽核：** `local_tm_cert_nidaudit`（僅遮蔽值）。  
4. **顯示：** 欄位對終端使用者隱藏／鎖定；顯示一律經 `mask()`。  
5. **公開查詢：** 預設關閉；待隱私／適法審查通過後由 Admin 啟用。

## 10. 測試機制缺口

- 新增：CLI／`tools/` 合成資料驗證腳本（格式、檢查碼、遮蔽、權限矩陣）。  
- 整合驗收需 Moodle 測試站；本 Agent 不部署正式站、不寄真實外部信。
