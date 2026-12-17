from pathlib import Path
from PIL import Image

root = Path(__file__).resolve().parent.parent / "artifacts" / "aicc-monthly-fold-0294"
frames = [
    root / "20-admin-n12-collapsed-desktop.png",
    root / "18-admin-n12-collapsed-desktop.png",
    root / "19-admin-n12-expanded-desktop.png",
    root / "20-admin-n12-collapsed-desktop.png",
]
images = [Image.open(path).convert("P", palette=Image.ADAPTIVE, colors=128) for path in frames]
out = root / "monthly-fold-expand-collapse.gif"
images[0].save(
    out,
    save_all=True,
    append_images=images[1:],
    duration=[700, 180, 900, 800],
    loop=0,
    optimize=False,
)
print(out)
print(out.stat().st_size)
