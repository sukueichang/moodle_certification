# -*- coding: utf-8 -*-
"""Apply reviewed AICC UI copy to zh_tw and en. Does not touch zh_cn."""
import re
from pathlib import Path

root = Path(r"C:\Users\waylon.su\Desktop\tm_course_registration\aicc-0240")
md_path = Path(r"C:\Users\waylon.su\Downloads\AICC_UI_Copy_Inventory_Reviewed.md")
text = md_path.read_text(encoding="utf-8")
parts = re.split(r"\n(?=## UI-\d+｜)", text)

def section(part, title):
    m = re.search(r"### " + re.escape(title) + r"\n(.*?)(?=\n### |\Z)", part, re.S)
    if not m:
        return ""
    return m.group(1).strip("\n")

entries = []
for part in parts:
    m = re.match(r"## (UI-\d+)｜", part)
    if not m:
        continue
    keym = re.search(r"- 語系 Key：(.+)", part)
    actm = re.search(r"### 處理方式\n+([^\n]+)", part)
    entries.append({
        "id": m.group(1),
        "key": keym.group(1).strip() if keym else "",
        "action": actm.group(1).strip() if actm else "",
        "zh": section(part, "原始中文"),
        "zh2": section(part, "修訂中文"),
        "en": section(part, "原始英文"),
        "en2": section(part, "修訂英文"),
    })

def placeholders(s):
    return re.findall(r"\{\$a[^}]*\}|%s|%\d+\$s", s)

def tags(s):
    return re.findall(r"</?[a-zA-Z][^>]*>", s)

bykey = {}
conflicts = []
skipped_hard = []
removals = []
keeps = []
for e in entries:
    if e["action"] == "移除":
        removals.append(e)
        continue
    if e["key"].startswith("無"):
        skipped_hard.append(e)
        continue
    if e["action"] == "保留":
        keeps.append(e)
        continue
    if e["action"] != "修改":
        conflicts.append((e["id"], "unknown-action", e["action"]))
        continue
    slot = bykey.setdefault(e["key"], e)
    if slot is not e and (slot["zh2"] != e["zh2"] or slot["en2"] != e["en2"]):
        conflicts.append((e["id"], e["key"], "revision-mismatch"))

def php_unescape(s):
    out = []
    i = 0
    while i < len(s):
        if s[i] == "\\" and i + 1 < len(s) and s[i + 1] in ("\\", "'"):
            out.append(s[i + 1])
            i += 2
        else:
            out.append(s[i])
            i += 1
    return "".join(out)

def php_escape(s):
    return s.replace("\\", "\\\\").replace("'", "\\'")

pat = re.compile(r"(\$string\['((?:\\'|[^'])*)'\]\s*=\s*')((?:\\'|[^'])*)(';)")

def apply_file(path, lang):
    src_field = "zh" if lang == "zh" else "en"
    new_field = "zh2" if lang == "zh" else "en2"
    blob = path.read_bytes()
    nl = "\r\n" if b"\r\n" in blob else "\n"
    raw = blob.decode("utf-8").replace("\r\n", "\n")
    found = {}
    for m in pat.finditer(raw):
        found[php_unescape(m.group(2))] = php_unescape(m.group(3))
    applied = []
    drifted = []
    missing = []
    placeholder_blocked = []
    def replacer(m):
        key = php_unescape(m.group(2))
        if key not in bykey:
            return m.group(0)
        e = bykey[key]
        current = php_unescape(m.group(3))
        original = e[src_field]
        revised = e[new_field]
        if revised.strip() in ("（移除，不顯示）", "（待填寫）", ""):
            placeholder_blocked.append((e["id"], key, "empty-revision"))
            return m.group(0)
        if placeholders(original) != placeholders(revised) or tags(original) != tags(revised):
            placeholder_blocked.append((e["id"], key, "placeholder"))
            return m.group(0)
        if current != original:
            drifted.append((e["id"], key, current, original))
            return m.group(0)
        if current == revised:
            applied.append((e["id"], key, "already"))
            return m.group(0)
        applied.append((e["id"], key, "updated"))
        return m.group(1) + php_escape(revised) + m.group(4)
    new = pat.sub(replacer, raw)
    for key, e in bykey.items():
        if key not in found:
            missing.append((e["id"], key))
    if new != raw:
        out = new.replace("\n", nl)
        path.write_bytes(out.encode("utf-8"))
    return applied, drifted, missing, placeholder_blocked

en_path = root / "local_tm_certification" / "lang" / "en" / "local_tm_certification.php"
zh_path = root / "local_tm_certification" / "lang" / "zh_tw" / "local_tm_certification.php"
en_res = apply_file(en_path, "en")
zh_res = apply_file(zh_path, "zh")

report = root / "docs" / "aicc" / "AICC_0240_COPY_APPLY.md"
lines = ["# AICC 0.24.0 既有文案套用", "", "來源：Owner 提供的 AICC_UI_Copy_Inventory_Reviewed.md。zh_cn 未改。", ""]
lines.append("條目 %d。修改鍵 %d。保留 %d。移除 %d。Hardcoded %d。" % (
    len(entries), len(bykey), len(keeps), len(removals), len(skipped_hard)))
lines.append("")
lines.append("## 衝突")
lines.append("無" if not conflicts else "\n".join("- %s %s %s" % c for c in conflicts))
lines.append("")
lines.append("## 英文套用")
lines.append("- 更新 %d" % sum(1 for x in en_res[0] if x[2] == "updated"))
lines.append("- 已相同 %d" % sum(1 for x in en_res[0] if x[2] == "already"))
lines.append("- 原文不一致 %d" % len(en_res[1]))
lines.append("- 缺鍵 %d" % len(en_res[2]))
lines.append("- Placeholder 阻擋 %d" % len(en_res[3]))
lines.append("")
lines.append("## 繁中套用")
lines.append("- 更新 %d" % sum(1 for x in zh_res[0] if x[2] == "updated"))
lines.append("- 已相同 %d" % sum(1 for x in zh_res[0] if x[2] == "already"))
lines.append("- 原文不一致 %d" % len(zh_res[1]))
lines.append("- 缺鍵 %d" % len(zh_res[2]))
lines.append("- Placeholder 阻擋 %d" % len(zh_res[3]))
lines.append("")
def dump(title, rows):
    lines.append("## " + title)
    if not rows:
        lines.append("無")
    else:
        for row in rows:
            lines.append("- " + " | ".join(str(x).replace("\n", "\\n")[:180] for x in row))
    lines.append("")
dump("英文原文不一致", en_res[1])
dump("繁中原文不一致", zh_res[1])
dump("英文缺鍵", en_res[2])
dump("繁中缺鍵", zh_res[2])
dump("英文 Placeholder", en_res[3])
dump("繁中 Placeholder", zh_res[3])
lines.append("## 移除條目（程式另行處理，不寫入畫面文字）")
for e in removals:
    lines.append("- %s %s" % (e["id"], e["key"]))
lines.append("")
lines.append("## Hardcoded")
for e in skipped_hard:
    lines.append("- %s %s" % (e["id"], e["action"]))
report.write_text("\n".join(lines) + "\n", encoding="utf-8")
print("entries", len(entries), "keys", len(bykey))
print("en updated", sum(1 for x in en_res[0] if x[2] == "updated"), "drift", len(en_res[1]), "miss", len(en_res[2]), "ph", len(en_res[3]))
print("zh updated", sum(1 for x in zh_res[0] if x[2] == "updated"), "drift", len(zh_res[1]), "miss", len(zh_res[2]), "ph", len(zh_res[3]))
print("conflicts", len(conflicts))
