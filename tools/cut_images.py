"""Turn raw pictures into web pictures: round cut-out plates and gallery scenes.

Usage: python tools/cut_images.py
"""

import json
import pathlib

from PIL import Image, ImageChops, ImageDraw

ROOT = pathlib.Path(__file__).resolve().parent.parent
RAW = ROOT / ".local" / "img"
PLATES = ROOT / "content" / "images"
SCENES = ROOT / "wp-content" / "themes" / "riz-dore" / "assets" / "img"
SIZE = 960


def plate_box(image: Image.Image) -> tuple[int, int, int]:
    """Find centre and radius: the plate rim is grey, the table is yellow."""
    small = image.resize((512, 512)).convert("RGB")
    red, _, blue = small.split()
    grey = ImageChops.subtract(red, blue).point(lambda value: 255 if value < 55 else 0)
    pixels = grey.load()

    def solid(line: list[int]) -> bool:
        return sum(1 for value in line if value) >= 24

    columns = [x for x in range(512) if solid([pixels[x, y] for y in range(512)])]
    rows = [y for y in range(512) if solid([pixels[x, y] for x in range(512)])]
    left, right, top, bottom = columns[0], columns[-1], rows[0], rows[-1]
    scale = image.width / 512
    radius = min(right - left, bottom - top) / 2
    return int((left + right) / 2 * scale), int((top + bottom) / 2 * scale), int(radius * scale)


def cut(name: str) -> None:
    """Save one round plate with a clear background."""
    image = Image.open(RAW / f"{name}.png").convert("RGB")
    x, y, radius = plate_box(image)
    radius = int(radius * 0.992)
    square = image.crop((x - radius, y - radius, x + radius, y + radius)).resize((SIZE, SIZE), Image.LANCZOS)
    mask = Image.new("L", (SIZE * 4, SIZE * 4), 0)
    ImageDraw.Draw(mask).ellipse((4, 4, SIZE * 4 - 5, SIZE * 4 - 5), fill=255)
    square.putalpha(mask.resize((SIZE, SIZE), Image.LANCZOS))
    square.save(PLATES / f"{name}.webp", quality=82, method=6)
    print(name, x, y, radius)


def main() -> None:
    """Cut every picture in the plan."""
    plan = json.loads((ROOT / "content" / "pictures.json").read_text("utf-8"))
    for name, picture in plan["pictures"].items():
        if picture["style"] == "plate":
            cut(name)
        else:
            scene = Image.open(RAW / f"{name}.png").convert("RGB")
            scene.thumbnail((1000, 1000), Image.LANCZOS)
            scene.save(SCENES / f"{name.removeprefix('galerie-')}.webp", quality=76, method=6)


if __name__ == "__main__":
    main()
