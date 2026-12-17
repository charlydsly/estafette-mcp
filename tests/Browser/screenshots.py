"""Render isolated demo pages. Pass an output folder for a full design review."""
from pathlib import Path
import os
import shutil
import subprocess
import sys
import tempfile

from playwright.sync_api import sync_playwright


DOCS = {1280: {"review-mail", "permissions", "overview", "rules", "signature"}, 390: {"approval", "alerts"}}


def capture(page, folder, width, output):
    suffix = ".fr" if folder.name == "fr" else ""

    def load(name):
        page.goto("about:blank")
        page.set_content((folder / f"{name}.html").read_text(encoding="utf-8"))

    def shot(name):
        if output is None and name not in DOCS[width]:
            return
        dest = (output / folder.name / f"{name}-{width}.png" if output else
                Path("docs/images") / f"{name}{suffix}.png")
        dest.parent.mkdir(parents=True, exist_ok=True)
        page.evaluate("document.activeElement.blur(); window.scrollTo(0, 0)")
        page.screenshot(path=dest, full_page=True, animations="disabled")

    if output is None and width == 1280:
        load("quote")
        page.evaluate("location.hash = 'access'")
        page.wait_for_selector("#access.is-current")
        shot("review-mail")

    load("setup")
    page.evaluate("window.fetch = async () => ({json: async () => ({ok:true})})")
    shot("welcome")
    page.click(".es-start [data-next]")
    for step in ("code", "mailbox", "owner", "access", "recap"):
        page.wait_for_selector(f"[data-step={step}].is-current")
        shot("permissions" if step == "access" else step)
        if step == "mailbox":
            page.fill("#email", "camille@example.com")
        if step == "owner":
            page.fill("#owner_password", "example only")
        if step != "recap":
            page.click(".es-step.is-current [data-next]")

    for name in ("done", "consent", "login", "reset", "expired"):
        load(name)
        if name == "login":
            page.click(".es-forgotten summary")
        shot(name)

    load("settings")
    for section, name in (("overview", "overview"), ("access", "approval"), ("agents", "agents"),
                          ("rules", "rules"), ("sending", "signature"), ("mailbox", "account"),
                          ("owner", "password"), ("diagnostics", "diagnostics"), ("update", "update")):
        page.evaluate("id => location.hash = id", section)
        page.wait_for_selector(f"#{section}.is-current")
        shot(name)
        if section == "sending":
            page.click("[data-mode=dark]")
            page.click(".es-advanced summary")
            shot("dark")
    for fixture, name in (("settings", "new"), ("active", "alerts"), ("failure", "failure")):
        load(fixture)
        page.evaluate("location.hash = 'alerts'")
        page.wait_for_selector("#alerts.is-current")
        shot(name)


def main():
    output = Path(sys.argv[1]) if len(sys.argv) > 1 else None
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as pw:
        subprocess.run(["php", "tests/Browser/pages.php", tmp, "--illustrations"], check=True)
        browser = pw.chromium.launch(executable_path=os.getenv("CHROMIUM") or shutil.which("chromium"))
        for lang in ("fr", "en"):
            for width in DOCS:
                page = browser.new_page(viewport={"width": width, "height": 844}, reduced_motion="reduce",
                                        locale=lang, timezone_id="UTC", offline=True)
                page.add_init_script("Object.defineProperty(navigator,'clipboard',{value:{writeText:async()=>{}}})")
                page.set_default_timeout(4000)
                capture(page, Path(tmp) / lang, width, output)
                page.close()
        browser.close()


if __name__ == "__main__":
    main()
