"""Create .env from .env.example with random secrets. An existing .env is never changed.

Usage: python tools/make_env.py
"""

import pathlib
import re
import secrets
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent


def main() -> None:
    """Replace each "change-me" by its own random value."""
    target = ROOT / ".env"
    if target.exists():
        sys.exit(".env exists already. Nothing was changed.")
    text = (ROOT / ".env.example").read_text(encoding="utf-8")
    text = re.sub(r"(?m)=change-me.*$", lambda _: "=" + secrets.token_hex(24), text)
    target.write_text(text, encoding="utf-8", newline="\n")
    print(".env created. Passwords of the first sign-in are in it.")


if __name__ == "__main__":
    main()
