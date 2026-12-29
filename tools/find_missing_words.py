"""List checkout texts of WooCommerce and Stripe that have no Canadian French translation.

Usage: python tools/find_missing_words.py PLUGINS_FOLDER
"""

import glob
import json
import re
import sys
import zipfile

CALL = re.compile(
    r'\)\(\s*"((?:[^"\\]|\\.)*)"\s*(?:,\s*"((?:[^"\\]|\\.)*)"\s*,[^,)]*)?'
    r',\s*"(?:woocommerce|woocommerce-gateway-stripe)"'
)


def translated() -> set[str]:
    """Texts in the language packs and in our own list."""
    own = json.load(open("content/shop-words.json", encoding="utf-8"))
    known = set(own["fr"]) | set(own["not_shown_here"])
    for name in ("woocommerce", "stripe"):
        pack = zipfile.ZipFile(f"docker/languages/{name}.zip")
        for entry in pack.namelist():
            if entry.endswith(".json"):
                messages = json.loads(pack.read(entry))["locale_data"]["messages"]
                known.update(key.split("\x04")[-1] for key, value in messages.items() if isinstance(value, list) and value and value[0])
    return known


def main() -> None:
    """Print each missing text once."""
    known = translated()
    root = sys.argv[1]
    files = [
        path
        for path in glob.glob(f"{root}/woocommerce/assets/client/blocks/**/*.js", recursive=True)
        if re.search(r"checkout|components|payment-method|vendors", path) and not re.search(r"[/\\](checkout|cart)\.js$|editor|mini-cart", path)
    ] + glob.glob(f"{root}/woocommerce-gateway-stripe/build/*upe*block*.js")
    missing = set()
    for path in files:
        text = open(path, encoding="utf-8", errors="ignore").read()
        for match in CALL.finditer(text):
            missing.update(json.loads(f'"{part}"') for part in match.groups() if part)
    for text in sorted(missing - known):
        print(ascii(text))
    sys.exit(1 if missing - known else 0)


if __name__ == "__main__":
    main()
