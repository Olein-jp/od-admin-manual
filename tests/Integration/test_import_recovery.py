"""隔離サイトで ZIP 登録の失敗回復と WP-Cron の整理を検証する。"""

from concurrent.futures import ThreadPoolExecutor
from contextlib import contextmanager
from io import BytesIO
import json
import os
from pathlib import Path
import subprocess
from threading import Barrier
import unittest
import warnings
from zipfile import ZipFile

from test_download import DOWNLOAD, SAVED, blank_pdf, upload_download
from test_manual import BASE, POST, SETTINGS, Forms, Site, key

ROOT = Path(__file__).resolve().parents[2]
STORE = r"$store = new \OleinDesign\AdminManual\Store();"
TABLE = 'global $wpdb; $table = $wpdb->prefix . "od_admin_manual_files";'
IMPORTED = b"The manual was imported."
STALE = b"Create a new preview and try again."
STORAGE = b"The manual could not be saved. Check the database limits and try again."


def archive(entries):
    buffer = BytesIO()
    with ZipFile(buffer, "w") as package:
        for name, payload in entries:
            package.writestr(name, payload)
    return buffer.getvalue()


class ImportRecoveryTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        config = os.environ.get("WP_ENV_CONFIG")
        if not config or not Path(config).is_file() or not os.environ.get("WP_ENV_HOME"):
            raise RuntimeError("隔離サイトの WP_ENV_CONFIG と WP_ENV_HOME を指定してください。")
        cls.cli = [str(ROOT / "node_modules/.bin/wp-env"), "run", "cli", f"--config={config}", "wp"]
        if cls.wp("option", "get", "siteurl").rstrip("/") != BASE:
            raise RuntimeError("WP-CLI と HTTP の検証先が一致しません。")

    @classmethod
    def wp(cls, *args):
        result = subprocess.run(
            [*cls.cli, *args], cwd=ROOT, capture_output=True, text=True, timeout=45,
        )
        if result.returncode:
            raise AssertionError(f"WP-CLI が失敗しました。\n{result.stdout}{result.stderr}")
        return result.stdout.strip()

    def setUp(self):
        self.admin = Site("admin", "password")
        self.baseline = {"start.md": b"# Baseline", "original.md": b"# Original"}
        self.assertIn(IMPORTED, self.confirm(self.admin, self.stage(self.admin, self.baseline)))
        self.assert_export(self.baseline)

    def stage(self, site, files):
        status, _, body, _ = site.upload([("manual.zip", archive(files.items()))])
        self.assertEqual(200, status)
        self.assertIn(b"Import preview", body)
        form = Forms(body.decode()).action("confirm")
        self.assertRegex(form["draft"], r"^[a-f0-9]{32}$")
        return form

    def confirm(self, site, form):
        status, _, body, _ = site.request(POST, form)
        self.assertEqual(200, status)
        return body

    def assert_export(self, expected):
        status, headers, body, _ = self.admin.request(POST, self.admin.form("export"))
        self.assertEqual(200, status)
        self.assertEqual("application/zip", headers["Content-Type"])
        with ZipFile(BytesIO(body)) as exported:
            self.assertCountEqual([f"manual/{path}" for path in expected], exported.namelist())
            for path, payload in expected.items():
                self.assertEqual(payload, exported.read(f"manual/{path}"), path)

    def packages(self):
        return json.loads(self.wp(
            "eval",
            TABLE + """echo wp_json_encode($wpdb->get_col(
                "SELECT DISTINCT package FROM $table WHERE package <> '' ORDER BY package"
            ));""",
        ))

    @contextmanager
    def fail_save(self, operation, condition):
        self.wp(
            "eval",
            TABLE + f"""if (false === $wpdb->query("CREATE TRIGGER od_manual_test_save_failure
                BEFORE {operation} ON $table FOR EACH ROW BEGIN IF {condition}
                THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Test save failure';
                END IF; END")) {{ WP_CLI::error($wpdb->last_error); }}""",
        )
        try:
            yield
        finally:
            self.wp(
                "eval",
                """global $wpdb;
                if (false === $wpdb->query("DROP TRIGGER od_manual_test_save_failure")) {
                    WP_CLI::error($wpdb->last_error);
                }""",
            )

    def test_duplicate_entries_are_rejected(self):
        entries = [("start.md", b"# Example"), ("start.md", b"# Example")]
        with warnings.catch_warnings():
            warnings.filterwarnings("ignore", message="Duplicate name:", category=UserWarning)
            payload = archive(entries)
        status, _, body, _ = self.admin.upload([("duplicate.zip", payload)])
        self.assertEqual(200, status)
        self.assertRegex(body, b"invalid entries|invalid or duplicate path")
        self.assertNotIn(b"Import preview", body)
        self.assert_export(self.baseline)

    def test_download_replacement_retains_previous_bytes_on_storage_failure(self):
        pdf = blank_pdf()
        self.assertIn(SAVED, upload_download(self.admin, "before.pdf", pdf)[2])
        self.addCleanup(lambda: self.admin.request(POST, self.admin.form("delete_download")))
        replacement = archive([("new.pdf", pdf)])
        with self.fail_save("INSERT", "NEW.package = 'distribution'"):
            response = upload_download(self.admin, "after.zip", replacement)[2]
            self.assertIn(b"The download file could not be saved or removed.", response)
        status, headers, payload, _ = self.admin.request(DOWNLOAD)
        self.assertEqual(200, status)
        self.assertIn("before.pdf", headers["Content-Disposition"])
        self.assertEqual(pdf, payload)
        self.assertIn(SAVED, upload_download(self.admin, "after.zip", replacement)[2])
        self.assertEqual(replacement, self.admin.request(DOWNLOAD)[2])

    def test_expired_preview_and_old_package_are_removed_by_cron(self):
        old = self.wp("eval", STORE + "echo $store->active();")
        current_files = {"start.md": b"# Current", "current.md": b"# Current appendix"}
        current = self.stage(self.admin, current_files)
        self.assertIn(IMPORTED, self.confirm(self.admin, current))
        expired = self.stage(self.admin, {"expired.md": b"# Expired"})
        fresh = self.stage(self.admin, {"fresh.md": b"# Fresh"})
        expired_id = expired["draft"]
        self.assertRegex(old, r"^[a-f0-9]{32}$")
        self.wp(
            "eval",
            TABLE + f"""$changed = $wpdb->query("UPDATE $table SET expires = UNIX_TIMESTAMP() - 1
                WHERE file_id = '' AND expires > 0 AND package IN ('{old}', '{expired_id}')");
                if (2 !== $changed) {{ WP_CLI::error('期限の設定に失敗しました。'); }}""",
        )
        self.assertNotIn("Import preview", self.admin.get(SETTINGS + "&preview=" + expired_id))
        self.assertIn(STALE, self.confirm(self.admin, expired))
        self.assert_export(current_files)

        before = set(self.packages())
        self.assertTrue({old, expired_id, current["draft"], fresh["draft"]} <= before)
        self.wp("cron", "event", "run", "od_admin_manual_cleanup")
        remaining = set(self.packages())
        self.assertFalse({old, expired_id} & remaining)
        self.assertTrue({current["draft"], fresh["draft"]} <= remaining)
        self.assertEqual(current["draft"], self.wp("eval", STORE + "echo $store->active();"))
        self.assert_export(current_files)

    def test_partial_save_and_failed_publication_can_be_retried(self):
        candidate = {"first.md": b"# First", "second.md": b"# Second"}
        before = self.packages()
        with self.fail_save("INSERT", f"NEW.file_id = '{key('second.md')}'"):
            status, _, body, _ = self.admin.upload([("manual.zip", archive(candidate.items()))])
            self.assertEqual(200, status)
            self.assertIn(STORAGE, body)
            self.assertNotIn(b"Import preview", body)
        self.assertEqual(before, self.packages())
        self.assert_export(self.baseline)

        form = self.stage(self.admin, candidate)
        with self.fail_save("UPDATE", "OLD.package = '' AND OLD.file_id = ''"):
            self.assertIn(STORAGE, self.confirm(self.admin, form))
        self.assert_export(self.baseline)
        self.assertIn(IMPORTED, self.confirm(self.admin, form))
        self.assert_export(candidate)

    def test_parallel_confirmations_publish_only_one_complete_package(self):
        other = Site("manual-admin", "manual-test-pass")
        one = {"start.md": b"# First candidate", "one.md": b"# First appendix"}
        two = {"start.md": b"# Second candidate", "two.md": b"# Second appendix"}
        first = self.stage(self.admin, one)
        second = self.stage(other, two)
        barrier = Barrier(2)

        def confirm_together(site, form):
            barrier.wait(timeout=10)
            return self.confirm(site, form)

        with ThreadPoolExecutor(max_workers=2) as pool:
            futures = [pool.submit(confirm_together, site, form) for site, form in (
                (self.admin, first), (other, second),
            )]
            responses = [future.result() for future in futures]

        self.assertEqual(1, sum(IMPORTED in body for body in responses))
        self.assertEqual(1, sum(STALE in body for body in responses))
        winner = 0 if IMPORTED in responses[0] else 1
        self.assert_export((one, two)[winner])
        loser_site, loser_files = ((self.admin, one), (other, two))[1 - winner]
        self.assertIn(IMPORTED, self.confirm(loser_site, self.stage(loser_site, loser_files)))
        self.assert_export(loser_files)
