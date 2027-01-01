#!/usr/bin/env python3
import os
import shutil
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def resolve_executable(env_name: str, default_name: str) -> str:
    configured = os.environ.get(env_name)
    if configured:
        return configured
    resolved = shutil.which(default_name)
    if resolved:
        return resolved
    raise FileNotFoundError(f"Executable not found for {default_name}")


php = resolve_executable("PHP_BIN", "php")
node = resolve_executable("NODE_BIN", "node")
errors = []
count = 0
for path in ROOT.rglob("*"):
    if not path.is_file() or any(p in path.parts for p in ["vendor", ".git", "dist"]):
        continue
    if path.suffix == ".php":
        result = subprocess.run([php, "-l", str(path)], capture_output=True, text=True, check=False)
    elif path.suffix in [".js", ".mjs", ".cjs"]:
        result = subprocess.run(
            [node, "--input-type=module", "--check"],
            input=path.read_text(encoding="utf-8"),
            capture_output=True,
            text=True,
            check=False,
        )
    else:
        continue
    count += 1
    if result.returncode:
        errors.append(str(path.relative_to(ROOT)) + ": " + result.stdout + result.stderr)
if errors:
    print("\n".join(errors))
    sys.exit(1)
print(f"PASS syntax: {count} PHP and JavaScript files")
