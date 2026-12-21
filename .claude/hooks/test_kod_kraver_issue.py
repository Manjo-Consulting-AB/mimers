#!/usr/bin/env python3
"""Enhetstester för kod_kraver_issue.py. Körs: python3 .claude/hooks/test_kod_kraver_issue.py"""

import json
import os
import pathlib
import shutil
import subprocess
import tempfile
import unittest

HOOK = pathlib.Path(__file__).with_name("kod_kraver_issue.py")
SETTINGS = pathlib.Path(__file__).with_name("..").resolve() / "settings.json"
PYTHON = shutil.which("python3")
ENV = {
    **os.environ,
    "GIT_AUTHOR_NAME": "t", "GIT_AUTHOR_EMAIL": "t@t",
    "GIT_COMMITTER_NAME": "t", "GIT_COMMITTER_EMAIL": "t@t",
    "GIT_CONFIG_GLOBAL": os.devnull, "GIT_CONFIG_SYSTEM": os.devnull,
}


def git(cwd, *args):
    subprocess.run(["git", *args], cwd=cwd, env=ENV, check=True, capture_output=True)


def run_hook(cwd, fil, env=None):
    return subprocess.run(
        [PYTHON, str(HOOK)], cwd=cwd, env=env or ENV, text=True, capture_output=True,
        input=json.dumps({"tool_input": {"file_path": fil}}),
    )


class KodKraverIssueTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.repo = pathlib.Path(self.tmp.name).resolve() / "repo"
        git(self.tmp.name, "init", "-q", "-b", "main", str(self.repo))
        (self.repo / "a").write_text("a")
        git(self.repo, "add", "a")
        git(self.repo, "commit", "-qm", "a")

    def kod(self):
        return str(self.repo / "resources/js/x.vue")

    def test_blockerar_pa_docsgren(self):
        git(self.repo, "switch", "-q", "-c", "docs/foo")
        res = run_hook(self.repo, self.kod())
        self.assertEqual(res.returncode, 2)
        self.assertIn("issue", res.stderr)

    def test_blockerar_med_relativ_sokvag(self):
        git(self.repo, "switch", "-q", "-c", "docs/foo")
        self.assertEqual(run_hook(self.repo, "resources/js/x.vue").returncode, 2)

    def test_blockerar_pa_los_head(self):
        git(self.repo, "checkout", "-q", "--detach")
        self.assertEqual(run_hook(self.repo, self.kod()).returncode, 2)

    def test_slapper_igenom_pa_implementationsgren(self):
        for gren in ("feature/issue-123", "issue-123-kort"):
            git(self.repo, "switch", "-q", "-c", gren)
            self.assertEqual(run_hook(self.repo, self.kod()).returncode, 0, gren)
            git(self.repo, "switch", "-q", "main")

    def test_docs_slapps_igenom_pa_vilken_gren_som_helst(self):
        git(self.repo, "switch", "-q", "-c", "docs/foo")
        self.assertEqual(run_hook(self.repo, str(self.repo / "docs/x.md")).returncode, 0)
        git(self.repo, "checkout", "-q", "--detach")
        self.assertEqual(run_hook(self.repo, str(self.repo / "AGENTS.md")).returncode, 0)

    def test_andringsloggen_slapps_igenom_pa_vilken_gren_som_helst(self):
        git(self.repo, "switch", "-q", "-c", "changelog-v1.2.3")
        fil = "resources/changelog/v1.2.3.md"
        self.assertEqual(run_hook(self.repo, str(self.repo / fil)).returncode, 0)
        self.assertEqual(run_hook(self.repo, fil).returncode, 0)
        git(self.repo, "checkout", "-q", "--detach")
        self.assertEqual(run_hook(self.repo, str(self.repo / fil)).returncode, 0)
        self.assertEqual(run_hook(self.repo, fil).returncode, 0)

    def test_annat_under_resources_blockeras_fortfarande(self):
        git(self.repo, "switch", "-q", "-c", "changelog-v1.2.3")
        for fil in ("resources/changelogx/a.md", "resources/js/x.vue"):
            self.assertEqual(run_hook(self.repo, fil).returncode, 2, fil)

    def test_fil_utanfor_repot_slapps_igenom(self):
        git(self.repo, "switch", "-q", "-c", "docs/foo")
        self.assertEqual(run_hook(self.repo, "/tmp/resources/x.vue").returncode, 0)

    def test_git_som_felar_slapper_igenom(self):
        env = {**ENV, "PATH": os.devnull}
        res = run_hook(self.tmp.name, self.kod(), env=env)
        self.assertEqual(res.returncode, 0)

    def test_utanfor_git_repo_slapper_igenom(self):
        env = {**ENV, "GIT_CEILING_DIRECTORIES": str(pathlib.Path(self.tmp.name).parent)}
        plain = pathlib.Path(self.tmp.name) / "plain"
        plain.mkdir()
        self.assertEqual(run_hook(plain, str(plain / "resources/x.vue"), env=env).returncode, 0)

    def test_oläsligt_indata_slapper_igenom(self):
        res = subprocess.run([PYTHON, str(HOOK)], cwd=self.repo, env=ENV,
                             input="inte json", text=True, capture_output=True)
        self.assertEqual(res.returncode, 0)

    def test_settings_registrerar_hooken(self):
        hooks = json.loads(SETTINGS.read_text())["hooks"]
        pre = [h for g in hooks["PreToolUse"] for h in g["hooks"]
               if "kod_kraver_issue.py" in h["command"]]
        self.assertTrue(pre)
        self.assertTrue(any(g["matcher"] == "Edit|Write|NotebookEdit" for g in hooks["PreToolUse"]))
        self.assertIn("SessionStart", hooks)


if __name__ == "__main__":
    unittest.main()
