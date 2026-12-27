"""Exercise the actual HTTP recovery form in two isolated browser sessions."""
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import time

from playwright.sync_api import sync_playwright


def exercise(browser, folder, language, width):
    root = Path(folder)
    env = {k: v for k, v in os.environ.items()
           if not k.startswith("ESTAFETTE_") and k != "PHP_CLI_SERVER_WORKERS"}
    env["ESTAFETTE_CONFIG"] = str(root / "config.php")
    storage = root / "storage"
    storage.mkdir(mode=0o700)
    log = root / "server.log"
    with log.open("wb") as out:
        server = subprocess.Popen(["php", "-S", "127.0.0.1:0", "-t", "public", "public/index.php"],
                                  env=env, stdout=out, stderr=out)
    try:
        for _ in range(100):
            address = re.search(rb"http://127\.0\.0\.1:\d+", log.read_bytes())
            if address:
                break
            time.sleep(.05)
        assert address and server.poll() is None
        url = address[0].decode()
        subprocess.run(["php", "-r", r"""
            require 'vendor/autoload.php';
            $file = getenv('ESTAFETTE_CONFIG');
            $storage = dirname($file) . '/storage';
            $config = ['storage_path' => $storage, 'account' => ['email' => 'test@example.com'],
                'public_url' => $argv[1], 'language' => $argv[2], 'access' => 'draft',
                'updates' => ['check' => false], 'imap' => ['host' => 'mail.example.com']];
            if (!Estafette\Setup\ConfigWriter::write($file, $config)) exit(1);
            (new Estafette\OAuth\OwnerPassword($storage . '/owner-password'))->set('original example');
        """, url, language], env=env, check=True)
        old = browser.new_page(locale=language)
        phone = browser.new_page(locale=language, viewport={"width": width, "height": 844})
        for page in [old, phone]:
            page.set_default_timeout(10000)
            page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(url + "/") else route.abort())
        settings = url + "/settings"
        old.goto(settings)
        old.fill("#password", "original example")
        old.click("button[type=submit]")
        old.wait_for_selector("#overview")
        marker = storage / "recovery-code.txt"
        marker.touch()
        phone.goto(settings)
        code = marker.read_text().strip()
        assert len(code) == 32 and code not in phone.content()
        for value in ["incorrect", code]:
            phone.fill("#recovery_code", value)
            phone.fill("#new_password", "changed example")
            with phone.expect_response(lambda r: r.request.method == "POST") as response:
                phone.click("button[type=submit]")
            assert response.value.status == (302 if value == code else 400)
        phone.wait_for_selector("#overview")
        assert not marker.exists()
        old.goto(settings)
        old.wait_for_selector("#password")
        phone.goto(settings + "#sending")
        phone.fill("#signature-simple", "Example signature")
        phone.click('#sending form:has([name="signature"]) button[type=submit]')
        phone.wait_for_url("**/settings?saved=sending*")
        assert (storage / "signature.html").read_text() == "Example signature"
        phone.close()
        old.close()
        print(language, width, "recovery, invalidation and signature OK")
    finally:
        server.terminate()
        server.wait(timeout=5)


if __name__ == "__main__":
    with sync_playwright() as pw:
        browser = pw.chromium.launch(executable_path=os.getenv("CHROMIUM") or shutil.which("chromium"))
        for language, width in [("fr", 390), ("en", 320)]:
            with tempfile.TemporaryDirectory() as folder:
                exercise(browser, folder, language, width)
        browser.close()
