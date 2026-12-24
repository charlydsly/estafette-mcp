#!/usr/bin/env python3
"""Check new Git content without echoing personal data to logs."""
import argparse
import hashlib
from pathlib import Path
import re
import subprocess
import sys


def git(*args):
    return subprocess.check_output(["git", *args], stderr=subprocess.DEVNULL).decode(
        "utf-8", errors="replace"
    )


EMAIL = re.compile(r"[\w.+%-]+@([\w-]+(?:\.[\w-]+)+)", re.I)
NOREPLY = re.compile(r"[\w.+-]+@users\.noreply\.github\.com", re.I)
SESSION = re.compile(
    r"(?:claude\.ai/(?:code|chat|share)/|chatgpt\.com/(?:c|share|codex/tasks)/|"
    r"chat\.openai\.com/(?:c|share)/)[\w-]+", re.I
)
HOME = re.compile(r"(?:/(?:Users|home)/|[A-Z]:[\\/]+Users[\\/]+)[\w.-]+[\\/]", re.I)
PRIVATE = re.compile(
    r"(?:^|/)(?:\.env(?:\..*)?|config(?:\.local)?\.php|owner-password|setup-code\.txt|"
    r"reset-password\.txt|recovery-code\.txt|id_rsa|id_ed25519|auth\.json|[^/]+\.(?:pem|key|p12|pfx|"
    r"eml|mbox|sqlite3?(?:-\w+)?|db|log|sql))$|^(?:storage|data|secrets)/"
)


def public_identity(address):
    return bool(NOREPLY.fullmatch(address) or address.lower() == "noreply@github.com")


def inspect_text(text, dependency_metadata=False):
    issues = set()
    for match in EMAIL.finditer(text):
        domain = match[1].lower()
        if not (public_identity(match[0]) or domain in ("example.com", "example.org", "example.net")
                or domain.endswith((".example.com", ".example.org", ".example.net", ".invalid", ".test"))):
            if not dependency_metadata:
                issues.add("email address")
    if SESSION.search(text):
        issues.add("private session link")
    if HOME.search(text):
        issues.add("personal home directory")
    return issues


def inspect_patch(*args):
    issues = set()
    patch = git("diff", "--no-ext-diff", "--no-textconv", "--no-renames",
                "--unified=0", "--no-color", *args, "--")
    dependency_metadata = False
    in_hunk = False
    for line in patch.split("\n"):
        if line.startswith("diff --git "):
            in_hunk = False
            dependency_metadata = False
        elif line.startswith("@@ "):
            in_hunk = True
        elif in_hunk and line.startswith("+"):
            issues.update(inspect_text(line[1:], dependency_metadata))
        elif line.startswith("+++ b/"):
            dependency_metadata = line[6:] == "composer.lock"
    paths = git("diff", "--no-renames", "--diff-filter=AMT", "--name-only", "-z", *args, "--")
    for path in paths.split("\0"):
        if not path:
            continue
        if PRIVATE.search(path) and Path(path).name != ".env.example":
            issues.add("sensitive file name")
        issues.update(inspect_text(path))
    return issues


# Only for Git metadata. Keep the maintainer's work address out of source files.
WORK_EMAIL_SHA256 = "9b99d22ff7e54f0b27b035d86b12ea0cdbf310e90eb33cc9de76974e046599b1"


def allowed_git_identity(address):
    return public_identity(address) or hashlib.sha256(address.lower().encode()).hexdigest() == WORK_EMAIL_SHA256


def inspect_identity(author, committer):
    if all(map(allowed_git_identity, (author, committer))):
        return set()
    return {"unapproved Git identity"}


def staged():
    addresses = []
    for field in ("GIT_AUTHOR_IDENT", "GIT_COMMITTER_IDENT"):
        addresses.append(git("var", field).rsplit("<", 1)[-1].split(">")[0])
    return inspect_identity(*addresses) | inspect_patch("--cached")


def commits(base, head):
    for ref in (base, head):
        if not re.fullmatch(r"[a-f0-9]{40}|refs/remotes/origin/[\w./-]+", ref):
            raise ValueError("Invalid revision")
    for rev in git("rev-list", head, "^" + base).splitlines():
        author, committer, message = git("show", "-s", "--format=%ae%x00%ce%x00%B", rev).split("\0", 2)
        issues = inspect_identity(author, committer) | inspect_text(message)
        parents = git("show", "-s", "--format=%P", rev).split()
        if parents:
            issues.update(inspect_patch(parents[0], rev))
        else:
            issues.update(inspect_patch(git("hash-object", "-t", "tree", "/dev/null").strip(), rev))
        yield rev[:12], issues


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--staged", action="store_true")
    parser.add_argument("--message", type=Path)
    parser.add_argument("--base")
    parser.add_argument("--head")
    args = parser.parse_args()
    if args.staged:
        checks = [("index", staged())]
    elif args.message:
        checks = [("message", inspect_text(args.message.read_text(errors="replace")))]
    elif args.head and args.base:
        checks = commits(args.base, args.head)
    else:
        parser.error("Use --staged, --message FILE or --base SHA --head SHA")
    failed = False
    for label, issues in checks:
        if issues:
            print(label, ", ".join(sorted(issues)), file=sys.stderr)
            failed = True
    if failed:
        print("Review the flagged changes. See CONTRIBUTING.md.", file=sys.stderr)
    return int(failed)


if __name__ == "__main__":
    try:
        sys.exit(main())
    except (OSError, ValueError, subprocess.CalledProcessError):
        sys.exit("Privacy check could not complete. Check Git revisions and permissions.")
