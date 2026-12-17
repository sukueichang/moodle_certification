# 0.29.8-AICC UI/UX 審查

範圍：R09、R10。本機 Moodle `http://127.0.0.1:8080`，Moodle 3.10.4，Boost，1440×900，`devicePixelRatio = 1`。簡化 harness 不作為通過依據。

獨立審查：[UI/UX review](e1de3bc6-c4d2-42f9-8fe2-011aa13efaf2)。

## 結論

| 項目 | 本機 Moodle |
|------|-------------|
| R09 專注模式隱藏原生左側 Panel，且不留空白占位 | 通過 |
| R09 恢復 Moodle 管理模式後原生 Panel 回來 | 通過 |
| R09 專注模式開啟時 `/admin/` 維持原生 | 通過 |
| R10 儀表板、合格考場、教材中心 Panel 寬度與主內容起點 | 通過，皆為 248 |
| Owner 實機 213px 對 242px | 本機未重現，正式站 NOT VERIFIED |

## 量測

修正前 Admin 專注模式、抽屜偏好開啟：`#nav-drawer` 已隱藏，但 `body` 仍有 `margin-left: 285px`，AICC Panel 左緣 285。

修正後，Admin 專注、講師、學員的儀表板、合格考場與教材中心：body margin 0，Panel 左緣 0，Panel 寬 248，主內容起點 248。

恢復後：抽屜寬 285，body margin 285，網站管理入口可見。

## 不納入本次修正

- Admin 左側選單部分英文標籤在 248px 會換行。
- 恢復原生模式後，AICC 儀表板與 Moodle 側欄並存，這是原生管理模式。
- `/my/` 的 Moodle 區塊仍在 900px 可視範圍下方，無障礙樹仍列得到。
- 合格考場與教材中心可能出現 10px 捲軸；Panel 寬度仍相同。

正式站、VM、其他 viewport、收合寬度、zh_cn、完整權限矩陣：NOT VERIFIED。
