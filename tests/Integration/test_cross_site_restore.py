"""独立した WordPress サイト間でマニュアル ZIP の復元を検証する。"""

from html import unescape
from io import BytesIO
import os
from urllib.parse import urlsplit
import unittest
from zipfile import ZipFile

from test_manual import BASE, IMAGE, POST, SETTINGS, VIEWER, Forms, Site, key

DESTINATION = os.environ.get("OD_MANUAL_RESTORE_URL", "").rstrip("/")
PUBLIC_PAGE = VIEWER + "&doc=" + key("start.md")
RESTRICTED_PAGE = VIEWER + "&doc=" + key("guides/team/review.markdown")
IMAGE_PATH = POST + "?action=od_admin_manual_image&id=" + key("media/review.png")
FILES = {
    "start.md": (
        b"---\norder: 0\n---\n# Restore start\n\n"
        b"[Review instructions](guides/team/review.markdown#review-steps)\n"
    ),
    "guides/team/review.markdown": (
        "---\ncapability: od_manual_fixture_access\n"
        "custom_metadata:\n  labels: [移行, 復元]\n"
        "---\n# Restricted review\n\n## Review steps\n\n"
        "![Review screenshot](../../media/review.png)\n"
    ).encode(),
    "media/review.png": IMAGE,
}


def make_zip(files):
    buffer = BytesIO()
    with ZipFile(buffer, "w") as archive:
        for path, contents in files.items():
            archive.writestr(path, contents)
    return buffer.getvalue()


@unittest.skipUnless(DESTINATION, "別サイト復元には OD_MANUAL_RESTORE_URL を指定してください。")
class CrossSiteRestoreTest(unittest.TestCase):
    def set_viewing_settings(self, site, name, capability):
        form = next(
            form for form in Forms(site.get(SETTINGS)).forms if form.get("option_page") == "od_admin_manual"
        )
        form.update({
            "od_admin_manual_settings[menu]": name,
            "od_admin_manual_settings[title]": name,
            "od_admin_manual_settings[capability]": capability,
        })
        self.assertEqual(200, site.request("/wp-admin/options.php", form)[0])
        self.assertIn(f'value="{name}"', site.get(SETTINGS))

    def import_zip(self, site, payload):
        status, _, preview, _ = site.upload([("manual.zip", payload)])
        self.assertEqual(200, status)
        self.assertIn(b"Import preview", preview)
        form = Forms(preview.decode()).action("confirm")
        status, _, result, _ = site.request(POST, form)
        self.assertEqual(200, status)
        self.assertIn(b"The manual was imported.", result)

    def export_zip(self, site):
        status, headers, payload, _ = site.request(POST, site.form("export"))
        self.assertEqual(200, status)
        self.assertEqual("application/zip", headers["Content-Type"])
        with ZipFile(BytesIO(payload)) as archive:
            self.assertCountEqual([f"manual/{path}" for path in FILES], archive.namelist())
            for path, contents in FILES.items():
                self.assertEqual(contents, archive.read(f"manual/{path}"), path)
        return payload

    def test_restore_export_on_an_independent_site(self):
        source_url, destination_url = map(urlsplit, (BASE, DESTINATION))
        self.assertEqual("http", destination_url.scheme)
        self.assertEqual("localhost", destination_url.hostname)
        self.assertNotEqual(source_url.port, destination_url.port)

        source = Site("admin", "password")
        destination = Site("admin", "password", base=DESTINATION)
        self.set_viewing_settings(source, "Source handbook", "edit_posts")
        self.set_viewing_settings(destination, "Destination handbook", "read")
        self.assertIn('value="Source handbook"', source.get(SETTINGS))

        self.import_zip(source, make_zip(FILES))
        self.import_zip(destination, make_zip({"previous.md": b"# Previous destination manual"}))
        self.assertIn("Previous destination manual", destination.get(VIEWER))
        self.assertNotIn("Restore start", destination.get(PUBLIC_PAGE))

        self.import_zip(destination, self.export_zip(source))
        self.export_zip(destination)
        self.assertNotIn("Previous destination manual", destination.get(VIEWER))
        self.assertIn('value="Source handbook"', source.get(SETTINGS))

        source_subscriber = Site("manual-custom", "manual-test-pass")
        subscriber = Site("manual-subscriber", "manual-test-pass", base=DESTINATION)
        permitted = Site("manual-custom", "manual-test-pass", base=DESTINATION)
        self.assertEqual(403, source_subscriber.request(PUBLIC_PAGE)[0])
        public = subscriber.get(PUBLIC_PAGE)
        self.assertIn("Destination handbook", public)
        self.assertIn("Restore start", public)
        self.assertNotIn("Restricted review", public)
        self.assertNotIn(RESTRICTED_PAGE, unescape(public))
        self.assertIn("This manual page is unavailable.", subscriber.get(RESTRICTED_PAGE))
        self.assertEqual(404, subscriber.request(IMAGE_PATH)[0])

        link = DESTINATION + RESTRICTED_PAGE + "#review-steps"
        self.assertIn(f'href="{link}">Review instructions</a>', unescape(permitted.get(PUBLIC_PAGE)))
        status, _, page, _ = permitted.request(link.removeprefix(DESTINATION))
        self.assertEqual(200, status)
        self.assertIn(b"Restricted review", page)
        self.assertIn(b'id="review-steps"', page)
        self.assertIn(f'src="{DESTINATION}{IMAGE_PATH}"', unescape(page.decode()))
        status, headers, image, _ = permitted.request(IMAGE_PATH)
        self.assertEqual(200, status)
        self.assertEqual("image/png", headers["Content-Type"])
        self.assertEqual(IMAGE, image)
