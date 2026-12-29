"""Make the food pictures from content/pictures.json.

Paid: every call goes to OpenRouter. The script stops before the given budget.
Needs: pip install requests
Usage: python tools/make_images.py --key-file PATH --budget 15 [--only id,id]
"""

import argparse
import base64
import json
import pathlib
import sys

import requests

ROOT = pathlib.Path(__file__).resolve().parent.parent
RAW = ROOT / ".local" / "img"
LEDGER = RAW / "ledger.json"


def call(url: str, key: str, model: str, prompt: str, aspect: str) -> tuple[bytes, float]:
    """Ask for one picture. Returns its bytes and its cost in US dollars."""
    body = {
        "model": model,
        "modalities": ["image", "text"],
        "messages": [{"role": "user", "content": prompt}],
        "image_config": {"aspect_ratio": aspect},
        "usage": {"include": True},
    }
    answer = requests.post(url, json=body, headers={"Authorization": f"Bearer {key}"}, timeout=240, allow_redirects=False)
    answer.raise_for_status()
    data = answer.json()
    images = data["choices"][0]["message"].get("images") or []
    cost = float((data.get("usage") or {}).get("cost") or 0)
    if not images:
        return b"", cost
    return base64.b64decode(images[0]["image_url"]["url"].split(",", 1)[1]), cost


def main() -> int:
    """Make every missing picture."""
    parser = argparse.ArgumentParser()
    parser.add_argument("--key-file", required=True)
    parser.add_argument("--budget", type=float, required=True)
    parser.add_argument("--only", default="")
    options = parser.parse_args()
    plan = json.loads((ROOT / "content" / "pictures.json").read_text("utf-8"))
    key = pathlib.Path(options.key_file).read_text("utf-8").strip()
    RAW.mkdir(parents=True, exist_ok=True)
    ledger = json.loads(LEDGER.read_text()) if LEDGER.exists() else {"usd": 0.0, "calls": 0}
    only = {name for name in options.only.split(",") if name}
    for name, picture in plan["pictures"].items():
        target = RAW / f"{name}.png"
        if (only and name not in only) or (target.exists() and not only):
            continue
        if ledger["usd"] + plan["highest_cost_usd"] > options.budget:
            print("Budget reached, stopped.")
            return 1
        prompt = f"{plan['styles'][picture['style']]} {picture['text']} {plan['never']}"
        raw, cost = call(plan["endpoint"], key, plan["model"], prompt, picture["aspect"])
        ledger = {"usd": round(ledger["usd"] + cost, 6), "calls": ledger["calls"] + 1}
        LEDGER.write_text(json.dumps(ledger))
        if raw:
            target.write_bytes(raw)
        print(f"{name}: {len(raw)} bytes, {cost:.4f} USD, total {ledger['usd']:.4f}", flush=True)
    return 0


if __name__ == "__main__":
    sys.exit(main())
