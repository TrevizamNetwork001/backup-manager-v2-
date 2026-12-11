"""Exercise update.sh preflight against a local release repository."""

import json
import os
import subprocess
import tempfile
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]


def run(*args, cwd, env=None):
    return subprocess.run(args, cwd=cwd, env=env, text=True, capture_output=True, check=True).stdout.strip()


class UpdateChannelTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="backup-update-test-")
        self.addCleanup(self.temp.cleanup)
        self.base = Path(self.temp.name)
        self.project = self.base / "project"
        self.project.mkdir()
        run("git", "init", "-q", str(self.project), cwd=self.base)
        run("git", "config", "user.email", "test@example.invalid", cwd=self.project)
        run("git", "config", "user.name", "Update test", cwd=self.project)
        (self.project / "app").mkdir()
        (self.project / ".env").write_text("test\n")
        (self.project / "app" / ".env").write_text("test\n")
        (self.project / "VERSION").write_text("2.6.20\n")
        script = (ROOT / "update.sh").read_text().replace(
            "PROJECT=/opt/backup-manager-v2", f"PROJECT={self.project}"
        ).replace(
            "UPDATES_TOKEN_FILE=/etc/backup-manager-v2/updates-token",
            f"UPDATES_TOKEN_FILE={self.base / 'updates-token'}",
        )
        (self.project / "update.sh").write_text(script)
        run("git", "add", ".", cwd=self.project)
        run("git", "commit", "-qm", "installed", cwd=self.project)
        self.installed = run("git", "rev-parse", "HEAD", cwd=self.project)
        (self.project / "VERSION").write_text("2.6.21\n")
        run("git", "add", "VERSION", cwd=self.project)
        run("git", "commit", "-qm", "release", cwd=self.project)
        self.release = run("git", "rev-parse", "HEAD", cwd=self.project)
        run("git", "tag", "v2.6.21", cwd=self.project)
        self.remote = self.base / "remote.git"
        run("git", "clone", "-q", "--bare", str(self.project), str(self.remote), cwd=self.base)
        run("git", "remote", "add", "origin", str(self.remote), cwd=self.project)
        run("git", "checkout", "-q", self.installed, cwd=self.project)
        self.manifest = self.base / "latest.json"
        self.write_manifest(self.release)
        self.bin = self.base / "bin"
        self.bin.mkdir()
        (self.bin / "docker").write_text("#!/bin/sh\nexit 0\n")
        (self.bin / "curl").write_text(f"#!/bin/sh\ncat '{self.manifest}'\n")
        for binary in self.bin.iterdir():
            binary.chmod(0o755)

    def write_manifest(self, sha):
        self.manifest.write_text(json.dumps({
            "schema_version": 1,
            "source_repository": "TrevizamNetwork001/backup-manager-v2-",
            "version": "2.6.21",
            "tag": "v2.6.21",
            "commit": sha,
        }))

    def preflight(self):
        env = os.environ.copy()
        env["PATH"] = f"{self.bin}:{env['PATH']}"
        return subprocess.run(
            ["bash", "update.sh", "--latest", "--preflight"], cwd=self.project,
            env=env, text=True, capture_output=True,
        )

    def test_preflight_accepts_matching_release_without_switching_code(self):
        result = self.preflight()
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn("Pré-verificação aprovada", result.stdout)
        self.assertEqual(self.installed, run("git", "rev-parse", "HEAD", cwd=self.project))

    def test_preflight_rejects_mismatched_release_commit(self):
        self.write_manifest("0" * 40)
        result = self.preflight()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("não corresponde", result.stderr)
        self.assertEqual(self.installed, run("git", "rev-parse", "HEAD", cwd=self.project))

    def test_private_channel_token_requires_owner_only_permissions(self):
        token = self.base / "updates-token"
        token.write_text("github_pat_test\n")
        token.chmod(0o644)
        result = self.preflight()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("permissão 600", result.stderr)
        token.chmod(0o600)
        self.assertEqual(0, self.preflight().returncode)


if __name__ == "__main__":
    unittest.main()
