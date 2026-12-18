#!/usr/bin/env python3
"""Keep a host-generated cPanel PHP INI block when deploying site rules.

cPanel's MultiPHP INI Editor owns the marked block at the top of the live
.htaccess (the account error_log path). That block stays out of git. The
rehearsal deploy downloads the live file and runs this script so the upload
is the live block, a blank line, then choir-rehearsal/docs/deploy/.htaccess.
"""

from __future__ import annotations

import sys
from pathlib import Path

BEGIN = b"# BEGIN cPanel-generated php ini directives, do not edit"
END = b"# END cPanel-generated php ini directives, do not edit"
# Lets the public site hostname sit in git when it matches a configured secret name.
ALLOWLIST_SUFFIX = b" # // pragma: allowlist secret"


def strip_allowlist(text: bytes) -> bytes:
    """Remove secret-scanner allowlist comments so the uploaded file matches live."""
    lines = text.splitlines(keepends=True)
    cleaned = []
    for line in lines:
        newline = b"\n" if line.endswith(b"\n") else b""
        body = line[:-1] if newline else line
        if body.endswith(ALLOWLIST_SUFFIX):
            body = body[: -len(ALLOWLIST_SUFFIX)]
        cleaned.append(body + newline)
    return b"".join(cleaned)


def extract_block(text: bytes) -> bytes | None:
    """Return the BEGIN..END block, including the newline after END."""
    start = text.find(BEGIN)
    if start < 0:
        return None
    end = text.find(END, start + len(BEGIN))
    if end < 0:
        return None
    after = end + len(END)
    if text.startswith(b"\r\n", after):
        after += 2
    elif text.startswith(b"\n", after) or text.startswith(b"\r", after):
        after += 1
    else:
        return text[start:after] + b"\n"
    return text[start:after]


def merge(remote: bytes | None, site: bytes) -> bytes:
    """Prepend the remote cPanel block. Site rules must not already contain it."""
    if BEGIN in site or END in site:
        raise ValueError("site .htaccess must not contain the cPanel PHP INI block")
    if remote is None:
        return site
    block = extract_block(remote)
    if block is None:
        return site
    extra = b"\r\n" if block.endswith(b"\r\n") else b"\n"
    body = site
    while body.startswith(b"\r\n") or body.startswith(b"\n"):
        body = body[2:] if body.startswith(b"\r\n") else body[1:]
    return block + extra + body


def htaccess_fetch_result(log: str) -> str:
    """Return 'absent' only when get of .htaccess itself says the file is missing.

    A failed cd often logs 'No such file or directory' for the remote directory.
    That is not an absent .htaccess, and uploading would drop the cPanel block.
    """
    lowered = log.lower()
    if "permission denied" in lowered or "access denied" in lowered:
        return "refuse"
    for line in log.splitlines():
        line_l = line.lower()
        if line_l.startswith("cd:") and "access failed" in line_l:
            return "refuse"
    for line in log.splitlines():
        line_l = line.lower()
        if not line_l.startswith("get:"):
            continue
        if ".htaccess" not in line_l:
            continue
        if "no such file" in line_l or "not found" in line_l:
            return "absent"
    return "refuse"


def main(argv: list[str]) -> int:
    if len(argv) == 3 and argv[1] == "--classify-fetch":
        result = htaccess_fetch_result(Path(argv[2]).read_text(encoding="utf-8", errors="replace"))
        print(result)
        return 0 if result == "absent" else 1
    if len(argv) == 3 and argv[1] == "--strip-allowlist":
        path = Path(argv[2])
        path.write_bytes(strip_allowlist(path.read_bytes()))
        return 0
    if len(argv) != 3:
        print(
            "usage: preserve-cpanel-htaccess.py REMOTE_HTACCESS SITE_HTACCESS",
            file=sys.stderr,
        )
        print(
            "       preserve-cpanel-htaccess.py --strip-allowlist HTACCESS",
            file=sys.stderr,
        )
        print(
            "       preserve-cpanel-htaccess.py --classify-fetch LFTP_LOG",
            file=sys.stderr,
        )
        return 2
    remote_path = Path(argv[1])
    site_path = Path(argv[2])
    site = site_path.read_bytes()
    try:
        remote = remote_path.read_bytes() if remote_path.is_file() else None
        merged = merge(remote, site)
    except ValueError as exc:
        print(str(exc), file=sys.stderr)
        return 1
    if merged != site:
        site_path.write_bytes(merged)
        print("Preserved cPanel PHP INI block ahead of site rules.")
    elif remote is None:
        print("No remote .htaccess; site rules unchanged.")
    else:
        print("Remote .htaccess has no cPanel PHP INI block; site rules unchanged.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
