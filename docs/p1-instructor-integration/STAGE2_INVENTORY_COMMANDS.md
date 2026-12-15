# Stage-2 唯讀盤點 SOP（正式站）

| 項目 | 約定 |
|------|------|
| Owner 操作 | 母站／AICC **各貼一段** Agent 交付的完整指令 → 把兩段輸出貼回 |
| 口徑 | `context_system`＋`roles_instruct`（與 Stage-1 **75／78** 一致） |
| 輸出 | 僅講師列＋本地衝突列＋（AICC）mig_map 列；**不下整站 user 全表** |
| 金鑰 | Agent 用 `generate_stage2_paste.php` **當場產生** ephemeral HMAC，嵌入兩段指令；**禁止**寫入 Git／盤點結果／當正式系統金鑰 |
| Session | 指令必須包在子 shell `( … )`；**禁止**在登入 shell 使用 `exit`（避免 PuTTY／SSH 斷線） |
| 權限 | 先 `cd /tmp`；`sudo -u apache -E`；不 mkdir 正式目錄、不改權限、不寫 DB／設定 |

---

## 1. Agent 產製流程（維護者）

本機（勿把 stdout 提交 Git）：

```text
php tools/instructor_bridge_inventory/generate_stage2_paste.php
```

將 stdout 兩段 PASTE BLOCK 直接交給 Owner（聊天／受控通道）。  
邏輯參考／隔離驗證：

```text
php tools/instructor_bridge_inventory/stage2_site_probe.php /path/to/moodle --site=tm --secret=TEMP
php tools/instructor_bridge_inventory/stage2_site_probe.php /path/to/moodle --site=aicc --secret=TEMP
```

Repo **只**維護上述工具與本 SOP；**永不**提交實際臨時金鑰或正式站原始輸出。

---

## 2. Owner 步驟

1. 母站 PuTTY：整段貼上 Agent 給的 TM 指令。  
2. AICC Terminal：整段貼上 Agent 給的 AICC 指令（金鑰已內嵌且與母站相同）。  
3. 兩段 `===STAGE2_BEGIN…END===` 貼回 Agent。  
4. 無需設定環境變數、上傳 PHP、下載 CSV、跑 PowerShell。

---

## 3. 對帳邏輯（Agent；Owner 不執行）

| 項目 | 做法 |
|------|------|
| 口徑 | `instructor_count`≈75／78 |
| Username／Email／姓名 | 兩站講師 `hu`／`he`／`hn` 集合比對 |
| 本地衝突 | `LOCAL_CONFLICTS`＋各列 `noninstr_*_collisions` |
| mig_map | AICC `mig_src`／`MIG_MAP_USER`；**身分 HMAC 實核**若 source 非本輪講師列 → **第二輪**針對 `source_uid` 查詢（另交一整段指令） |
| 跨站講師↔非講師 | 第一輪僅本地訊號；跨站非講師命中必要時第二輪 |

---

## 4. 安全

- 不輸出 password／hash／原始姓名 Email username。  
- 輸出含 HMAC，仍屬受控運維資料；不上 Git。  
- 跑完後指令內 `unset TM_STAGE2_HMAC_SECRET`；子 shell 結束即清除。  
- PHP 失敗只印 NOTE，**保持 SSH 開啟**。

---

## 5. 本檔不附貼上指令

每次盤點的可貼上指令由 Agent **即時產製**；下方佔位勿當正式指令使用：

```bash
# DO NOT USE — Agent replaces via generate_stage2_paste.php
# ( cd /tmp || true; TM_STAGE2_HMAC_SECRET='…'; export …; sudo -u apache -E php -r '…'; unset …; true )
```
