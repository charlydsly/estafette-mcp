import hashlib
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

import check


class PrivacyTest(unittest.TestCase):
    def test_identity(self):
        alias = "123+tester" + "@users.noreply.github.com"
        self.assertFalse(check.inspect_identity(alias, "noreply@github.com"))
        for identities in [(alias, "user@example.com"), ("user@example.com", alias)]:
            self.assertTrue(check.inspect_identity(*identities))

    def test_work_address_only_in_git_metadata(self):
        work = "maintainer" + "@provider.tld"
        other = "another" + "@provider.tld"
        digest = hashlib.sha256(work.encode()).hexdigest()
        with patch.object(check, "WORK_EMAIL_SHA256", digest):
            self.assertFalse(check.inspect_identity(work, "noreply@github.com"))
            self.assertFalse(check.inspect_identity(work.upper(), work))
            self.assertTrue(check.inspect_identity(work, other))
            self.assertTrue(check.inspect_identity(other, work))
            self.assertIn("email address", check.inspect_text("Signed-off-by: " + work))

    def test_text(self):
        self.assertFalse(check.inspect_text("test@example.com and test@example.org"))
        self.assertTrue(check.inspect_text("name" + "@provider.tld"))
        self.assertTrue(check.inspect_text("https://claude.ai/" + "code/session_example"))
        self.assertTrue(check.inspect_text("https://chatgpt.com/" + "share/example"))
        self.assertTrue(check.inspect_text("/home/" + "tester/file"))
        self.assertTrue(check.inspect_text("C:\\Users" + "\\tester\\mail"))
        self.assertFalse(check.inspect_text("https://claude.ai/"))

    def test_git_range_and_redaction(self):
        with tempfile.TemporaryDirectory() as work:
            env = {k: v for k, v in os.environ.items() if not k.startswith("GIT_")}
            env["GIT_CONFIG_GLOBAL"] = os.devnull

            def git(*args):
                return subprocess.check_output(["git", *args], cwd=work, env=env, text=True).strip()

            def run(*args):
                cmd = [sys.executable, str(Path(check.__file__).resolve()), *args]
                return subprocess.run(cmd, cwd=work, env=env, capture_output=True, text=True)

            git("init", "--quiet")
            git("config", "user.name", "Test")
            git("config", "user.email", "test@example.com")
            git("commit", "--allow-empty", "-qm", "Legacy")
            base = git("rev-parse", "HEAD")
            git("config", "user.email", "123+tester" + "@users.noreply.github.com")
            git("commit", "--allow-empty", "-qm", "Clean")
            self.assertEqual(0, run("--base", base, "--head", git("rev-parse", "HEAD")).returncode)
            private = "private" + "@provider.tld"
            path = Path(work, "note")
            path.write_text("++ " + private)
            git("add", "note")
            self.assertEqual(1, run("--staged").returncode)
            self.assertEqual(1, run("--message", "note").returncode)
            git("commit", "-qm", "Intermediate")
            git("rm", "-q", "note")
            git("commit", "-qm", "Remove")
            result = run("--base", base, "--head", git("rev-parse", "HEAD"))
            self.assertEqual(1, result.returncode)
            self.assertIn("email address", result.stderr)
            self.assertNotIn(private, result.stdout + result.stderr)
            Path(work, "mail.sqlite").write_bytes(bytes(8))
            git("add", "mail.sqlite")
            self.assertIn("sensitive file name", run("--staged").stderr)


if __name__ == "__main__":
    unittest.main()
