#!/usr/bin/env bash
# Makes the one file the owner runs as root. Usage: make.sh RELEASE_FOLDER OUTPUT   (the release that is live)
set -euo pipefail
here="$(dirname "$0")"
"$(command -v python3 || command -v python)" - "$here" "$1" "$2" <<'PY' || exit 1
import hashlib, pathlib, sys
here, release, out = map(pathlib.Path, sys.argv[1:])
sha = lambda data: hashlib.sha256(data).hexdigest()
command = (here / "riz-dore-release").read_bytes().replace(b"\r\n", b"\n")
assert command.endswith(b"\n") and b"RIZ_DORE_COMMAND" not in command
text = (here / "allow-updates.sh").read_text("utf-8")
for name, value in {"BASE": release.name, "SUMS": sha((release / "SHA256SUMS").read_bytes()), "COMMAND_SHA": sha(command)}.items():
    assert f"@{name}@" in text
    text = text.replace(f"@{name}@", value)
out.write_bytes(text.replace("@COMMAND@\n", command.decode()).encode())
PY
bash -n "$2"
