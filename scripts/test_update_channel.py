"""Exercise update.sh preflight against a local release repository."""

import json
import os
import shutil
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
        (self.project / "app" / "vendor").mkdir()
        (self.project / "app" / "bootstrap" / "cache").mkdir(parents=True)
        (self.project / ".env").write_text("test\n")
        (self.project / "app" / ".env").write_text("test\n")
        (self.project / "VERSION").write_text("2.6.20\n")
        (self.project / "scripts").mkdir()
        (self.project / "scripts" / "system-backup.sh").write_text("#!/bin/sh\nexit 0\n")
        script = (ROOT / "update.sh").read_text().replace(
            "PROJECT=/opt/backup-manager-v2", f"PROJECT={self.project}"
        )
        (self.project / "update.sh").write_text(script)
        menu = (ROOT / "upgrade.sh").read_text().replace(
            "PROJECT=/opt/backup-manager-v2", f"PROJECT={self.project}"
        ).replace(
            "SOURCE=https://github.com/TrevizamNetwork001/backup-manager-v2-.git",
            f"SOURCE={self.base / 'remote.git'}",
        )
        (self.project / "upgrade.sh").write_text(menu)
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

    def test_unavailable_public_channel_blocks_update(self):
        (self.bin / "curl").write_text("#!/bin/sh\nexit 22\n")
        (self.bin / "curl").chmod(0o755)
        result = self.preflight()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("precisa estar público", result.stderr)
        self.assertEqual(self.installed, run("git", "rev-parse", "HEAD", cwd=self.project))

    def test_bootstrap_accepts_exact_script_from_release_tag(self):
        bootstrap = self.base / "update-bootstrap.sh"
        bootstrap.write_text((self.project / "update.sh").read_text())
        env = os.environ.copy()
        env["PATH"] = f"{self.bin}:{env['PATH']}"
        result = subprocess.run(
            ["bash", str(bootstrap), "--tag", "v2.6.21", "--preflight"],
            cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertEqual(0, result.returncode, result.stderr)
        bootstrap.write_text(bootstrap.read_text() + "# modified\n")
        rejected = subprocess.run(
            ["bash", str(bootstrap), "--tag", "v2.6.21", "--preflight"],
            cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertNotEqual(0, rejected.returncode)
        self.assertIn("não corresponde", rejected.stderr)

    @unittest.skipUnless(shutil.which("script"), "PTY utility is unavailable")
    def test_ssh_menu_selects_release_and_runs_preflight_first(self):
        calls = self.base / "update-calls"
        (self.bin / "bash").write_text(f"#!/bin/sh\nprintf '%s\\n' \"$*\" >> '{calls}'\n")
        (self.bin / "bash").chmod(0o755)
        env = os.environ.copy()
        env["PATH"] = f"{self.bin}:{env['PATH']}"
        result = subprocess.run(
            ["script", "-q", "-e", "-c", "/bin/bash upgrade.sh", "/dev/null"],
            input="1\n", cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("v2.6.21", result.stdout)
        self.assertEqual([
            "update.sh --tag v2.6.21 --preflight",
            "update.sh --tag v2.6.21",
        ], calls.read_text().splitlines())
        calls.unlink()
        by_tag = subprocess.run(
            ["script", "-q", "-e", "-c", "/bin/bash upgrade.sh", "/dev/null"],
            input="v2.6.21\n", cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertEqual(0, by_tag.returncode, by_tag.stdout + by_tag.stderr)
        self.assertIn("1 ou v2.6.21", by_tag.stdout)
        self.assertEqual([
            "update.sh --tag v2.6.21 --preflight",
            "update.sh --tag v2.6.21",
        ], calls.read_text().splitlines())

    @unittest.skipUnless(shutil.which("script"), "PTY utility is unavailable")
    def test_ssh_menu_stops_when_selected_release_is_installed(self):
        run("git", "checkout", "-q", self.release, cwd=self.project)
        env = os.environ.copy()
        env["PATH"] = f"{self.bin}:{env['PATH']}"
        result = subprocess.run(
            ["script", "-q", "-e", "-c", "/bin/bash upgrade.sh", "/dev/null"],
            input="1\n", cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("Não é necessário atualizar", result.stdout)
        self.assertNotIn("Iniciando a atualização", result.stdout)

    @unittest.skipUnless(shutil.which("script"), "PTY utility is unavailable")
    def test_update_runs_composer_without_scripts_before_starting_app(self):
        calls = self.base / "docker-calls"
        (self.bin / "docker").write_text(
            "#!/bin/sh\nprintf '%s\\n' \"$*\" >> \"$UPDATE_CALLS\"\n"
            "case \"$*\" in *'php artisan engine:health'*) exit 1;; esac\n"
        )
        (self.bin / "install").write_text("#!/bin/sh\nexit 0\n")
        (self.bin / "systemctl").write_text("#!/bin/sh\nexit 0\n")
        (self.bin / "chown").write_text("#!/bin/sh\nexit 0\n")
        for binary in self.bin.iterdir():
            binary.chmod(0o755)
        env = os.environ.copy()
        env["PATH"] = f"{self.bin}:{env['PATH']}"
        env["UPDATE_CALLS"] = str(calls)
        result = subprocess.run(
            ["script", "-q", "-e", "-c", "/bin/bash update.sh --tag v2.6.21", "/dev/null"],
            input="ATUALIZAR\n", cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        self.assertIn("Atualização para v2.6.21 concluída", result.stdout)
        commands = calls.read_text().splitlines()
        composer = next(index for index, command in enumerate(commands)
                        if "--entrypoint composer" in command and " install " in command)
        startup = next(index for index, command in enumerate(commands) if command == "compose up -d")
        discovery = next(index for index, command in enumerate(commands) if "php artisan package:discover" in command)
        restart = next(index for index, command in enumerate(commands)
                       if command == "compose restart app scheduler engine")
        migration = next(index for index, command in enumerate(commands) if "php artisan migrate" in command)
        self.assertIn("--no-scripts", commands[composer])
        self.assertLess(composer, startup)
        self.assertLess(startup, discovery)
        self.assertLess(discovery, restart)
        self.assertLess(restart, migration)

    @unittest.skipUnless(shutil.which("script"), "PTY utility is unavailable")
    def test_update_reuses_present_images_when_build_inputs_are_unchanged(self):
        self._check_build_decision(image_present=True, expected_build=False)

    @unittest.skipUnless(shutil.which("script"), "PTY utility is unavailable")
    def test_update_builds_when_a_local_image_is_missing(self):
        self._check_build_decision(image_present=False, expected_build=True)

    @unittest.skipUnless(shutil.which("script"), "PTY utility is unavailable")
    def test_update_builds_when_a_dockerfile_changes(self):
        run("git", "checkout", "-q", self.release, cwd=self.project)
        (self.project / "docker" / "php").mkdir(parents=True)
        (self.project / "docker" / "php" / "Dockerfile").write_text("FROM scratch\n")
        run("git", "add", "docker/php/Dockerfile", cwd=self.project)
        run("git", "commit", "-qm", "change image", cwd=self.project)
        run("git", "tag", "-f", "v2.6.21", cwd=self.project)
        run("git", "checkout", "-q", self.installed, cwd=self.project)
        self._check_build_decision(image_present=True, expected_build=True, expect_inspect=False)

    def _check_build_decision(self, image_present, expected_build, expect_inspect=True):
        calls = self.base / "docker-calls"
        (self.bin / "docker").write_text(
            "#!/bin/sh\n"
            "printf '%s\\n' \"$*\" >> \"$UPDATE_CALLS\"\n"
            "if [ \"$*\" = 'compose config --format json' ]; then\n"
            "  printf '%s\\n' '{\"name\":\"backup-manager-v2\",\"services\":{\"app\":{\"build\":{}}}}'\n"
            "fi\n"
            "if [ \"$*\" = 'image inspect backup-manager-v2-app' ]; then\n"
            "  [ \"$UPDATE_IMAGE_PRESENT\" = 1 ] || exit 1\n"
            "fi\n"
        )
        for binary in ("docker", "install", "systemctl", "chown"):
            path = self.bin / binary
            if binary != "docker":
                path.write_text("#!/bin/sh\nexit 0\n")
            path.chmod(0o755)
        env = os.environ.copy()
        env["PATH"] = f"{self.bin}:{env['PATH']}"
        env["UPDATE_CALLS"] = str(calls)
        env["UPDATE_IMAGE_PRESENT"] = "1" if image_present else "0"
        result = subprocess.run(
            ["script", "-q", "-e", "-c", "/bin/bash update.sh --tag v2.6.21", "/dev/null"],
            input="ATUALIZAR\n", cwd=self.project, env=env, text=True, capture_output=True,
        )
        self.assertEqual(0, result.returncode, result.stdout + result.stderr)
        commands = calls.read_text().splitlines()
        self.assertEqual(expect_inspect, "image inspect backup-manager-v2-app" in commands)
        self.assertEqual(expected_build, "compose build --pull" in commands)
        self.assertEqual(expected_build, "compose pull --ignore-buildable --policy always" in commands)


if __name__ == "__main__":
    unittest.main()
